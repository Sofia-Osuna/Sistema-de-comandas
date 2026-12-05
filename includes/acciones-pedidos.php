<?php
// includes/acciones-pedidos.php
// Comprobaciones COMUNES de las acciones de pedidos (sesión, rol, POST, CSRF y
// conexión). Estas acciones las llama JavaScript con fetch(), así que responden
// JSON en lugar de redirigir.
//
// Al terminar deja disponibles: $modelo (Pedido), $idUsuario, $rol, $ip y $datos
// (el JSON recibido, ya decodificado).
//
// Cada archivo debe definir ANTES de incluir este: $ROLES_PERMITIDOS = ['admin', 'mesero'];

require_once __DIR__ . '/csrf.php';          // inicia la sesión

/** Responde JSON y termina. */
function responder(array $cuerpo, int $codigoHttp = 200): void
{
    http_response_code($codigoHttp);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($cuerpo, JSON_UNESCAPED_UNICODE);
    exit;
}

// 1) Sesión y rol. El login guarda $_SESSION['usuario'] = ['id' => ..., 'rol' => ..., ...]
if (empty($_SESSION['usuario']['id'])) {
    responder(['ok' => false, 'mensaje' => 'Tu sesión expiró. Vuelve a iniciar sesión.'], 401);
}
$idUsuario = (int) $_SESSION['usuario']['id'];
$rol       = (string) ($_SESSION['usuario']['rol'] ?? '');

if (!in_array($rol, $ROLES_PERMITIDOS ?? ['admin'], true)) {
    responder(['ok' => false, 'mensaje' => 'No tienes permiso para esta acción.'], 403);
}

// 2) Solo POST.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    responder(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
}

// 3) Cuerpo JSON (máx. 64 KB) y CSRF.
$crudo = file_get_contents('php://input', false, null, 0, 65537);
if ($crudo === false || strlen($crudo) > 65536) {
    responder(['ok' => false, 'mensaje' => 'La solicitud es demasiado grande.'], 413);
}
$datos = json_decode($crudo, true);
if (!is_array($datos)) {
    responder(['ok' => false, 'mensaje' => 'Solicitud no válida.'], 400);
}
if (!csrf_validar($datos['csrf_token'] ?? null)) {
    responder(['ok' => false, 'mensaje' => 'La sesión del formulario expiró. Recarga la página e intenta de nuevo.'], 403);
}

// 4) Conexión y modelo. Un error de conexión no debe mostrar rutas ni claves.
try {
    require_once __DIR__ . '/../modelos/Conexion.php';
    require_once __DIR__ . '/../modelos/Pedido.php';
    $modelo = new Pedido((new Conexion())->conectar());
} catch (Throwable $e) {
    error_log('[pedidos] ' . $e->getMessage());
    responder(['ok' => false, 'mensaje' => 'No se pudo conectar con la base de datos.'], 500);
}

$ip = $_SERVER['REMOTE_ADDR'] ?? '';

/** Guarda un aviso para mostrarlo una sola vez en pedidos.php después de redirigir. */
function aviso_para_pedidos(bool $ok, string $mensaje): void
{
    $_SESSION['flash_pedidos'] = ['ok' => $ok, 'mensaje' => $mensaje];
}
