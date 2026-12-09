<?php
/**
 * Beanora - Dashboard (Resumen Operativo)
 * Ubicación: public/paginas/dashboard.php
 */

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../modelos/Conexion.php';

$paginaActual = 'dashboard';
$rolActual    = strtolower((string) ($_SESSION['usuario']['rol'] ?? $_SESSION['rol'] ?? ''));

$puedePedidos = in_array($rolActual, ['admin', 'mesero'], true);
$puedeMesas   = in_array($rolActual, ['admin', 'mesero', 'cajero'], true);
$esCocina     = ($rolActual === 'cocina');
$esAdmin      = ($rolActual === 'admin');

/* ---------- Fecha en español ---------- */
$meses  = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$hoyStr = date('j') . ' de ' . ucfirst($meses[(int)date('n') - 1]) . ', ' . date('Y');

/* ---------- Valores por defecto ---------- */
$alerta            = null;
$pedidosActivos    = 0;
$enCocina          = 0;
$listos            = 0;
$mesasOcupadas     = 0;
$totalMesas        = 0;
$masPedidoNombre   = 'Sin pedidos aún';
$masPedidoCant     = 0;
$productosAgotados = 0;
$stockBajoTotal    = 0;
$ultimosPedidos    = [];
$alertasInventario = [];

$actividadHora = [
    'etiquetas' => ['08:00', '10:00', '12:00', '14:00', '16:00', '18:00', '20:00'],
    'valores'   => [0, 0, 0, 0, 0, 0, 0],
];

/**
 * Calcula el estado visible de un pedido igual que en Pedido.php:
 * cancelado | pagado -> entregado | abierto -> renglón más atrasado (pendiente < preparando < listo < entregado).
 */
$calcularEstadoVisible = static function (string $estadoPedido, array $estatusRenglones): string {
    if ($estadoPedido === 'cancelado') {
        return 'cancelado';
    }
    if ($estadoPedido === 'pagado') {
        return 'entregado';
    }
    $validos = array_values(array_filter($estatusRenglones, static fn($st) => $st !== 'cancelado'));
    foreach (['pendiente', 'preparando', 'listo'] as $etapa) {
        if (in_array($etapa, $validos, true)) {
            return $etapa;
        }
    }
    return !empty($validos) ? 'entregado' : 'pendiente';
};

