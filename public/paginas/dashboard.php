<?php
/**
 * Beanora - Dashboard (Resumen del Día)
 * Ubicación: public/paginas/dashboard.php
 */

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../modelos/ModeloSP.php';

$paginaActual = 'dashboard';

/* ---------- Fecha en español ---------- */
$meses  = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$hoyStr = date('j') . ' de ' . ucfirst($meses[(int)date('n') - 1]) . ', ' . date('Y');

/* ---------- Valores por defecto ---------- */
$alerta           = null;
$ventasHoy        = 0.0;
$ventasAyer       = 0.0;
$pedidosActivos   = 0;
$enCocina         = 0;
$listos           = 0;
$mesasOcupadas    = 0;
$totalMesas       = 0;
$masVendidoNombre = 'Sin ventas hoy';
$masVendidoCant   = 0;
$ultimosPedidos   = [];
$promedioPrep     = 0;

$ventasHora = [
    'etiquetas' => ['08:00', '10:00', '12:00', '14:00', '16:00', '18:00', '20:00'],
    'valores'   => [0, 0, 0, 0, 0, 0, 0],
];

try {
    // 1. Ventas del día y ayer
    $resVentas = ModeloSP::consultarUno('CALL dashboard_ventas_resumen()');
    if ($resVentas) {
        $ventasHoy  = (float) ($resVentas['ventas_hoy'] ?? 0);
        $ventasAyer = (float) ($resVentas['ventas_ayer'] ?? 0);
    }

    // 2. Pedidos activos
    $resPedidos = ModeloSP::consultarUno('CALL dashboard_pedidos_activos()');
    if ($resPedidos) {
        $pedidosActivos = (int) ($resPedidos['activos'] ?? 0);
        $enCocina       = (int) ($resPedidos['en_cocina'] ?? 0);
        $listos         = (int) ($resPedidos['listos'] ?? 0);
    }

    // 3. Mesas ocupadas
    $resMesas = ModeloSP::consultarUno('CALL dashboard_mesas_resumen()');
    if ($resMesas) {
        $totalMesas    = (int) ($resMesas['total_mesas'] ?? 0);
        $mesasOcupadas = (int) ($resMesas['ocupadas'] ?? 0);
    }

    // 4. Producto más vendido hoy
    $top = ModeloSP::consultarUno('CALL dashboard_producto_mas_vendido()');
    if ($top && (int) ($top['unidades'] ?? 0) > 0) {
        $masVendidoNombre = (string) $top['producto'];
        $masVendidoCant   = (int) $top['unidades'];
    }

    // 5. Alerta de mesa (a partir de 30 minutos)
    $filaAlerta = ModeloSP::consultarUno('CALL dashboard_alerta_mesa(?)', [30]);
    if ($filaAlerta) {
        $meseroStr = trim((string) ($filaAlerta['mesero'] ?? ''));
        $alerta = [
            'mesa'    => (string) ($filaAlerta['cod_mesa'] ?? ''),
            'minutos' => (int) ($filaAlerta['minutos'] ?? 0),
            'mesero'  => $meseroStr !== '' ? $meseroStr : 'Sin asignar',
        ];
    }

    // 6. Últimos 3 pedidos del día
    $filasUltimos = ModeloSP::consultar('CALL dashboard_ultimos_pedidos(?)', [3]);
    $mapEstado = [
        'abierto'    => ['clase' => 'preparando', 'texto' => 'Abierto'],
        'preparando' => ['clase' => 'preparando', 'texto' => 'Preparando'],
        'listo'      => ['clase' => 'listo',      'texto' => 'Listo'],
        'cuenta'     => ['clase' => 'cuenta',     'texto' => 'Esperando Cta.'],
        'pagado'     => ['clase' => 'listo',      'texto' => 'Pagado'],
        'cerrado'    => ['clase' => 'listo',      'texto' => 'Cerrado'],
        'cancelado'  => ['clase' => 'cuenta',     'texto' => 'Cancelado'],
    ];

    foreach ($filasUltimos as $row) {
        $estadoRaw = strtolower((string) ($row['estado'] ?? 'abierto'));
        $est = $mapEstado[$estadoRaw] ?? ['clase' => 'preparando', 'texto' => ucfirst($estadoRaw)];
        $meseroRaw = trim((string) ($row['mesero'] ?? ''));

        $ultimosPedidos[] = [
            'folio'  => !empty($row['cod_pedido']) ? (string) $row['cod_pedido'] : 'PED-' . (int) ($row['pk_pedido'] ?? 0),
            'mesa'   => (string) ($row['cod_mesa'] ?? '-'),
            'mesero' => ($meseroRaw !== '' && $meseroRaw !== '.') ? $meseroRaw : 'Personal',
            'estado' => $est['clase'],
            'texto'  => $est['texto'],
            'total'  => (float) ($row['total'] ?? 0),
        ];
    }

    // 7. Ventas por hora agrupadas en bloques de 2 horas (08:00 a 20:00)
    $filasHoras = ModeloSP::consultar('CALL dashboard_ventas_por_hora()');
    $porHora = [];
    foreach ($filasHoras as $hRow) {
        $porHora[(int) $hRow['hora']] = (float) $hRow['total'];
    }

    $bloques = [8, 10, 12, 14, 16, 18, 20];
    $valoresBloques = [];
    foreach ($bloques as $hInicio) {
        $valoresBloques[] = round(($porHora[$hInicio] ?? 0) + ($porHora[$hInicio + 1] ?? 0), 2);
    }
    $ventasHora['valores'] = $valoresBloques;

} catch (Throwable $e) {
    // Mantiene valores por defecto si aún no hay datos o falla algún SP
}

