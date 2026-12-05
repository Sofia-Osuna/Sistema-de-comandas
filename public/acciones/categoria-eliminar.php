<?php
// public/acciones/categoria-eliminar.php
// Elimina una categoría. Solo procesa y redirige, no tiene diseño.
require_once __DIR__ . '/../../includes/acciones-categorias.php';

$id = (int) post_texto('id');

if ($id <= 0) {
    redirigir(['ok' => false, 'mensaje' => 'Categoría no válida.']);
}

redirigir($modelo->eliminar($id, $idUsuario, $ip));
