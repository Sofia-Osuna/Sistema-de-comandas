<?php
// public/acciones/ventas-exportar.php?fecha=AAAA-MM-DD&mesero=N&pago=N
// Descarga un CSV (se abre en Excel) con las ventas de los filtros activos.
$ROLES_PERMITIDOS = ['admin'];   // exportar el reporte es solo Admin (Cajero consulta en pantalla, no exporta)
require_once __DIR__ . '/../../includes/acciones-ventas.php';
require_once __DIR__ . '/../../modelos/Venta.php';
require_once __DIR__ . '/../../modelos/Bitacora.php';

$fecha    = Venta::fechaValida($_GET['fecha'] ?? null);
$idMesero = Venta::idFiltro($_GET['mesero'] ?? null);
$idMetodo = Venta::idFiltro($_GET['pago'] ?? null);

try {
    $ventas = Venta::listar($fecha, $idMesero, $idMetodo);
} catch (Throwable $e) {
    error_log('[ventas-exportar] ' . $e->getMessage());
    negar_acceso('No se pudo generar el reporte.', 500);
}

/**
 * Evita la "inyección de fórmulas": si una celda empieza con = + - @ (o tabulador/retorno),
 * Excel la ejecutaría como fórmula. Se antepone una comilla para que se lea como texto.
 */
function celda_csv($valor): string
{
    $texto = (string) $valor;
    return preg_match('/^[=+\-@\t\r]/', $texto) ? "'" . $texto : $texto;
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="ventas_' . $fecha . '.csv"');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$salida = fopen('php://output', 'w');
fwrite($salida, "\xEF\xBB\xBF");   // BOM para que Excel respete los acentos

fputcsv($salida, ['Pedido', 'Mesa', 'Mesero', 'Cajero', 'Metodo de pago', 'Fecha', 'Hora', 'Total'], ',', '"', '');
$suma = 0.0;
foreach ($ventas as $v) {
    $suma += (float) $v['total'];
    fputcsv($salida, [
        celda_csv($v['cod_pedido']),
        celda_csv($v['cod_mesa']),
        celda_csv($v['mesero']),
        celda_csv($v['cajero']),
        celda_csv($v['metodo']),
        date('d/m/Y', strtotime($v['fecha'])),
        substr((string) $v['hora'], 0, 5),
        number_format((float) $v['total'], 2, '.', ''),
    ], ',', '"', '');
}
fputcsv($salida, ['', '', '', '', '', '', 'TOTAL', number_format($suma, 2, '.', '')], ',', '"', '');
fclose($salida);

// Quién exportó qué queda en la bitácora (son datos de ventas).
Bitacora::registrar($idUsuario, 'EXPORTAR_VENTAS', 'Exportó ' . count($ventas) . ' ventas del ' . $fecha, $ip);
