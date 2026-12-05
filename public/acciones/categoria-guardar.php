<?php
// public/acciones/categoria-guardar.php
// Crea o edita una categoría (según id). Solo procesa y redirige, no tiene diseño.
require_once __DIR__ . '/../../includes/acciones-categorias.php';

$id        = (int) post_texto('id');
$categoria = post_texto('categoria');

$resultado = $id > 0
    ? $modelo->actualizar($id, $categoria, $idUsuario, $ip)
    : $modelo->crear($categoria, $idUsuario, $ip);

if ($resultado['ok']) {
    redirigir($resultado);                       // éxito: vuelve a la tabla
}

// Error: regresa al formulario con lo que escribió la persona.
$resultado['form'] = ['id' => $id, 'categoria' => trim($categoria)];
redirigir(
    $resultado,
    '../paginas/formulario-categoria.php' . ($id > 0 ? '?id=' . $id : '')
);