try {
    $pdo = (new Conexion())->conectar();

    // 1. Mesas activas y ocupadas / esperando cuenta
    try {
        $stmtMesas = $pdo->query("
            SELECT
                COUNT(*) AS total_mesas,
                SUM(CASE WHEN estado IN ('ocupada', 'esperando_cuenta') THEN 1 ELSE 0 END) AS ocupadas
            FROM mesas
            WHERE estatus = '1'
        ");
        if ($rowMesas = $stmtMesas->fetch(PDO::FETCH_ASSOC)) {
            $totalMesas    = (int) ($rowMesas['total_mesas'] ?? 0);
            $mesasOcupadas = (int) ($rowMesas['ocupadas'] ?? 0);
        }
    } catch (Throwable $e) {
        error_log('[Beanora] dash mesas: ' . $e->getMessage());
    }

    // 2. Pedidos activos reales: pedidos abiertos que NO estén ya completamente entregados
    //    y conteo de renglones en cocina (pendiente/preparando) o listos.
    try {
        $stmtPed = $pdo->query("
            SELECT
                p.pk_pedido,
                p.estado AS estado_pedido,
                GROUP_CONCAT(dp.estatus) AS estatus_lineas,
                SUM(CASE WHEN dp.estatus IN ('pendiente', 'preparando') THEN 1 ELSE 0 END) AS en_cocina,
                SUM(CASE WHEN dp.estatus = 'listo' THEN 1 ELSE 0 END) AS listos
            FROM pedidos p
            LEFT JOIN detalles_pedido dp ON dp.fk_pedido = p.pk_pedido AND dp.estatus <> 'cancelado'
            WHERE p.estado = 'abierto'
            GROUP BY p.pk_pedido, p.estado
        ");
        $filasActivos = $stmtPed ? $stmtPed->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($filasActivos as $fp) {
            $listaEst = $fp['estatus_lineas'] !== null && $fp['estatus_lineas'] !== ''
                ? explode(',', (string) $fp['estatus_lineas'])
                : [];
            $visible = $calcularEstadoVisible((string) $fp['estado_pedido'], $listaEst);
            if (in_array($visible, ['pendiente', 'preparando', 'listo'], true)) {
                $pedidosActivos++;
                $enCocina += (int) ($fp['en_cocina'] ?? 0);
                $listos   += (int) ($fp['listos'] ?? 0);
            }
        }
    } catch (Throwable $e) {
        error_log('[Beanora] dash pedidos_activos: ' . $e->getMessage());
    }

    // 3. Producto más pedido (por unidades solicitadas en detalles_pedido)
    try {
        $stmtTop = $pdo->query("
            SELECT pr.producto, COALESCE(SUM(dp.cantidad), 0) AS unidades
            FROM detalles_pedido dp
            INNER JOIN pedidos p ON p.pk_pedido = dp.fk_pedido
            INNER JOIN productos pr ON pr.pk_producto = dp.fk_producto
            WHERE p.estado <> 'cancelado'
              AND dp.estatus <> 'cancelado'
            GROUP BY pr.pk_producto, pr.producto
            ORDER BY unidades DESC
            LIMIT 1
        ");
        if ($top = $stmtTop->fetch(PDO::FETCH_ASSOC)) {
            if ((int) ($top['unidades'] ?? 0) > 0) {
                $masPedidoNombre = (string) $top['producto'];
                $masPedidoCant   = (int) $top['unidades'];
            }
        }
    } catch (Throwable $e) {
        error_log('[Beanora] dash mas_pedido: ' . $e->getMessage());
    }

    // 4. Alerta de mesa ocupada >= 30 min con pedido abierto
    try {
        $stmtAlerta = $pdo->query("
            SELECT
                m.cod_mesa,
                TIMESTAMPDIFF(MINUTE, MIN(p.fecha_hora), NOW()) AS minutos,
                CONCAT(COALESCE(u.nombres, ''), ' ', COALESCE(u.apellido_paterno, '')) AS mesero
            FROM mesas m
            INNER JOIN pedidos p ON p.fk_mesa = m.pk_mesa AND p.estado = 'abierto'
            LEFT JOIN usuarios u ON u.pk_usuario = p.fk_usuario
            WHERE m.estatus = '1' AND m.estado <> 'libre'
            GROUP BY m.pk_mesa, m.cod_mesa, u.nombres, u.apellido_paterno
            HAVING minutos >= 30
            ORDER BY minutos DESC
            LIMIT 1
        ");
        if ($filaAlerta = $stmtAlerta->fetch(PDO::FETCH_ASSOC)) {
            $meseroStr = trim((string) ($filaAlerta['mesero'] ?? ''));
            $alerta = [
                'mesa'    => (string) ($filaAlerta['cod_mesa'] ?? ''),
                'minutos' => (int) ($filaAlerta['minutos'] ?? 0),
                'mesero'  => $meseroStr !== '' ? $meseroStr : 'Sin asignar',
            ];
        }
    } catch (Throwable $e) {
        error_log('[Beanora] dash alerta: ' . $e->getMessage());
    }

    // 5. Últimos pedidos (todos los recientes, mostrando su estado real)
    try {
        $stmtUltimos = $pdo->query("
            SELECT
                p.pk_pedido,
                p.cod_pedido,
                p.estado AS estado_pedido,
                m.cod_mesa,
                CONCAT(COALESCE(u.nombres, ''), ' ', COALESCE(u.apellido_paterno, '')) AS mesero,
                GROUP_CONCAT(dp.estatus) AS estatus_lineas
            FROM pedidos p
            LEFT JOIN mesas m ON m.pk_mesa = p.fk_mesa
            LEFT JOIN usuarios u ON u.pk_usuario = p.fk_usuario
            LEFT JOIN detalles_pedido dp ON dp.fk_pedido = p.pk_pedido
            GROUP BY p.pk_pedido, p.cod_pedido, p.estado, m.cod_mesa, u.nombres, u.apellido_paterno
            ORDER BY p.pk_pedido DESC
            LIMIT 6
        ");
        $filasUltimos = $stmtUltimos ? $stmtUltimos->fetchAll(PDO::FETCH_ASSOC) : [];

        $mapEstado = [
            'pendiente'  => ['clase' => 'preparando', 'texto' => 'Pendiente'],
            'preparando' => ['clase' => 'preparando', 'texto' => 'Preparando'],
            'listo'      => ['clase' => 'listo',      'texto' => 'Listo'],
            'entregado'  => ['clase' => 'listo',      'texto' => 'Entregado'],
            'cancelado'  => ['clase' => 'cuenta',     'texto' => 'Cancelado'],
        ];

        foreach ($filasUltimos as $row) {
            $listaEst = $row['estatus_lineas'] !== null && $row['estatus_lineas'] !== ''
                ? explode(',', (string) $row['estatus_lineas'])
                : [];
            $visible = $calcularEstadoVisible((string) ($row['estado_pedido'] ?? 'abierto'), $listaEst);
            $est = $mapEstado[$visible] ?? ['clase' => 'preparando', 'texto' => ucfirst($visible)];
            $meseroRaw = trim((string) ($row['mesero'] ?? ''));

            $ultimosPedidos[] = [
                'folio'  => !empty($row['cod_pedido']) ? (string) $row['cod_pedido'] : 'PED-' . (int) ($row['pk_pedido'] ?? 0),
                'mesa'   => (string) ($row['cod_mesa'] ?? '-'),
                'mesero' => ($meseroRaw !== '' && $meseroRaw !== '.') ? $meseroRaw : 'Personal',
                'estado' => $est['clase'],
                'texto'  => $est['texto'],
            ];
        }
    } catch (Throwable $e) {
        error_log('[Beanora] dash ultimos_pedidos: ' . $e->getMessage());
    }

    // 6. Alertas de inventario (agotados o stock <= 5)
    try {
        $stmtInv = $pdo->query("
            SELECT pk_producto, producto, stock, estado
            FROM productos
            WHERE estatus = '1' AND (estado = 'agotado' OR stock <= 5)
            ORDER BY stock ASC, producto ASC
            LIMIT 5
        ");
        $alertasInventario = $stmtInv ? $stmtInv->fetchAll(PDO::FETCH_ASSOC) : [];

        $stmtCountInv = $pdo->query("
            SELECT
                SUM(CASE WHEN estado = 'agotado' OR stock <= 0 THEN 1 ELSE 0 END) AS agotados,
                SUM(CASE WHEN (estado <> 'agotado' AND stock > 0 AND stock <= 5) THEN 1 ELSE 0 END) AS stock_bajo
            FROM productos
            WHERE estatus = '1'
        ");
        if ($resInv = $stmtCountInv->fetch(PDO::FETCH_ASSOC)) {
            $productosAgotados = (int) ($resInv['agotados'] ?? 0);
            $stockBajoTotal    = (int) ($resInv['stock_bajo'] ?? 0);
        }
    } catch (Throwable $e) {
        error_log('[Beanora] dash inventario: ' . $e->getMessage());
    }

    // 7. Unidades pedidas por hora en bloques de 2 horas (08:00 a 20:00)
    try {
        $stmtHoras = $pdo->query("
            SELECT HOUR(p.fecha_hora) AS hora, COALESCE(SUM(dp.cantidad), 0) AS unidades
            FROM pedidos p
            INNER JOIN detalles_pedido dp ON dp.fk_pedido = p.pk_pedido
            WHERE p.estado <> 'cancelado'
              AND dp.estatus <> 'cancelado'
            GROUP BY HOUR(p.fecha_hora)
        ");
        $porHora = [];
        if ($stmtHoras) {
            foreach ($stmtHoras->fetchAll(PDO::FETCH_ASSOC) as $hRow) {
                $porHora[(int) $hRow['hora']] = (int) $hRow['unidades'];
            }
        }

        $bloques = [8, 10, 12, 14, 16, 18, 20];
        $valoresBloques = [];
        foreach ($bloques as $hInicio) {
            $valoresBloques[] = ($porHora[$hInicio] ?? 0) + ($porHora[$hInicio + 1] ?? 0);
        }
        $actividadHora['valores'] = $valoresBloques;
    } catch (Throwable $e) {
        error_log('[Beanora] dash horas: ' . $e->getMessage());
    }
} catch (Throwable $e) {
    error_log('[Beanora] dashboard conexion: ' . $e->getMessage());
}

$ocupacionPct      = $totalMesas > 0 ? round(($mesasOcupadas / $totalMesas) * 100) : 0;
$alertasStockTotal = $productosAgotados + $stockBajoTotal;

$tarjetas = [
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
        'titulo'      => 'Más Pedido',
        'valor'       => $masPedidoNombre,
        'detalle'     => $masPedidoCant . ' unidades solicitadas',
        'clase'       => 'acento',
        'icono'       => 'bi-cup-hot',
        'tono'        => 'verde',
        'valor_chico' => true,
    ],
    [
        'titulo'  => 'Alertas de Stock',
        'valor'   => (string) $alertasStockTotal,
        'detalle' => $productosAgotados . ' agotados / ' . $stockBajoTotal . ' stock bajo',
        'clase'   => $productosAgotados > 0 ? 'aviso' : 'ok',
        'icono'   => 'bi-box-seam',
        'tono'    => $productosAgotados > 0 ? 'ambar' : 'verde',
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

        <!-- ================= Encabezado y accesos rápidos por rol ================= -->
        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4">
            <div>
                <h1 class="bn-titulo">Resumen Operativo</h1>
                <p class="bn-subtitulo">Estado en tiempo real del salón, comandas e inventario.</p>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <?php if ($puedePedidos): ?>
                    <a href="formulario-pedidos.php" class="bn-btn bn-btn-verde text-decoration-none">
                        <i class="bi bi-plus-lg"></i> Nuevo Pedido
                    </a>
                <?php endif; ?>
                <?php if ($puedeMesas): ?>
                    <a href="mesas.php" class="bn-btn text-decoration-none" style="background: var(--blanco, #fff); border: 1px solid var(--borde, #e2ddd3); color: var(--texto, #222);">
                        <i class="bi bi-grid-3x3-gap"></i> Mesas
                    </a>
                <?php endif; ?>
                <?php if ($esCocina): ?>
                    <a href="cocina.php" class="bn-btn bn-btn-verde text-decoration-none">
                        <i class="bi bi-fire"></i> Ir a Cocina
                    </a>
                <?php endif; ?>
                <?php if ($esAdmin): ?>
                    <a href="formulario-producto.php" class="bn-btn text-decoration-none" style="background: var(--blanco, #fff); border: 1px solid var(--borde, #e2ddd3); color: var(--texto, #222);">
                        <i class="bi bi-cup-hot"></i> Nuevo Producto
                    </a>
                <?php endif; ?>
                <span class="bn-contador">
                    <i class="bi bi-calendar3" style="color: var(--acento);"></i>
                    <?= $e($hoyStr) ?>
                </span>
            </div>
        </div>

        <!-- ================= Tarjetas de resumen operativo ================= -->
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

        <!-- ================= Gráfica de unidades pedidas + columna lateral ================= -->
        <div class="row g-3 g-xl-4">

            <!-- Ritmo de comandas por hora -->
            <div class="col-12 col-lg-8">
                <div class="bn-card h-100 p-3 p-md-4">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h2 class="bn-card-titulo">Unidades Pedidas por Hora</h2>
                        <span class="bn-en-vivo"><span class="punto"></span> Comandas</span>
                    </div>
                    <div class="bn-grafica">
                        <canvas id="hourlyOrdersChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Últimos pedidos + disponibilidad de productos -->
            <div class="col-12 col-lg-4 d-flex flex-column gap-4">

                <!-- Últimos pedidos -->
                <div class="bn-card p-3 p-md-4 d-flex flex-column">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h2 class="bn-card-titulo">Últimos Pedidos</h2>
                        <?php if ($puedePedidos || $esCocina): ?>
                            <a href="<?= $esCocina ? 'cocina.php' : 'pedidos.php' ?>" class="enlace-acento">Ver todos</a>
                        <?php endif; ?>
                    </div>

                    <div class="d-flex flex-column gap-2">
                        <?php if (empty($ultimosPedidos)): ?>
                            <p class="text-muted small mb-0 py-3 text-center">No hay pedidos registrados.</p>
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
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Productos agotados o con stock bajo -->
                <div class="bn-card p-3 p-md-4 d-flex flex-column">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h2 class="bn-card-titulo">Alertas de Stock</h2>
                        <?php if ($esAdmin): ?>
                            <a href="menu.php" class="enlace-acento">Ver menú</a>
                        <?php endif; ?>
                    </div>

                    <?php if (empty($alertasInventario)): ?>
                        <p class="text-muted small mb-0 py-2 text-center">Todo el menú cuenta con stock suficiente.</p>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-2">
                            <?php foreach ($alertasInventario as $item):
                                $stk     = (int) ($item['stock'] ?? 0);
                                $agotado = ($stk <= 0 || ($item['estado'] ?? '') === 'agotado');
                            ?>
                                <div class="d-flex align-items-center justify-content-between gap-2 py-1 border-bottom" style="border-color: var(--borde, #eee) !important;">
                                    <span class="small fw-medium text-truncate"><?= $e($item['producto'] ?? '') ?></span>
                                    <span class="badge <?= $agotado ? 'text-bg-danger' : 'text-bg-warning' ?>">
                                        <?= $agotado ? 'Agotado' : $stk . ' pzas' ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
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
    const actividad = <?= json_encode($actividadHora, JSON_UNESCAPED_UNICODE) ?>;

    new Chart(document.getElementById('hourlyOrdersChart'), {
        type: 'line',
        data: {
            labels: actividad.etiquetas,
            datasets: [{
                label: 'Unidades pedidas',
                data: actividad.valores,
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
                y: {
                    beginAtZero: true,
                    ticks: { precision: 0, font: { size: 11 } },
                    grid: { color: '#f0ebe1' }
                },
                x: {
                    grid: { display: false },
                    ticks: { font: { size: 11 } }
                }
            }
        }
    });
</script>
</body>
</html>