<?php
// public/acciones/pedido-guardar.php
// Crea o edita un pedido (según "id" en el JSON). Responde JSON.
//   Crear : { csrf_token, fk_mesa, fk_usuario, detalles: [{fk_producto, cantidad, notas}] }
//   Editar: lo mismo + id
$ROLES_PERMITIDOS = ['admin', 'mesero'];
require_once __DIR__ . '/../../includes/acciones-pedidos.php';

$id = filter_var($datos['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;

// Un mesero solo toma pedidos a su nombre (se ignora lo que mande el formulario).
if ($rol === 'mesero') {
    $datos['fk_usuario'] = $idUsuario;
}

$resultado = $id > 0
    ? $modelo->actualizar($id, $datos, $idUsuario, $rol, $ip)
    : $modelo->crear($datos, $idUsuario, $ip);

if ($resultado['ok']) {
    aviso_para_pedidos(true, $resultado['mensaje']);
}
responder($resultado, $resultado['ok'] ? 200 : 422);