/* ---------- Variación vs ayer y ocupación ---------- */
if ($ventasAyer > 0) {
    $diffPct       = (($ventasHoy - $ventasAyer) / $ventasAyer) * 100;
    $signo         = $diffPct >= 0 ? '+' : '';
    $claseVar      = $diffPct >= 0 ? 'ok' : 'aviso';
    $flecha        = $diffPct >= 0 ? 'bi-arrow-up' : 'bi-arrow-down';
    $detalleVentas = '<i class="bi ' . $flecha . '"></i> ' . $signo . number_format($diffPct, 1) . '% vs ayer';
} else {
    $claseVar      = 'info';
    $detalleVentas = $ventasHoy > 0 ? 'Primer día con ventas registradas' : 'Sin ventas anteriores';
}

$ocupacionPct = $totalMesas > 0 ? round(($mesasOcupadas / $totalMesas) * 100) : 0;

$tarjetas = [
    [
        'titulo'  => 'Ventas del Día',
        'valor'   => '$' . number_format($ventasHoy, 2),
        'detalle' => $detalleVentas,
        'clase'   => $claseVar,
        'icono'   => 'bi-currency-dollar',
        'tono'    => 'verde',
    ],
    [
        'titulo'  => 'Pedidos Activos',
        'valor'   => (string) $pedidosActivos,
        'detalle' => $enCocina . ' en cocina / ' . $listos . ' listos',
        'clase'   => 'aviso',
        'icono'   => 'bi-bell',
        'tono'    => 'ambar',
    ],
    [
        'titulo'  => 'Mesas Ocupadas',
        'valor'   => $mesasOcupadas . ' / ' . $totalMesas,
        'detalle' => $ocupacionPct . '% de ocupación',
        'clase'   => 'info',
        'icono'   => 'bi-people',
        'tono'    => 'indigo',
    ],
    [
        'titulo'      => 'Más Vendido',
        'valor'       => $masVendidoNombre,
        'detalle'     => $masVendidoCant . ' unidades hoy',
        'clase'       => 'acento',
        'icono'       => 'bi-cup-hot',
        'tono'        => 'ambar',
        'valor_chico' => true,
    ],
];

