<?php
// public/acciones/ventas-ticket.php?id=N
// Devuelve en JSON el ticket de una venta. Lo llama el botón "Ver Ticket" con fetch().
$RESPUESTA_JSON = true;
$ROLES_PERMITIDOS = ['admin', 'cajero'];   // el ticket lo ven Admin y Cajero (Mesero no: es una cuenta cerrada)
require_once __DIR__ . '/../../includes/acciones-ventas.php';
require_once __DIR__ . '/../../modelos/Venta.php';

$id = Venta::idFiltro($_GET['id'] ?? null);
if ($id <= 0) {
    responder_json(['ok' => false, 'mensaje' => 'Ticket no válido.'], 400);
}

try {
    $ticket = Venta::ticket($id);
} catch (Throwable $e) {
    error_log('[ventas-ticket] ' . $e->getMessage());
    responder_json(['ok' => false, 'mensaje' => 'No se pudo consultar el ticket.'], 500);
}

if ($ticket === null) {
    responder_json(['ok' => false, 'mensaje' => 'El ticket no existe.'], 404);
}

responder_json(['ok' => true, 'ticket' => $ticket]);
