<?php
/**
 * Beanora - Cuentas y Ventas (Admin y Cajero consultan; exportar solo Admin)
 * Ubicación: public/paginas/cuentas_ventas.php
 *
 * Todo sale de la BD con procedimientos almacenados (modelos/Venta.php):
 *   tarjetas -> resumen_ventas · gráfica -> ventas_semana · tabla -> listar_ventas
 *   ticket   -> acciones/ventas-ticket.php (JSON) · exportar -> acciones/ventas-exportar.php (CSV)
 * Es una pantalla de CONSULTA: no modifica nada, por eso los filtros usan GET (y se validan).
 */

require_once __DIR__ . '/../../includes/auth.php';   // sesión iniciada (si no, manda al login)
require_once __DIR__ . '/../../modelos/Venta.php';
require_once __DIR__ . '/../../modelos/Mesa.php';

requerirRol(['admin', 'cajero']);   // debe ir ANTES de imprimir cualquier HTML
$esAdmin = (($_SESSION['usuario']['rol'] ?? '') === 'admin');   // solo Admin exporta el reporte

/** Escapa texto para imprimirlo en HTML (evita XSS). */
function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

// Filtros: lo que llega por la URL se valida siempre (fecha real, ids numéricos)
$fecha    = Venta::fechaValida($_GET['fecha'] ?? null);
$idMesero = Venta::idFiltro($_GET['mesero'] ?? null);
$idMetodo = Venta::idFiltro($_GET['pago'] ?? null);
$esHoy    = ($fecha === date('Y-m-d'));

$kpis    = ['total_dia' => 0.0, 'cuentas_dia' => 0, 'total_semana' => 0.0,
            'cambio_semana' => null, 'ticket_promedio' => 0.0, 'sin_motivo' => 0];
$ventas  = [];
$semana  = array_fill(0, 7, 0.0);
$meseros = [];
$metodos = [];
$errorBD = '';

try {
    $kpis    = Venta::resumen($fecha);
    $semana  = Venta::semana($fecha);
    $ventas  = Venta::listar($fecha, $idMesero, $idMetodo);
    $meseros = Mesa::meseros();
    $metodos = Venta::metodosPago();
} catch (Throwable $ex) {
    error_log('[cuentas_ventas] ' . $ex->getMessage());   // el detalle técnico va al log, no a la pantalla
    $errorBD = 'No se pudo consultar la información de ventas. Intenta de nuevo.';
}

// Texto de la semana que muestra la gráfica (lunes a domingo de la fecha elegida)
$lunes = new DateTime($fecha);
$lunes->modify('-' . ((int) $lunes->format('N') - 1) . ' days');
$domingo = (clone $lunes)->modify('+6 days');
$textoSemana = 'Semana del ' . $lunes->format('d/m') . ' al ' . $domingo->format('d/m');

$cambio = $kpis['cambio_semana'];
$textoCambio  = $cambio === null ? 'Sin datos de la semana pasada' : sprintf('%+.0f%% vs semana pasada', $cambio);
$claseCambio  = ($cambio !== null && $cambio < 0) ? 'text-danger' : ($cambio === null ? 'text-muted' : 'text-success');
$sinMotivo    = $kpis['sin_motivo'];

/** Ícono según el nombre del método de pago. */
function icono_metodo(string $metodo): string
{
    $m = mb_strtolower($metodo, 'UTF-8');
    if (str_contains($m, 'tarjeta')) { return 'credit-card'; }
    if (str_contains($m, 'transfer')) { return 'bank'; }
    return 'cash';
}

$paramsExportar = http_build_query(['fecha' => $fecha, 'mesero' => $idMesero, 'pago' => $idMetodo]);
?>

<!DOCTYPE html>
<html lang="es" class="h-100">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Beanora - Cuentas y Ventas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,600;0,700;1,600&family=Outfit:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/lib/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        /* Al imprimir solo sale el ticket, no toda la pantalla */
        @media print {
            body * { visibility: hidden; }
            #modalTicket, #modalTicket * { visibility: visible; }
            #modalTicket { position: absolute; left: 0; top: 0; width: 100%; }
            #modalTicket .modal-footer, #modalTicket .btn-close { display: none; }
        }
    </style>
