<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../modelos/Conexion.php';

$conexionObj = new Conexion();
$pdo = $conexionObj->conectar();

function registrar_bitacora(PDO $pdo, ?int $fk_usuario, string $accion, string $detalle): void
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $sql = "INSERT INTO bitacora (fk_usuario, accion, detalle, ip, fecha, hora)
            VALUES (:fk_usuario, :accion, :detalle, :ip, CURDATE(), CURTIME())";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':fk_usuario' => $fk_usuario,
        ':accion'     => $accion,
        ':detalle'    => mb_substr($detalle, 0, 255),
        ':ip'         => $ip,
    ]);
}

// 1. Validar state anti-CSRF de OAuth2
if (
    empty($_GET['code']) ||
    empty($_GET['state']) ||
    empty($_SESSION['oauth2_state']) ||
    !hash_equals($_SESSION['oauth2_state'], $_GET['state'])
) {
    unset($_SESSION['oauth2_state']);
    $_SESSION['login_error'] = 'No se pudo verificar la autenticación con Google.';
    header('Location: ../paginas/login.php');
    exit;
}
unset($_SESSION['oauth2_state']);

// 2. Intercambiar código por access_token
$ch = curl_init('https://oauth2.googleapis.com/token');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_POSTFIELDS     => http_build_query([
        'code'          => $_GET['code'],
        'client_id'     => trim($_ENV['GOOGLE_CLIENT_ID'] ?? ''),
        'client_secret' => trim($_ENV['GOOGLE_CLIENT_SECRET'] ?? ''),
        'redirect_uri'  => trim($_ENV['GOOGLE_REDIRECT_URI'] ?? ''),
        'grant_type'    => 'authorization_code',
    ]),
]);
$rawResponse = curl_exec($ch);
$curlError   = curl_error($ch);
curl_close($ch);

$tokenResponse = json_decode((string)$rawResponse, true);

if (empty($tokenResponse['access_token'])) {
    $motivo = $curlError ?: ($tokenResponse['error_description'] ?? $tokenResponse['error'] ?? 'Respuesta vacía');
    $_SESSION['login_error'] = 'Error Google: ' . $motivo;
    header('Location: ../paginas/login.php');
    exit;
}

// 3. Obtener datos del perfil de Google
$ch = curl_init('https://www.googleapis.com/oauth2/v3/userinfo');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $tokenResponse['access_token']],
]);
$rawUser = curl_exec($ch);
curl_close($ch);

$googleUser = json_decode((string)$rawUser, true);
$googleId   = $googleUser['sub'] ?? null;
$correo     = $googleUser['email'] ?? null;

if (!$googleId || !$correo) {
    $_SESSION['login_error'] = 'Google no proporcionó el correo electrónico.';
    header('Location: ../paginas/login.php');
    exit;
}

// 4. Buscar usuario en la BD
$sql = "SELECT u.*, r.rol
        FROM usuarios u
        INNER JOIN roles r ON u.fk_rol = r.pk_rol
        WHERE u.google_id = :google_id OR u.correo = :correo
        LIMIT 1";
$stmt = $pdo->prepare($sql);
$stmt->execute([
    ':google_id' => $googleId,
    ':correo'    => $correo,
]);
$usuario = $stmt->fetch();

if (!$usuario) {
    registrar_bitacora($pdo, null, 'LOGIN_GOOGLE_FALLIDO', "Correo de Google no registrado: $correo");
    $_SESSION['login_error'] = 'Tu correo de Google no está registrado en Beanora.';
    header('Location: ../paginas/login.php');
    exit;
}

if ($usuario['estatus'] !== '1') {
    registrar_bitacora($pdo, (int)$usuario['pk_usuario'], 'LOGIN_BLOQUEADO', 'Intento con Google en cuenta desactivada');
    $_SESSION['login_error'] = 'Tu cuenta está desactivada. Contacta al administrador.';
    header('Location: ../paginas/login.php');
    exit;
}

// 5. Actualizar google_id real y limpiar bloqueos
$upd = $pdo->prepare("UPDATE usuarios
                      SET google_id = :google_id,
                          intentos_fallidos = 0,
                          bloqueado_hasta = NULL,
                          ultimo_acceso = NOW()
                      WHERE pk_usuario = :id");
$upd->execute([
    ':google_id' => $googleId,
    ':id'        => $usuario['pk_usuario'],
]);

session_regenerate_id(true);

$_SESSION['usuario'] = [
    'id'               => (int)$usuario['pk_usuario'],
    'rol_id'           => (int)$usuario['fk_rol'],
    'rol'              => $usuario['rol'],
    'nombres'          => $usuario['nombres'],
    'apellido_paterno' => $usuario['apellido_paterno'],
    'nombre_completo'  => $nombreGoogle !== '' ? $nombreGoogle : $nombreLocal,
    'correo'           => $usuario['correo'],
    'foto'             => $googleUser['picture'] ?? '',
];

registrar_bitacora($pdo, (int)$usuario['pk_usuario'], 'LOGIN_GOOGLE', 'Inicio de sesión exitoso con Google');

header('Location: ../paginas/dashboard.php');
exit;