<?php
// includes/acciones-admin.php
// Comprobaciones COMUNES de las acciones que solo puede hacer un administrador
// (public/acciones/producto_guardar.php, mesa_guardar.php). Cada acción lo incluye en su
// primera línea, así ninguna puede olvidarse de revisar sesión, rol y método HTTP.
//
// Al terminar deja disponibles: $idUsuario, $ip y post_texto().
// El token CSRF lo valida cada acción, porque el aviso de error depende de la pantalla a la que se regresa.

require_once __DIR__ . '/csrf.php';          // inicia la sesión

// 1) Sesión iniciada (la sesión la crea el login; aquí solo se lee).
if (empty($_SESSION['usuario']['id'])) {
    header('Location: ../paginas/login.php');
    exit;
}

// 2) Rol. Sale de la sesión, nunca de lo que mande el navegador.
if (($_SESSION['usuario']['rol'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Acceso denegado.');
}

// 3) Solo POST (nunca un GET que modifique datos).
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido.');
}

$idUsuario = (int) $_SESSION['usuario']['id'];
$ip        = $_SERVER['REMOTE_ADDR'] ?? '';

/** Lee un campo del POST como texto; si llega un arreglo (campo[]=x) lo ignora. */
function post_texto(string $campo): string
{
    $v = $_POST[$campo] ?? '';
    return is_string($v) ? $v : '';
}
