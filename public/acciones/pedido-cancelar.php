<?php
// public/acciones/pedido-cancelar.php
// Cancela un pedido abierto (estado = 'cancelado' + motivo). No borra nada.
//   { csrf_token, id, motivo, obs }
$ROLES_PERMITIDOS = ['admin', 'mesero'];
require_once __DIR__ . '/../../includes/acciones-pedidos.php';

$id     = filter_var($datos['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
$motivo = is_string($datos['motivo'] ?? null) ? $datos['motivo'] : '';
$obs    = is_string($datos['obs'] ?? null) ? $datos['obs'] : '';

if ($id <= 0) {
    responder(['ok' => false, 'mensaje' => 'Pedido no válido.'], 422);
}

$resultado = $modelo->cancelar($id, $motivo, $obs, $idUsuario, $rol, $ip);

if ($resultado['ok']) {
    aviso_para_pedidos(true, $resultado['mensaje']);
}
responder($resultado, $resultado['ok'] ? 200 : 422);
