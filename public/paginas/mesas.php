<?php
/**
 * Beanora - Tablero de Mesas
 * Ubicación: public/paginas/mesas.php
 *
 * Las mesas salen de la BD con el procedimiento almacenado listar_mesas (modelos/Mesa.php).
 * Alta y edición (solo admin): formulario-mesas.php  →  acciones/mesa_guardar.php
 * Cambio de estado (admin/mesero): acciones/mesa_estado.php
 */

require_once __DIR__ . '/../../includes/auth.php';   // sesión iniciada (si no, manda al login)
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../modelos/Mesa.php';

$paginaActual = 'mesas'; // por si el sidebar marca el ítem activo con esta variable
requerirRol(['admin', 'mesero', 'cajero']);   // Cocina no entra al tablero de mesas
$esAdmin      = (($_SESSION['usuario']['rol'] ?? '') === 'admin');
$rolActual    = (string) ($_SESSION['usuario']['rol'] ?? '');
$puedeAtender = $esAdmin || $rolActual === 'mesero';   // atender/cambiar estado de mesa: Mesero y Admin; Cajero solo ve

/* 'minutos' = tiempo de ocupación. 'estado' (para la pantalla): libre | ocupada | cuenta | fuera */
$mesas   = [];
$errorBD = '';

try {
    foreach (Mesa::listar() as $m) {
        $estado = $m['estatus'] !== '1'
            ? 'fuera'                                           // estatus '0' = fuera de servicio
            : ($m['estado'] === 'esperando_cuenta' ? 'cuenta' : $m['estado']);
        if (!in_array($estado, ['libre', 'ocupada', 'cuenta', 'fuera'], true)) {
            $estado = 'libre';
        }
        $mesas[] = [
            'id'      => (int) $m['pk_mesa'],
            'codigo'  => (string) $m['cod_mesa'],
            'estado'  => $estado,
            'mesero'  => $m['mesero'] ?? 'Sin asignar',
            'minutos' => (int) $m['minutos'],
        ];
    }
} catch (Throwable $ex) {
    error_log('[Beanora] mesas.php: ' . $ex->getMessage());
    $errorBD = 'No se pudieron cargar las mesas. Revisa la conexión con la base de datos e intenta de nuevo.';
}

// Aviso de la última operación (alta/edición); se muestra una sola vez
$flash = $_SESSION['flash_mesas'] ?? null;
unset($_SESSION['flash_mesas']);

$umbralAlerta = 40; // minutos: una mesa ocupada con más tiempo se marca en alerta

// Flags seguros para incrustar JSON dentro de <script>
$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Beanora - Tablero de Mesas</title>

    <!-- Bootstrap 5 + Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- Fuentes -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,500&display=swap" rel="stylesheet">

    <!-- Estilos del proyecto (esta página está en public/paginas/) -->
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/modulos-admin.css">
</head>
<body>

