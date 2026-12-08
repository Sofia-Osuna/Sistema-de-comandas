<?php
// public/acciones/pedido-avanzar.php
// Avanza UN paso la preparación de un pedido (pendiente -> preparando -> listo -> entregado).
// Solo Cocina y Admin. Responde JSON (lo llama el botón "Avanzar" de public/paginas/pedidos.php).
//   { csrf_token, id }
// Mesero y Cajero NO pueden avanzar el estado: el servidor los rechaza con 403,
// aunque alguien les mande la petición a mano.
$ROLES_PERMITIDOS = ['admin', 'cocina'];
require_once __DIR__ . '/../../includes/acciones-pedidos.php';

$id = filter_var($datos['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;

if ($id <= 0) {
    responder(['ok' => false, 'mensaje' => 'Pedido no válido.'], 422);
}

$resultado = $modelo->avanzarEstado($id, $idUsuario, $rol, $ip);

if ($resultado['ok']) {
    aviso_para_pedidos(true, $resultado['mensaje']);
}
responder($resultado, $resultado['ok'] ? 200 : 422);