</head>
<body class="d-flex flex-column flex-lg-row h-100 bg-light" style="overflow-x: hidden;">

    <!-- 1. SIDEBAR / NAVBAR GLOBAL -->
    <?php include '../../includes/sidebar.php'; ?>

    <!-- 2. CONTENIDO PRINCIPAL RESPONSIVO -->
    <main class="w-100 flex-grow-1 p-3 p-lg-4 overflow-y-auto" style="background-color: var(--fondo); min-height: 100vh;">

        <!-- Cabecera de la vista -->
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
            <div>
                <h2 class="font-serif fw-bold text-verde mb-1" style="font-family: 'Cormorant Garamond', serif; font-size: 2.2rem; color: var(--verde);">Cuentas y Ventas</h2>
            </div>
            <?php if ($esAdmin): ?>
            <a class="btn btn-success d-flex align-items-center justify-content-center gap-2 px-3 py-2 align-self-start align-self-sm-auto"
               style="background-color: var(--verde); border: none;"
               href="../acciones/ventas-exportar.php?<?= e($paramsExportar) ?>">
                <i class="bi bi-file-earmark-excel"></i> Exportar Reporte
            </a>
            <?php endif; ?>
        </div>

        <?php if ($errorBD): ?>
            <div class="alert alert-warning rounded-4 border-0 shadow-sm" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= e($errorBD) ?>
            </div>
        <?php endif; ?>

        <!-- Tarjetas KPI Superiores -->
        <div class="row g-3 mb-4">
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 p-3 shadow-sm rounded-4 h-100" style="background-color: var(--crema);">
                    <span class="text-uppercase text-muted fw-bold" style="font-size: 0.7rem; letter-spacing: 0.08em;">
                        <?= $esHoy ? 'Total Vendido Hoy' : 'Total Vendido el ' . e(date('d/m/Y', strtotime($fecha))) ?>
                    </span>
                    <h3 class="fw-bold my-1" style="color: var(--verde);">$<?= number_format($kpis['total_dia'], 2) ?></h3>
                    <small class="text-muted"><?= (int) $kpis['cuentas_dia'] ?> cuenta<?= $kpis['cuentas_dia'] === 1 ? '' : 's' ?> liquidada<?= $kpis['cuentas_dia'] === 1 ? '' : 's' ?></small>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 p-3 shadow-sm rounded-4 h-100" style="background-color: var(--crema);">
                    <span class="text-uppercase text-muted fw-bold" style="font-size: 0.7rem; letter-spacing: 0.08em;">Total Semana</span>
                    <h3 class="fw-bold my-1" style="color: var(--verde);">$<?= number_format($kpis['total_semana'], 2) ?></h3>
                    <small class="<?= $claseCambio ?> fw-medium"><?= e($textoCambio) ?></small>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 p-3 shadow-sm rounded-4 h-100" style="background-color: var(--crema);">
                    <span class="text-uppercase text-muted fw-bold" style="font-size: 0.7rem; letter-spacing: 0.08em;">Cuentas Cerradas</span>
                    <h3 class="fw-bold my-1" style="color: var(--verde);"><?= (int) $kpis['cuentas_dia'] ?></h3>
                    <small class="<?= $sinMotivo > 0 ? 'text-danger fw-medium' : 'text-muted' ?>">
                        <?= $sinMotivo ?> cancelacion<?= $sinMotivo === 1 ? '' : 'es' ?> sin motivo
                    </small>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 p-3 shadow-sm rounded-4 h-100" style="background-color: var(--crema);">
                    <span class="text-uppercase text-muted fw-bold" style="font-size: 0.7rem; letter-spacing: 0.08em;">Ticket Promedio</span>
                    <h3 class="fw-bold my-1" style="color: var(--verde);">$<?= number_format($kpis['ticket_promedio'], 2) ?></h3>
                    <small class="text-muted">Objetivo: $<?= number_format(Venta::META_TICKET, 2) ?></small>
                </div>
            </div>
        </div>

        <!-- Sección de Gráfica Dinámica (Tendencia de Ventas) -->
        <div class="card border-0 p-3 p-md-4 shadow-sm rounded-4 mb-4" style="background-color: var(--crema);">
            <div class="d-flex flex-column flex-sm-row justify-content-between mb-3">
                <h5 class="fw-bold mb-0" style="color: var(--verde);">Tendencia de Ventas (Semanal)</h5>
                <small class="text-muted"><?= e($textoSemana) ?></small>
            </div>
            <div style="height: 220px; position: relative;">
                <canvas id="graficaVentasSemana"></canvas>
            </div>
        </div>

        <!-- Barra de Filtros (se aplican solos al cambiar) -->
        <div class="card border-0 p-3 shadow-sm rounded-4 mb-4" style="background-color: var(--crema);">
            <form method="GET" id="formFiltros" class="d-flex flex-column flex-md-row gap-2 align-items-md-center">
                <div class="flex-fill">
                    <label class="form-label small fw-bold text-muted mb-1" for="filtroFecha">Fecha:</label>
                    <div class="input-group bg-white rounded-3 border">
                        <input type="date" id="filtroFecha" name="fecha" class="form-control border-0 bg-transparent shadow-none"
                               value="<?= e($fecha) ?>" max="<?= e(date('Y-m-d')) ?>">
                        <span class="input-group-text bg-transparent border-0 text-muted"><i class="bi bi-calendar-event"></i></span>
                    </div>
                </div>
                <div class="flex-fill">
                    <label class="form-label small fw-bold text-muted mb-1" for="filtroMesero">Mesero:</label>
                    <select id="filtroMesero" name="mesero" class="form-select border rounded-3 bg-white shadow-none">
                        <option value="0">Todos los Meseros</option>
                        <?php foreach ($meseros as $m): ?>
                            <option value="<?= (int) $m['pk_usuario'] ?>" <?= (int) $m['pk_usuario'] === $idMesero ? 'selected' : '' ?>>
                                <?= e($m['nombres'] . ' ' . $m['apellido_paterno']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex-fill">
                    <label class="form-label small fw-bold text-muted mb-1" for="filtroPago">Pago:</label>
                    <select id="filtroPago" name="pago" class="form-select border rounded-3 bg-white shadow-none">
                        <option value="0">Todos los Métodos</option>
                        <?php foreach ($metodos as $mp): ?>
                            <option value="<?= (int) $mp['pk_metodo_pago'] ?>" <?= (int) $mp['pk_metodo_pago'] === $idMetodo ? 'selected' : '' ?>>
                                <?= e(mb_convert_case($mp['metodo'], MB_CASE_TITLE, 'UTF-8')) ?><?= $mp['estatus'] === '1' ? '' : ' (inactivo)' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>

        <!-- Tabla de Cuentas Cerradas -->
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-5" style="background-color: var(--crema);">
            <div class="table-responsive">
                <table class="table align-middle mb-0" style="background-color: transparent;">
                    <thead style="background-color: rgba(0,0,0,0.03); font-size: 0.75rem; letter-spacing: 0.05em;" class="text-uppercase text-muted">
                        <tr>
                            <th class="py-3 px-4"># Cuenta</th>
                            <th>Mesa</th>
                            <th>Mesero</th>
                            <th>Cajero</th>
                            <th>Método de Pago</th>
                            <th>Fecha/Hora</th>
                            <th>Total</th>
                            <th class="text-end px-4">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$ventas): ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-5">
                                    <i class="bi bi-receipt fs-3 d-block mb-2"></i>
                                    No hay ventas con estos filtros.
                                </td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($ventas as $v): ?>
                        <tr>
                            <td class="px-4 fw-bold text-verde"><?= e($v['cod_pedido']) ?></td>
                            <td><?= e($v['cod_mesa']) ?></td>
                            <td><?= e($v['mesero']) ?></td>
                            <td><?= e($v['cajero']) ?></td>
                            <td>
                                <span class="badge bg-white text-dark border px-2 py-1">
                                    <i class="bi bi-<?= icono_metodo($v['metodo']) ?> me-1 text-muted"></i>
                                    <?= e(mb_convert_case($v['metodo'], MB_CASE_TITLE, 'UTF-8')) ?>
                                </span>
                            </td>
                            <td class="text-muted small"><?= e(date('d/m/Y', strtotime($v['fecha'])) . ' ' . substr($v['hora'], 0, 5)) ?></td>
                            <td class="fw-bold" style="color: var(--verde);">$<?= number_format((float) $v['total'], 2) ?></td>
                            <td class="text-end px-4">
                                <button type="button" class="btn btn-sm btn-dark px-3 py-1 d-inline-flex align-items-center gap-1 btn-ver-ticket"
                                        style="background-color: var(--verde); border: none;"
                                        data-id="<?= (int) $v['pk_venta'] ?>">
                                    <i class="bi bi-receipt"></i> Ver Ticket
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- MODAL DETALLE DE TICKET (se llena con JavaScript al abrir) -->
    <div class="modal fade" id="modalTicket" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 rounded-4 shadow" style="background-color: var(--crema);">
                <div class="modal-header border-bottom border-secondary border-opacity-10">
                    <h5 class="modal-title font-serif fw-bold" style="color: var(--verde);">Ticket Detallado - <span id="ticketIdLabel"></span></h5>
                    <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-4">
                    <div id="ticketEstado" class="text-center text-muted py-4 d-none"></div>

                    <div id="ticketContenido" class="d-none">
                        <div class="text-center mb-3">
                            <h6 class="fw-bold mb-1">Cafetería Artesanal Beanora</h6>
                            <small class="text-muted"><span id="ticketFecha"></span> · <span id="ticketMetodo"></span></small>
                        </div>
                        <div class="d-flex justify-content-between small text-muted border-bottom pb-2 mb-3">
                            <span>Mesa: <strong id="ticketMesa"></strong></span>
                            <span>Mesero: <strong id="ticketMesero"></strong></span>
                            <span>Cajero: <strong id="ticketCajero"></strong></span>
                        </div>

                        <div class="table-responsive mb-3">
                            <table class="table table-sm align-middle mb-0" style="font-size: 0.9rem;">
                                <thead>
                                    <tr class="text-muted small">
                                        <th>Cant. / Platillo</th>
                                        <th class="text-end">Precio U.</th>
                                        <th class="text-end">Importe</th>
                                    </tr>
                                </thead>
                                <tbody id="ticketRenglones"></tbody>
                            </table>
                        </div>

                        <div class="border-top pt-3 text-end">
                            <div class="d-flex justify-content-between text-muted small mb-1">
                                <span>Subtotal:</span>
                                <span id="ticketSubtotal"></span>
                            </div>
                            <div class="d-flex justify-content-between text-muted small mb-2">
                                <span>IVA (16% incluido):</span>
                                <span id="ticketIva"></span>
                            </div>
                            <div class="d-flex justify-content-between fw-bold fs-5" style="color: var(--verde);">
                                <span>Total Pagado:</span>
                                <span id="ticketTotal"></span>
                            </div>
                            <div class="mt-2 text-start">
                                <span id="ticketVerificacion" class="badge p-2 w-100 text-center"></span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top border-secondary border-opacity-10">
                    <button type="button" class="btn btn-outline-secondary px-3" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="btn btn-dark px-4" style="background-color: var(--verde); border: none;" id="btnImprimir" disabled>
                        <i class="bi bi-printer me-1"></i> Imprimir
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS + Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <script>
        const dinero = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });

        // ---------- Filtros: se aplican al cambiar ----------
        document.querySelectorAll('#formFiltros input, #formFiltros select').forEach(function (campo) {
            campo.addEventListener('change', function () { document.getElementById('formFiltros').submit(); });
        });

        // ---------- Ticket ----------
        const modalTicket = new bootstrap.Modal(document.getElementById('modalTicket'));
        const $ = function (id) { return document.getElementById(id); };

        function mostrarEstado(texto) {
            $('ticketContenido').classList.add('d-none');
            $('ticketEstado').textContent = texto;      // textContent: nunca interpreta HTML
            $('ticketEstado').classList.remove('d-none');
            $('btnImprimir').disabled = true;
        }

        function pintarTicket(t) {
            $('ticketIdLabel').textContent = t.pedido;
            $('ticketFecha').textContent   = t.fecha + ' ' + t.hora;
            $('ticketMetodo').textContent  = t.metodo;
            $('ticketMesa').textContent    = t.mesa;
            $('ticketMesero').textContent  = t.mesero;
            $('ticketCajero').textContent  = t.cajero;

            const cuerpo = $('ticketRenglones');
            cuerpo.replaceChildren();
            t.renglones.forEach(function (r) {
                const fila = document.createElement('tr');
                [r.cantidad + 'x ' + r.producto, dinero.format(r.precio), dinero.format(r.importe)].forEach(function (texto, i) {
                    const celda = document.createElement('td');
                    celda.textContent = texto;
                    if (i > 0) { celda.className = 'text-end' + (i === 2 ? ' fw-bold' : ''); }
                    fila.appendChild(celda);
                });
                cuerpo.appendChild(fila);
            });

            $('ticketSubtotal').textContent = dinero.format(t.subtotal);
            $('ticketIva').textContent      = dinero.format(t.iva);
            $('ticketTotal').textContent    = dinero.format(t.total);

            // La verificación la calcula el servidor: suma de renglones contra el total cobrado
            const v = $('ticketVerificacion');
            if (t.verificado) {
                v.className = 'badge p-2 w-100 text-center bg-success bg-opacity-10 text-success border border-success border-opacity-25';
                v.textContent = 'Suma de comprobación correcta: los renglones coinciden con el total.';
            } else {
                v.className = 'badge p-2 w-100 text-center bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25';
                v.textContent = 'Atención: los renglones suman ' + dinero.format(t.suma_renglones) + ' y el total cobrado es ' + dinero.format(t.total) + '.';
            }

            $('ticketEstado').classList.add('d-none');
            $('ticketContenido').classList.remove('d-none');
            $('btnImprimir').disabled = false;
        }

        document.querySelectorAll('.btn-ver-ticket').forEach(function (boton) {
            boton.addEventListener('click', function () {
                $('ticketIdLabel').textContent = '';
                mostrarEstado('Cargando ticket...');
                modalTicket.show();

                fetch('../acciones/ventas-ticket.php?id=' + encodeURIComponent(boton.dataset.id), {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' }
                })
                .then(function (resp) { return resp.json().then(function (cuerpo) { return { resp: resp, cuerpo: cuerpo }; }); })
                .then(function (r) {
                    if (r.resp.ok && r.cuerpo.ok) { pintarTicket(r.cuerpo.ticket); }
                    else { mostrarEstado(r.cuerpo.mensaje || 'No se pudo cargar el ticket.'); }
                })
                .catch(function () { mostrarEstado('No se pudo cargar el ticket. Revisa tu conexión.'); });
            });
        });

        $('btnImprimir').addEventListener('click', function () { window.print(); });

        // ---------- Gráfica (los totales vienen de la BD) ----------
        const totalesSemana = <?= json_encode($semana, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const diasSemana    = <?= json_encode(Venta::DIAS, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        new Chart($('graficaVentasSemana').getContext('2d'), {
            type: 'bar',
            data: {
                labels: diasSemana,
                datasets: [{
                    label: 'Ventas en $',
                    data: totalesSemana,
                    backgroundColor: '#1E3A2B',
                    borderRadius: 4,
                    categoryPercentage: 0.6,
                    barPercentage: 0.8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: function (c) { return dinero.format(c.parsed.y); } } }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { color: 'rgba(0,0,0,0.05)' },
                        ticks: { font: { family: 'Outfit', size: 11 } }
                    },
                    x: {
                        grid: { display: false },
                        ticks: { font: { family: 'Outfit', size: 11 } }
                    }
                }
            }
        });
    </script>
</body>
</html>