<?php
// includes/auth.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['usuario'])) {
    header('Location: login.php');
    exit;
}

/** Rol de la sesión (lo llena validar_login.php / google_callback.php con roles.rol: admin | mesero | cocina | cajero). */
function rolSesion(): string
{
    return (string) ($_SESSION['usuario']['rol'] ?? '');
}

/**
 * Restringe la página a ciertos roles. Debe llamarse ANTES de imprimir cualquier HTML.
 * Uso:  requerirRol(['admin']);
 * El rol sale de la sesión (la llena validar_login.php / google_callback.php), nunca de un parámetro del usuario.
 *
 * Patrón único para las PÁGINAS (HTML): 403 con una página sencilla y un enlace
 * para volver al dashboard. Las acciones JSON (pedidos) y de descarga (ventas)
 * usan su propio 403 en JSON/texto, porque una redirección rompería el fetch o el CSV.
 */
function requerirRol(array $roles): void
{
    $rol = rolSesion();
    if (!in_array($rol, $roles, true)) {
        http_response_code(403);
        $permitidos = htmlspecialchars(implode(', ', $roles), ENT_QUOTES, 'UTF-8');
        exit('<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Acceso denegado | Beanora</title></head>'
            . '<body style="font-family:system-ui,sans-serif;max-width:560px;margin:10vh auto;padding:0 1rem;color:#222;">'
            . '<h1>Acceso denegado (403)</h1>'
            . '<p>Tu rol no tiene permiso para ver esta página.</p>'
            . '<p>Roles permitidos: <strong>' . $permitidos . '</strong></p>'
            . '<p><a href="dashboard.php">Volver al inicio</a></p>'
            . '</body></html>');
    }
}