$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Beanora - Dashboard</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,500&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<div class="d-flex flex-column flex-lg-row">

    <?php include '../../includes/sidebar.php'; ?>

    <main class="contenido-panel flex-grow-1 p-3 p-md-4 p-lg-5">

        <!-- ================= Encabezado ================= -->
        <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
            <div>
                <h1 class="bn-titulo">Resumen del Día</h1>
                <p class="bn-subtitulo">Bienvenido de vuelta. Aquí está el estado actual del restaurante.</p>
            </div>
            <span class="bn-contador align-self-start">
                <i class="bi bi-calendar3" style="color: var(--acento);"></i>
                <?= $e($hoyStr) ?>
            </span>
        </div>

        <!-- ================= Alerta de espera (HU-04) ================= -->
        <?php if ($alerta): ?>
            <div class="bn-alerta d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 p-3 mb-4" role="alert">
                <div class="d-flex align-items-start gap-3">
                    <div class="bn-alerta-icono">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                    </div>
                    <div>
                        <h2 class="bn-alerta-titulo">Alerta de Atención en Mesas</h2>
                        <p class="bn-alerta-texto mb-0">
                            Mesa <?= $e($alerta['mesa']) ?> lleva <strong><?= (int) $alerta['minutos'] ?> min</strong>
                            sin registrar nuevos pedidos o atención.
                            Mesero asignado: <strong><?= $e($alerta['mesero']) ?></strong>.
                        </p>
                    </div>
                </div>
                <a href="mesas.php" class="bn-btn bn-btn-alerta flex-shrink-0 text-decoration-none">Ver Mesa</a>
            </div>
        <?php endif; ?>

        <!-- ================= Tarjetas de resumen (HU-03) ================= -->
        <div class="row g-3 g-xl-4 mb-4">
            <?php foreach ($tarjetas as $t): ?>
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="bn-card bn-stat h-100 p-3 p-xl-4 d-flex align-items-center justify-content-between gap-3">
                        <div class="min-w-0">
                            <p class="bn-stat-etiqueta mb-1"><?= $e($t['titulo']) ?></p>
                            <h3 class="bn-stat-valor <?= !empty($t['valor_chico']) ? 'bn-stat-valor-chico text-truncate' : '' ?> mb-1">
                                <?= $e($t['valor']) ?>
                            </h3>
                            <p class="bn-stat-detalle bn-stat-<?= $e($t['clase']) ?> mb-0"><?= $t['detalle'] ?></p>
                        </div>
                        <div class="bn-stat-icono bn-tono-<?= $e($t['tono']) ?>">
                            <i class="bi <?= $e($t['icono']) ?>"></i>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- ================= Gráfica + últimos pedidos ================= -->
        <div class="row g-3 g-xl-4">

            <!-- Ventas por hora -->
            <div class="col-12 col-lg-8">
                <div class="bn-card h-100 p-3 p-md-4">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h2 class="bn-card-titulo">Ventas por Hora</h2>
                        <span class="bn-en-vivo"><span class="punto"></span> Datos del día</span>
                    </div>
                    <div class="bn-grafica">
                        <canvas id="salesHourlyChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Últimos pedidos -->
            <div class="col-12 col-lg-4">
                <div class="bn-card h-100 p-3 p-md-4 d-flex flex-column">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h2 class="bn-card-titulo">Últimos Pedidos</h2>
                        <a href="pedidos.php" class="enlace-acento">Ver todos</a>
                    </div>

                    <div class="d-flex flex-column gap-2">
                        <?php if (empty($ultimosPedidos)): ?>
                            <p class="text-muted small mb-0 py-3 text-center">No hay pedidos registrados hoy.</p>
                        <?php else: ?>
                            <?php foreach ($ultimosPedidos as $p): ?>
                                <div class="bn-pedido-mini d-flex align-items-center justify-content-between gap-2">
                                    <div>
                                        <span class="bn-num-pedido small">#<?= $e($p['folio']) ?></span>
                                        <p class="small mb-0" style="color: var(--texto-suave);">
                                            Mesa <?= $e($p['mesa']) ?> • <?= $e($p['mesero']) ?>
                                        </p>
                                    </div>
                                    <span class="bn-estado bn-estado-<?= $e($p['estado']) ?>"><?= $e($p['texto']) ?></span>
                                    <span class="fw-bold small" style="color: var(--verde);">$<?= number_format((float) $p['total'], 2) ?></span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <?php if ($promedioPrep > 0): ?>
                        <div class="mt-auto pt-3 text-center small border-top" style="color: var(--texto-suave); border-color: var(--borde) !important;">
                            Promedio de preparación hoy: <strong><?= (int) $promedioPrep ?> min</strong>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
    const ventas = <?= json_encode($ventasHora, JSON_UNESCAPED_UNICODE) ?>;

    new Chart(document.getElementById('salesHourlyChart'), {
        type: 'line',
        data: {
            labels: ventas.etiquetas,
            datasets: [{
                label: 'Ventas ($ MXN)',
                data: ventas.valores,
                borderColor: '#1f3a2b',
                backgroundColor: 'rgba(31, 58, 43, 0.08)',
                fill: true,
                tension: 0.35,
                borderWidth: 2,
                pointBackgroundColor: '#d98a2b'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { grid: { color: '#f0ebe1' }, ticks: { font: { size: 11 } } },
                x: { grid: { display: false }, ticks: { font: { size: 11 } } }
            }
        }
    });
</script>
</body>
</html>