<?php
// includes/auth.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['usuario'])) {
    header('Location: login.php');
    exit;
}

/**
 * Restringe la página a ciertos roles. Debe llamarse ANTES de imprimir cualquier HTML.
 * Uso:  requerirRol(['admin']);
 * El rol sale de la sesión (la llena validar_login.php / google_callback.php), nunca de un parámetro del usuario.
 */
function requerirRol(array $roles): void
{
    $rol = $_SESSION['usuario']['rol'] ?? '';
    if (!in_array($rol, $roles, true)) {
        http_response_code(403);
        exit('Acceso denegado.');
    }
}
