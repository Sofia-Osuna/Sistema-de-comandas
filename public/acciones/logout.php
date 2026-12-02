<?php
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../modelos/Conexion.php';

$usuarioId = !empty($_SESSION['usuario']['id']) ? (int)$_SESSION['usuario']['id'] : null;

if ($usuarioId !== null) {
    try {
        $conexionObj = new Conexion();
        $pdo = $conexionObj->conectar();

        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $sql = "INSERT INTO bitacora (fk_usuario, accion, detalle, ip, fecha, hora)
                VALUES (:fk_usuario, :accion, :detalle, :ip, CURDATE(), CURTIME())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':fk_usuario' => $usuarioId,
            ':accion'     => 'LOGOUT',
            ':detalle'    => 'Cierre de sesión manual',
            ':ip'         => $ip,
        ]);
    } catch (Throwable $e) {
        // No detener el cierre de sesión si falla el registro en bitácora
    }
}

// Vaciar variables de sesión
$_SESSION = [];

// Borrar cookie de sesión si existe
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

header('Location: ../paginas/login.php');
exit;