<div class="d-flex flex-column flex-lg-row">

    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>

    <main class="contenido-panel flex-grow-1 p-3 p-md-4 p-lg-5">

        <!-- ================= Encabezado ================= -->
        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
            <div>
                <h1 class="bn-titulo">Tablero de Mesas</h1>
                <p class="bn-subtitulo">Control de distribución en salón y tiempos de ocupación.</p>
            </div>
            <?php if ($esAdmin): ?>
                <a href="formulario-mesas.php" class="bn-btn bn-btn-verde align-self-start text-decoration-none">
                    <i class="bi bi-plus-lg"></i> Agregar Mesa
                </a>
            <?php endif; ?>
        </div>

        <?php if ($errorBD): ?>
            <div class="alert alert-danger" role="alert"><?= htmlspecialchars($errorBD, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <!-- ================= Leyenda y filtros ================= -->
        <div class="bn-card bn-filtros mb-4">
            <div class="d-flex flex-column flex-xl-row align-items-xl-center justify-content-between gap-3">

                <!-- Leyenda (HU-05) -->
                <div class="d-flex flex-wrap align-items-center gap-3 small fw-medium">
                    <span class="bn-leyenda-titulo">Leyenda:</span>
                    <span class="d-inline-flex align-items-center gap-2"><span class="bn-dot bn-dot-libre"></span> Libre</span>
                    <span class="d-inline-flex align-items-center gap-2"><span class="bn-dot bn-dot-ocupada"></span> Ocupada</span>
                    <span class="d-inline-flex align-items-center gap-2"><span class="bn-dot bn-dot-cuenta"></span> Esperando Cuenta</span>
                    <span class="d-inline-flex align-items-center gap-2"><span class="bn-dot bn-dot-fuera"></span> Fuera de servicio</span>
                </div>

                <!-- Filtros por estado -->
                <div class="d-flex flex-wrap align-items-center gap-2" id="filtrosMesas">
                    <button type="button" class="bn-chip activo" data-filtro="todas">Todas <span class="n" data-cuenta="todas">0</span></button>
                    <button type="button" class="bn-chip" data-filtro="libre">Libres <span class="n" data-cuenta="libre">0</span></button>
                    <button type="button" class="bn-chip" data-filtro="ocupada">Ocupadas <span class="n" data-cuenta="ocupada">0</span></button>
                    <button type="button" class="bn-chip" data-filtro="cuenta">Esperando Cuenta <span class="n" data-cuenta="cuenta">0</span></button>
                    <button type="button" class="bn-chip" data-filtro="fuera">Fuera de servicio <span class="n" data-cuenta="fuera">0</span></button>
                </div>
            </div>
        </div>

        <!-- ================= Grid de mesas (HU-05, HU-07) ================= -->
        <div id="gridMesas" class="row g-3 g-xl-4"></div>

        <!-- Estado vacío -->
        <div id="mesasVacio" class="bn-card bn-vacio d-none">
            <i class="bi bi-grid-3x3-gap"></i>
            <h4>No hay mesas en este estado</h4>
            <p class="mb-0">Prueba con otro filtro<?= $esAdmin ? ' o agrega una mesa nueva' : '' ?>.</p>
        </div>

    </main>
</div>

<!-- Avisos -->
<div class="bn-toasts" id="toasts" aria-live="polite"></div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    /* ---------- Estado ---------- */
    const UMBRAL_ALERTA = <?= (int) $umbralAlerta ?>;
    const ES_ADMIN      = <?= $esAdmin ? 'true' : 'false' ?>;
    const PUEDE_ATENDER = <?= $puedeAtender ? 'true' : 'false' ?>;
    const CSRF_TOKEN    = <?= json_encode(csrf_token(), $json_flags) ?>;
    const FLASH         = <?= json_encode($flash, $json_flags) ?>;
    let mesas = <?= json_encode($mesas, $json_flags) ?>;
    let filtroActual = 'todas';

    const ESTADOS = {
        libre:   { etiqueta: 'Libre',             clase: 'libre'   },
        ocupada: { etiqueta: 'Ocupada',           clase: 'ocupada' },
        cuenta:  { etiqueta: 'Esperando Cta.',    clase: 'cuenta'  },
        fuera:   { etiqueta: 'Fuera de servicio', clase: 'fuera'   }
    };

    const SIGUIENTE_ESTADO = {
        libre:   'ocupada',
        ocupada: 'cuenta',
        cuenta:  'libre'
    };

    const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    // "Carlos Morales" -> "Carlos M.";  "Sin asignar" se deja igual
    const abreviar = n => n === 'Sin asignar' ? n : n.replace(/^(\S+) (\S)\S*$/, '$1 $2.');

    // "M-01" -> "1" (para el círculo de la tarjeta)
    const numeroCorto = cod => { const n = (cod.match(/\d+/) || [cod.charAt(0)])[0]; return n.replace(/^0+(?=\d)/, ''); };

    /* ---------- Render ---------- */
    function renderMesas() {
        const grid  = document.getElementById('gridMesas');
        const vacio = document.getElementById('mesasVacio');
        const lista = mesas
            .filter(m => filtroActual === 'todas' || m.estado === filtroActual)
            .sort((a, b) => a.codigo.localeCompare(b.codigo, undefined, { numeric: true }));

        grid.innerHTML = lista.map(m => {
            const e = ESTADOS[m.estado];
            const enAlerta = m.estado === 'ocupada' && m.minutos >= UMBRAL_ALERTA;
            const fuera = m.estado === 'fuera';
            return `
            <div class="col-12 col-sm-6 col-lg-4 col-xxl-3">
                <article class="bn-card bn-mesa bn-mesa-${e.clase} ${enAlerta ? 'en-alerta' : ''} h-100 p-3 p-xl-4 d-flex flex-column gap-3">
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <span class="bn-mesa-num">${esc(numeroCorto(m.codigo))}</span>
                            <h3 class="bn-mesa-titulo">Mesa ${esc(m.codigo)}</h3>
                        </div>
                        <span class="bn-estado bn-estado-mesa-${e.clase}">${e.etiqueta}</span>
                    </div>

                    <div class="small">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="bn-mesa-dato"><i class="bi bi-person-badge"></i> Mesero:</span>
                            <span class="fw-medium">${esc(abreviar(m.mesero))}</span>
                        </div>
                    </div>

                    <div class="mt-auto pt-3 d-flex align-items-center gap-2 bn-mesa-pie">
                        ${PUEDE_ATENDER ? `
                        <button type="button" class="bn-accion flex-grow-1 justify-content-center" data-cambiar="${m.id}" ${fuera ? 'disabled' : ''}>
                            <i class="bi bi-arrow-repeat"></i> Cambiar Estado
                        </button>` : ''}
                        ${ES_ADMIN ? `
                        <a href="formulario-mesas.php?id=${encodeURIComponent(m.id)}" class="bn-accion" title="Editar mesa" aria-label="Editar la mesa ${esc(m.codigo)}">
                            <i class="bi bi-pencil-square"></i>
                        </a>` : ''}
                        <a href="pedidos.php?mesa=${encodeURIComponent(m.codigo)}" class="bn-accion bn-accion-solido" title="Ver comanda" aria-label="Ver comanda de la mesa ${esc(m.codigo)}">
                            <i class="bi bi-eye"></i>
                        </a>
                    </div>
                </article>
            </div>`;
        }).join('');

        vacio.classList.toggle('d-none', lista.length > 0);
        actualizarContadores();
    }

    function actualizarContadores() {
        const cuentas = { todas: mesas.length, libre: 0, ocupada: 0, cuenta: 0, fuera: 0 };
        mesas.forEach(m => cuentas[m.estado]++);
        document.querySelectorAll('[data-cuenta]').forEach(el => el.textContent = cuentas[el.dataset.cuenta]);
    }

    /* ---------- Filtros ---------- */
    document.getElementById('filtrosMesas').addEventListener('click', e => {
        const btn = e.target.closest('[data-filtro]');
        if (!btn) return;
        filtroActual = btn.dataset.filtro;
        document.querySelectorAll('#filtrosMesas .bn-chip').forEach(b => b.classList.toggle('activo', b === btn));
        renderMesas();
    });

    /* ---------- Cambiar estado (libre -> ocupada -> cuenta -> libre) ---------- */
    document.getElementById('gridMesas').addEventListener('click', async e => {
        const btn = e.target.closest('[data-cambiar]');
        if (!btn) return;
        const mesa = mesas.find(m => m.id === Number(btn.dataset.cambiar));
        if (!mesa || mesa.estado === 'fuera') return;

        const nuevoEstado = SIGUIENTE_ESTADO[mesa.estado];
        if (!nuevoEstado) return;

        btn.disabled = true;
        try {
            const res = await fetch('../acciones/mesa_estado.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    csrf_token: CSRF_TOKEN,
                    id: mesa.id,
                    estado: nuevoEstado
                })
            });
            const data = await res.json().catch(() => ({ ok: false, mensaje: 'Respuesta no válida del servidor.' }));

            if (!res.ok || !data.ok) {
                avisar(data.mensaje || 'No se pudo actualizar el estado de la mesa.', 'aviso');
                btn.disabled = false;
                return;
            }

            mesa.estado = data.estado || nuevoEstado;
            mesa.minutos = typeof data.minutos === 'number'
                ? data.minutos
                : (mesa.estado === 'ocupada' ? 1 : (mesa.estado === 'libre' ? 0 : mesa.minutos));
            if (data.mesero) mesa.mesero = data.mesero;

            renderMesas();
            avisar(`Mesa ${mesa.codigo} actualizada a ${ESTADOS[mesa.estado].etiqueta.toUpperCase()}`);
        } catch (_) {
            avisar('No se pudo conectar con el servidor.', 'aviso');
            btn.disabled = false;
        }
    });

    /* ---------- Avisos ---------- */
    function avisar(texto, tipo) {
        const t = document.createElement('div');
        t.className = 'bn-toast' + (tipo === 'aviso' ? ' aviso' : '');
        const i = document.createElement('i');
        i.className = 'bi ' + (tipo === 'aviso' ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill');
        const s = document.createElement('span');
        s.textContent = texto;                       // textContent: el texto nunca se interpreta como HTML
        t.append(i, s);
        document.getElementById('toasts').appendChild(t);
        setTimeout(() => {
            t.classList.add('saliendo');
            setTimeout(() => t.remove(), 300);
        }, 3200);
    }

    renderMesas();
    if (FLASH && FLASH.msg) avisar(FLASH.msg, FLASH.tipo);
</script>
</body>
</html>