<?php
// includes/acciones-ventas.php
// Comprobaciones COMUNES de las acciones de solo lectura de Cuentas y Ventas
// (ventas-ticket.php y ventas-exportar.php): sesión, rol y método GET.
// Cada archivo define ANTES de incluirlo: $ROLES_PERMITIDOS (por defecto, solo Admin).
//   ventas-ticket.php   -> ['admin', 'cajero']   (ver el ticket)
//   ventas-exportar.php -> ['admin']             (exportar el reporte)
//
// Antes de incluirlo, el archivo puede definir  $RESPUESTA_JSON = true;  para que los
// errores salgan como JSON (lo usa el JavaScript del ticket). Si no, salen como texto.
//
// Al terminar deja disponibles: $idUsuario, $ip y responder_json().

require_once __DIR__ . '/csrf.php';          // inicia la sesión

/** Responde JSON y termina. */
function responder_json(array $cuerpo, int $codigoHttp = 200): void
{
    http_response_code($codigoHttp);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($cuerpo, JSON_UNESCAPED_UNICODE);
    exit;
}

function negar_acceso(string $mensaje, int $codigoHttp): void
{
    if (!empty($GLOBALS['RESPUESTA_JSON'])) {
        responder_json(['ok' => false, 'mensaje' => $mensaje], $codigoHttp);
    }
    http_response_code($codigoHttp);
    exit($mensaje);
}

// 1) Sesión iniciada (la crea el login; aquí solo se lee).
if (empty($_SESSION['usuario']['id'])) {
    negar_acceso('Tu sesión expiró. Vuelve a iniciar sesión.', 401);
}

// 2) Rol. Sale de la sesión, nunca de lo que mande el navegador.
if (!in_array(($_SESSION['usuario']['rol'] ?? ''), $ROLES_PERMITIDOS ?? ['admin'], true)) {
    negar_acceso('Acceso denegado.', 403);
}

// 3) Solo GET: son consultas, no modifican nada.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    negar_acceso('Método no permitido.', 405);
}

$idUsuario = (int) $_SESSION['usuario']['id'];
$ip        = $_SERVER['REMOTE_ADDR'] ?? '';
