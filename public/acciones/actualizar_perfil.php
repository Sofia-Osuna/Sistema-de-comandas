<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../modelos/Conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../paginas/perfil.php');
    exit;
}

$idUsuario = (int)($_SESSION['usuario']['id'] ?? 0);
if ($idUsuario <= 0) {
    header('Location: ../paginas/login.php');
    exit;
}

$conexionObj = new Conexion();
$pdo = $conexionObj->conectar();

function registrarBitacoraPerfil(PDO $pdo, int $idUsuario, string $accion, string $detalle): void
{
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $sql = "INSERT INTO bitacora (fk_usuario, accion, detalle, ip, fecha, hora)
                VALUES (:fk_usuario, :accion, :detalle, :ip, CURDATE(), CURTIME())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':fk_usuario' => $idUsuario,
            ':accion'     => $accion,
            ':detalle'    => mb_substr($detalle, 0, 255),
            ':ip'         => $ip,
        ]);
    } catch (Throwable $e) {
        // No bloquear la operación si falla bitácora
    }
}

$accion = $_POST['accion'] ?? '';

// Consultar usuario actual en BD
$stmt = $pdo->prepare("SELECT * FROM usuarios WHERE pk_usuario = :id LIMIT 1");
$stmt->execute([':id' => $idUsuario]);
$usuarioActual = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$usuarioActual) {
    header('Location: ../acciones/logout.php');
    exit;
}

// ================= 1. ACTUALIZAR DATOS PERSONALES =================
if ($accion === 'datos') {
    $nombres         = trim($_POST['nombres'] ?? '');
    $apellidoPaterno = trim($_POST['apellido_paterno'] ?? '');
    $apellidoMaterno = trim($_POST['apellido_materno'] ?? '');
    $correo          = trim($_POST['correo'] ?? '');

    if ($nombres === '' || mb_strlen($nombres) > 50) {
        $_SESSION['perfil_error'] = 'El nombre es obligatorio (máximo 50 caracteres).';
        header('Location: ../paginas/perfil.php');
        exit;
    }

    if ($apellidoPaterno === '' || mb_strlen($apellidoPaterno) > 40) {
        $_SESSION['perfil_error'] = 'El apellido paterno es obligatorio (máximo 40 caracteres).';
        header('Location: ../paginas/perfil.php');
        exit;
    }

    if (mb_strlen($apellidoMaterno) > 40) {
        $_SESSION['perfil_error'] = 'El apellido materno no puede superar 40 caracteres.';
        header('Location: ../paginas/perfil.php');
        exit;
    }

    if ($correo === '' || mb_strlen($correo) > 100 || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['perfil_error'] = 'Ingresa un correo electrónico válido.';
        header('Location: ../paginas/perfil.php');
        exit;
    }

    // Verificar que no pertenezca a otro usuario
    $dup = $pdo->prepare("SELECT pk_usuario FROM usuarios WHERE correo = :correo AND pk_usuario <> :id LIMIT 1");
    $dup->execute([
        ':correo' => $correo,
        ':id'     => $idUsuario,
    ]);
    if ($dup->fetch()) {
        $_SESSION['perfil_error'] = 'Ese correo electrónico ya está registrado por otro usuario.';
        header('Location: ../paginas/perfil.php');
        exit;
    }

    $upd = $pdo->prepare("UPDATE usuarios
                          SET nombres = :nombres,
                              apellido_paterno = :ap_paterno,
                              apellido_materno = :ap_materno,
                              correo = :correo
                          WHERE pk_usuario = :id");
    $upd->execute([
        ':nombres'    => $nombres,
        ':ap_paterno' => $apellidoPaterno,
        ':ap_materno' => $apellidoMaterno !== '' ? $apellidoMaterno : null,
        ':correo'     => $correo,
        ':id'         => $idUsuario,
    ]);

    // Actualizar datos clave en sesión
    $_SESSION['usuario']['nombres']          = $nombres;
    $_SESSION['usuario']['apellido_paterno'] = $apellidoPaterno;
    $_SESSION['usuario']['correo']           = $correo;
    if (empty($_SESSION['usuario']['foto'])) {
        $_SESSION['usuario']['nombre_completo'] = trim($nombres . ' ' . $apellidoPaterno);
    }

    registrarBitacoraPerfil($pdo, $idUsuario, 'ACTUALIZAR_PERFIL', 'Actualizó sus datos personales desde Mi perfil');

    $_SESSION['perfil_exito'] = 'Tus datos personales se actualizaron correctamente.';
    header('Location: ../paginas/perfil.php');
    exit;
}

// ================= 2. CAMBIAR / CREAR CONTRASEÑA =================
if ($accion === 'clave') {
    $actual        = $_POST['actual'] ?? '';
    $nueva         = $_POST['nueva'] ?? '';
    $confirmar     = $_POST['confirmar'] ?? '';
    $tienePassword = !empty($usuarioActual['password_hash']);

    if ($tienePassword) {
        if ($actual === '' || !password_verify($actual, (string)$usuarioActual['password_hash'])) {
            $_SESSION['perfil_error'] = 'La contraseña actual es incorrecta.';
            header('Location: ../paginas/perfil.php');
            exit;
        }
    }

    if (strlen($nueva) < 8 || strlen($nueva) > 72) {
        $_SESSION['perfil_error'] = 'La nueva contraseña debe tener entre 8 y 72 caracteres.';
        header('Location: ../paginas/perfil.php');
        exit;
    }

    if (!preg_match('/[A-Za-z]/', $nueva) || !preg_match('/\d/', $nueva)) {
        $_SESSION['perfil_error'] = 'La nueva contraseña debe incluir letras y números.';
        header('Location: ../paginas/perfil.php');
        exit;
    }

    if ($nueva !== $confirmar) {
        $_SESSION['perfil_error'] = 'La confirmación de la contraseña no coincide.';
        header('Location: ../paginas/perfil.php');
        exit;
    }

    if ($tienePassword && password_verify($nueva, (string)$usuarioActual['password_hash'])) {
        $_SESSION['perfil_error'] = 'La nueva contraseña debe ser distinta a la actual.';
        header('Location: ../paginas/perfil.php');
        exit;
    }

    $nuevoHash = password_hash($nueva, PASSWORD_BCRYPT);

    $updClave = $pdo->prepare("UPDATE usuarios
                               SET password_hash = :hash,
                                   intentos_fallidos = 0,
                                   bloqueado_hasta = NULL
                               WHERE pk_usuario = :id");
    $updClave->execute([
        ':hash' => $nuevoHash,
        ':id'   => $idUsuario,
    ]);

    $detalleClave = $tienePassword
        ? 'Cambió su contraseña desde Mi perfil'
        : 'Creó una contraseña para su cuenta desde Mi perfil';

    registrarBitacoraPerfil($pdo, $idUsuario, 'CAMBIO_PASSWORD', $detalleClave);

    $_SESSION['perfil_exito'] = $tienePassword
        ? 'Tu contraseña se actualizó correctamente.'
        : 'Tu contraseña se creó correctamente. Ya puedes iniciar sesión con tu correo y contraseña.';
    header('Location: ../paginas/perfil.php');
    exit;
}

header('Location: ../paginas/perfil.php');
exit;