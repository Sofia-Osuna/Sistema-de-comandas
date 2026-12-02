<?php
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

// =========================================================================
// FLUJO 1: REDIRECCIÓN A GOOGLE (GET desde btnGoogle)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $state = bin2hex(random_bytes(16));
    $_SESSION['oauth2_state'] = $state;

    $params = [
        'client_id'     => $_ENV['GOOGLE_CLIENT_ID'] ?? '',
        'redirect_uri'  => $_ENV['GOOGLE_REDIRECT_URI'] ?? '',
        'response_type' => 'code',
        'scope'         => 'openid email profile',
        'state'         => $state,
        'prompt'        => 'select_account',
    ];

    header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params));
    exit;
}

// =========================================================================
// FLUJO 2: LOGIN TRADICIONAL (POST)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../paginas/login.php');
    exit;
}

if (!csrf_validar($_POST['csrf_token'] ?? null)) {
    $_SESSION['login_error'] = 'La sesión del formulario expiró. Intenta de nuevo.';
    header('Location: ../paginas/login.php');
    exit;
}

$correo   = trim($_POST['correo'] ?? '');
$password = $_POST['password'] ?? '';

if ($correo === '' || $password === '') {
    $_SESSION['login_error'] = 'Por favor ingresa tu correo y contraseña.';
    header('Location: ../paginas/login.php');
    exit;
}

// Buscar usuario junto con su rol
$sql = "SELECT u.*, r.rol
        FROM usuarios u
        INNER JOIN roles r ON u.fk_rol = r.pk_rol
        WHERE u.correo = :correo
        LIMIT 1";
$stmt = $pdo->prepare($sql);
$stmt->execute([':correo' => $correo]);
$usuario = $stmt->fetch();

// 1. Correo no registrado
if (!$usuario) {
    registrar_bitacora($pdo, null, 'LOGIN_FALLIDO', "Correo no registrado: $correo");
    $_SESSION['login_error'] = 'Correo o contraseña incorrectos.';
    header('Location: ../paginas/login.php');
    exit;
}

// 2. Cuenta desactivada
if ($usuario['estatus'] !== '1') {
    registrar_bitacora($pdo, (int)$usuario['pk_usuario'], 'LOGIN_BLOQUEADO', 'Intento con cuenta desactivada');
    $_SESSION['login_error'] = 'Tu cuenta se encuentra desactivada. Contacta al administrador.';
    header('Location: ../paginas/login.php');
    exit;
}

// 3. Cuenta bloqueada temporalmente
if (!empty($usuario['bloqueado_hasta']) && strtotime($usuario['bloqueado_hasta']) > time()) {
    $minutos = ceil((strtotime($usuario['bloqueado_hasta']) - time()) / 60);
    registrar_bitacora($pdo, (int)$usuario['pk_usuario'], 'LOGIN_BLOQUEADO', 'Intento durante bloqueo temporal');
    $_SESSION['login_error'] = "Demasiados intentos fallidos. Intenta nuevamente en $minutos minuto(s).";
    header('Location: ../paginas/login.php');
    exit;
}

// 4. Cuenta exclusiva de Google (sin password_hash)
if (empty($usuario['password_hash'])) {
    registrar_bitacora($pdo, (int)$usuario['pk_usuario'], 'LOGIN_FALLIDO', 'Intento tradicional en cuenta exclusiva de Google');
    $_SESSION['login_error'] = 'Esta cuenta solo permite acceso mediante "Continuar con Google".';
    header('Location: ../paginas/login.php');
    exit;
}

// 5. Verificar contraseña
if (!password_verify($password, $usuario['password_hash'])) {
    $intentos = (int)$usuario['intentos_fallidos'] + 1;
    $bloqueado_hasta = ($intentos >= 5) ? date('Y-m-d H:i:s', strtotime('+15 minutes')) : null;

    $upd = $pdo->prepare("UPDATE usuarios
                          SET intentos_fallidos = :intentos, bloqueado_hasta = :bloqueado
                          WHERE pk_usuario = :id");
    $upd->execute([
        ':intentos'  => $intentos,
        ':bloqueado' => $bloqueado_hasta,
        ':id'        => $usuario['pk_usuario'],
    ]);

    registrar_bitacora($pdo, (int)$usuario['pk_usuario'], 'LOGIN_FALLIDO', "Contraseña incorrecta (intento #$intentos)");
    $_SESSION['login_error'] = 'Correo o contraseña incorrectos.';
    header('Location: ../paginas/login.php');
    exit;
}

// 6. Login exitoso
$upd = $pdo->prepare("UPDATE usuarios
                      SET intentos_fallidos = 0,
                          bloqueado_hasta = NULL,
                          ultimo_acceso = NOW()
                      WHERE pk_usuario = :id");
$upd->execute([':id' => $usuario['pk_usuario']]);

session_regenerate_id(true);

$_SESSION['usuario'] = [
    'id'               => (int)$usuario['pk_usuario'],
    'rol_id'           => (int)$usuario['fk_rol'],
    'rol'              => $usuario['rol'],
    'nombres'          => $usuario['nombres'],
    'apellido_paterno' => $usuario['apellido_paterno'],
    'correo'           => $usuario['correo'],
];

registrar_bitacora($pdo, (int)$usuario['pk_usuario'], 'LOGIN_TRADICIONAL', 'Inicio de sesión exitoso');

header('Location: ../paginas/dashboard.php');
exit;