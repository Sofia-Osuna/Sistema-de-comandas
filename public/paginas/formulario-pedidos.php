<?php
/**
 * Formulario de pedido (nuevo / editar)
 *   formulario-pedidos.php            -> nuevo pedido
 *   formulario-pedidos.php?id=5       -> editar el pedido con pk_pedido = 5
 *   formulario-pedidos.php?mesa=3     -> nuevo pedido con la mesa 3 ya elegida
 * Envía el pedido con fetch a public/acciones/pedido-guardar.php
 */
require_once __DIR__ . '/../../includes/auth.php';   // sesión iniciada (si no, manda al login)
requerirRol(['admin', 'mesero']);   // Cocina y Cajero no crean ni editan pedidos
require_once __DIR__ . '/../../includes/csrf.php';   // inicia la sesión

// El login guarda $_SESSION['usuario'] = ['id' => ..., 'rol' => ..., ...]
if (empty($_SESSION['usuario']['id'])) {
    header('Location: login.php');
    exit;
}
$idUsuario = (int) $_SESSION['usuario']['id'];
$rol       = (string) ($_SESSION['usuario']['rol'] ?? '');

$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;

$idEdicion   = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$esEdicion   = $idEdicion > 0;
$mesaInicial = isset($_GET['mesa']) ? (int) $_GET['mesa'] : 0;   // pk_mesa, por si vienes del tablero de mesas
$meseroInicial = $rol === 'mesero' ? $idUsuario : 0;

$mesas = $meseros = $productos = $categorias = [];
$pendientes = $bloqueadas = [];       // renglones del pedido que se edita
$codSiguiente = 'PED-???';
$errorGlobal  = '';

try {
    require_once __DIR__ . '/../../modelos/Conexion.php';
    require_once __DIR__ . '/../../modelos/Pedido.php';
    $modelo = new Pedido((new Conexion())->conectar());

    if ($esEdicion) {
        $pedido = $modelo->obtener($idEdicion);
        $mensaje = null;
        if ($pedido === null) {
            $mensaje = 'El pedido que buscas no existe.';
        } elseif ($pedido['estado'] !== 'abierto') {
            $mensaje = 'Solo se pueden editar pedidos abiertos.';
        } elseif ($rol === 'mesero' && (int) $pedido['fk_usuario'] !== $idUsuario) {
            $mensaje = 'Solo puedes editar tus propios pedidos.';
        }
        if ($mensaje !== null) {
            $_SESSION['flash_pedidos'] = ['ok' => false, 'mensaje' => $mensaje];
            header('Location: pedidos.php');
            exit;
        }
        $codSiguiente  = $pedido['cod_pedido'];
        $mesaInicial   = (int) $pedido['fk_mesa'];
        $meseroInicial = (int) $pedido['fk_usuario'];

        // pendientes = se pueden cambiar; bloqueadas = cocina ya las empezó (solo lectura)
        $juntos = [];
        foreach ($pedido['renglones'] as $r) {
            if ($r['estatus'] === 'cancelado') {
                continue;
            }
            if ($r['estatus'] === 'pendiente') {
                $k = (int) $r['fk_producto'];
                if (isset($juntos[$k])) {
                    $juntos[$k]['cantidad'] += (int) $r['cantidad'];
                } else {
                    $juntos[$k] = ['id' => $k, 'nombre' => $r['producto'], 'precio' => (float) $r['precio_unitario'],
                                   'cantidad' => (int) $r['cantidad'], 'notas' => (string) ($r['notas'] ?? '')];
                }
            } else {
                $bloqueadas[] = ['nombre' => $r['producto'], 'precio' => (float) $r['precio_unitario'],
                                 'cantidad' => (int) $r['cantidad'], 'estatus' => $r['estatus']];
            }
        }
        $pendientes = array_values($juntos);
    } else {
        $codSiguiente = $modelo->siguienteCodigo();
    }

    $mesas = array_map(fn($m) => ['id' => (int) $m['id'], 'cod' => $m['cod'], 'estado' => $m['estado'], 'estatus' => $m['estatus']],
                       $modelo->listarMesas());

    // Un mesero solo puede tomar pedidos a su nombre
    $meseros = array_map(fn($u) => ['id' => (int) $u['id'], 'nombre' => $u['nombre']], $modelo->listarMeseros());
    if ($rol === 'mesero') {
        $meseros = array_values(array_filter($meseros, fn($u) => $u['id'] === $idUsuario));
    }
    // El mesero del pedido que se edita siempre debe poder verse aunque ya no esté activo
    if ($meseroInicial > 0 && !in_array($meseroInicial, array_column($meseros, 'id'), true)) {
        $meseros[] = ['id' => $meseroInicial, 'nombre' => $modelo->nombreUsuario($meseroInicial) ?? ('Usuario ' . $meseroInicial)];
    }

    $productos  = $modelo->listarProductos();
    $categorias = array_values(array_unique(array_column($productos, 'categoria')));
} catch (Throwable $e) {
    error_log('[formulario-pedidos] ' . $e->getMessage());
    $errorGlobal = 'No se pudo conectar con la base de datos.';
}

$totalBloqueadas = array_sum(array_map(fn($b) => $b['precio'] * $b['cantidad'], $bloqueadas));
$titulo = $esEdicion ? 'Editar Pedido' : 'Nuevo Pedido';

$etiquetaEstado = ['libre' => 'Libre', 'ocupada' => 'Ocupada', 'esperando_cuenta' => 'Esperando cuenta'];

$mesasDisponibles = array_values(array_filter($mesas, function ($m) use ($esEdicion, $mesaInicial) {
    $activa = (string) ($m['estatus'] ?? '') === '1';
    $libre  = (string) ($m['estado'] ?? '') === 'libre';
    $esMesaActualEdicion = $esEdicion && (int) ($m['id'] ?? 0) === $mesaInicial;
    return $activa && ($libre || $esMesaActualEdicion);
}));
$hayMesasDisponibles = count($mesasDisponibles) > 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $titulo ?> | Beanora</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,500&family=Outfit:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet" href="../assets/lib/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/usuario-form.css">
    <link rel="stylesheet" href="../assets/css/pedido-form.css">
</head>
<body>
<div class="d-flex flex-column flex-lg-row">

    <?php include '../../includes/sidebar.php'; ?>

    <main class="contenido-panel flex-grow-1 p-3 p-md-4 p-lg-5">
        <div class="pedido-contenedor">

            <!-- Encabezado -->
            <a href="pedidos.php" class="volver d-inline-flex align-items-center gap-2 mb-2">
                <i class="bi bi-arrow-left"></i> Volver a pedidos
            </a>
            <h1 class="titulo-pagina mb-1"><?= $titulo ?></h1>
            <p class="form-subtitulo mb-4">
                <?= $esEdicion
                    ? 'Cambia la mesa, el mesero o los productos que cocina todavía no empieza.'
                    : 'Elige la mesa, agrega los productos y envía la comanda a cocina.' ?>
            </p>

            <?php if ($errorGlobal): ?>
                <div class="alert alert-danger" role="alert"><?= htmlspecialchars($errorGlobal, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <form id="formPedido" novalidate>
                <div class="pedido-layout">

                    <!-- ================= IZQUIERDA: mesa + productos ================= -->
                    <div class="d-flex flex-column gap-4 min-w-0">

                        <!-- Mesa y mesero -->
                        <section class="form-card">
                            <div class="form-seccion">
                                <h2 class="form-seccion-titulo">Mesa y mesero</h2>
                                <div class="row g-3">
                                    <div class="col-12 col-sm-6">
    <label for="mesa" class="form-etiqueta">Mesa</label>
    <?php if ($hayMesasDisponibles): ?>
        <select id="mesa" class="form-select form-control" required>
            <option value="">Selecciona una mesa</option>
            <?php foreach ($mesasDisponibles as $m):
                $idMesa = (int) $m['id'];
                $esActual = $esEdicion && $idMesa === $mesaInicial;
                $textoEstado = ($idMesa === $mesaInicial && $m['estado'] !== 'libre')
                    ? 'Actual (' . ($etiquetaEstado[$m['estado']] ?? $m['estado']) . ')'
                    : 'Disponible';
            ?>
                <option value="<?= $idMesa ?>" <?= ($mesaInicial === $idMesa || $esActual) ? 'selected' : '' ?>>
                    <?= htmlspecialchars((string) $m['cod'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($textoEstado, ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>
        <div class="invalid-feedback">Selecciona la mesa.</div>
    <?php else: ?>
        <select id="mesa" class="form-select form-control" disabled required>
            <option value="">Sin mesas disponibles en el momento</option>
        </select>
        <div class="form-text text-warning">Sin mesas disponibles en el momento.</div>
    <?php endif; ?>
</div>
                                    <div class="col-12 col-sm-6">
                                        <label for="mesero" class="form-etiqueta">Mesero</label>
                                        <select id="mesero" class="form-select form-control" required>
                                            <option value="">Selecciona un mesero</option>
                                            <?php foreach ($meseros as $u): ?>
                                                <option value="<?= (int) $u['id'] ?>" <?= $meseroInicial === $u['id'] ? 'selected' : '' ?>><?= htmlspecialchars($u['nombre']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="invalid-feedback">Selecciona quién toma el pedido.</div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <!-- Productos -->
                        <section class="form-card">
                            <div class="form-seccion">
                                <h2 class="form-seccion-titulo">Productos</h2>

                                <div class="buscador mb-3">
                                    <i class="bi bi-search"></i>
                                    <input type="search" id="buscador" class="form-control buscador-input"
                                           placeholder="Buscar producto..." autocomplete="off" maxlength="50"
                                           aria-label="Buscar producto">
                                </div>

                                <div class="d-flex flex-wrap gap-2 mb-3" id="chipsCategoria">
                                    <button type="button" class="ped-chip activo" data-cat="todos">Todos</button>
                                    <?php foreach ($categorias as $c): ?>
                                        <button type="button" class="ped-chip"
                                                data-cat="<?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars($c) ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>

                                <div class="row g-3 row-cols-1 row-cols-sm-2 row-cols-xl-3" id="gridProductos"></div>

                                <div id="sinProductos" class="text-center text-secondary py-4 d-none">
                                    <i class="bi bi-search fs-2 d-block mb-1"></i>
                                    No hay productos que coincidan.
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- ================= DERECHA: resumen del pedido ================= -->
                    <aside class="form-card ticket" id="ticket">
                        <div class="form-seccion">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h2 class="form-seccion-titulo mb-0">Pedido</h2>
                                <span class="ticket-cod"><?= htmlspecialchars($codSiguiente) ?></span>
                            </div>

                            <div id="ticketVacio" class="text-center text-secondary py-4">
                                <i class="bi bi-receipt fs-2 d-block mb-1"></i>
                                Aún no agregas productos.
                            </div>
                            <div id="ticketBloqueadas"></div>
                            <div id="ticketLineas"></div>
                            <div class="small text-danger mt-2 d-none" id="errLineas">Agrega al menos un producto.</div>
                        </div>

                        <div class="form-seccion">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="text-secondary">Total</span>
                                <span class="ticket-total" id="total">$0.00</span>
                            </div>
                            <div class="form-ayuda">El total final lo calcula el sistema al guardar.</div>
                        </div>

                        <div class="form-acciones">
                            <a href="pedidos.php" class="btn btn-light">Cancelar</a>
                            <button type="submit" class="btn btn-principal d-inline-flex align-items-center justify-content-center gap-2">
                                <i class="bi bi-send-fill"></i> <?= $esEdicion ? 'Guardar cambios' : 'Enviar a cocina' ?>
                            </button>
                        </div>
                    </aside>

                </div>
            </form>

        </div>
    </main>
</div>

<!-- Barra inferior (solo celular): total y salto al resumen -->
<div class="barra-movil d-lg-none" id="barraMovil">
    <div>
        <div class="small text-secondary" id="barraCantidad">0 productos</div>
        <div class="fw-semibold" id="barraTotal">$0.00</div>
    </div>
    <a href="#ticket" class="btn btn-principal">Ver pedido <i class="bi bi-chevron-down"></i></a>
</div>

<div class="ped-toasts" id="avisos" aria-live="polite"></div>

<script src="../assets/lib/bootstrap/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
    'use strict';

    const PRODUCTOS = <?= json_encode($productos, $json_flags) ?>;
    const ICONOS = { 'Café': 'bi-cup-hot', 'Repostería': 'bi-cake2', 'Desayunos': 'bi-egg-fried', 'Bebidas Frías': 'bi-cup-straw' };

    const $ = id => document.getElementById(id);
    const MAPA = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => MAPA[c]);
    const dinero = n => n.toLocaleString('es-MX', { style: 'currency', currency: 'MXN' });
    const normaliza = s => String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();

    const CSRF_TOKEN = <?= json_encode(csrf_token(), $json_flags) ?>;
    const ID_EDICION = <?= (int) $idEdicion ?>;                       // 0 = pedido nuevo
    const PENDIENTES = <?= json_encode($pendientes, $json_flags) ?>;  // renglones editables (pendiente)
    const BLOQUEADAS = <?= json_encode($bloqueadas, $json_flags) ?>;  // cocina ya los empezó: solo lectura
    const TOTAL_BLOQUEADAS = <?= json_encode((float) $totalBloqueadas) ?>;
    const PIEZAS_BLOQUEADAS = BLOQUEADAS.reduce((s, b) => s + b.cantidad, 0);

    const carrito = new Map(); // id producto -> { id, nombre, precio, cantidad, notas }
    PENDIENTES.forEach(l => carrito.set(l.id, { id: l.id, nombre: l.nombre, precio: l.precio, cantidad: l.cantidad, notas: l.notas }));
    let categoriaActiva = 'todos';

    /* ---------- Catálogo ---------- */
    function renderProductos() {
        const q = normaliza($('buscador').value);
        const lista = PRODUCTOS.filter(p =>
            (categoriaActiva === 'todos' || p.categoria === categoriaActiva) &&
            (!q || normaliza(p.nombre).includes(q)));

        $('sinProductos').classList.toggle('d-none', lista.length > 0);
        $('gridProductos').innerHTML = lista.map(p => {
            const agotado = p.estado === 'agotado';
            const en = carrito.get(p.id);
            return '<div class="col"><button type="button" class="prod' + (agotado ? ' agotado' : '') + (en ? ' en-pedido' : '') + '"' +
                   ' data-agregar="' + p.id + '"' + (agotado ? ' disabled' : '') + '>' +
                   '<span class="prod-icono"><i class="bi ' + (ICONOS[p.categoria] || 'bi-cup-hot') + '"></i></span>' +
                   '<span class="prod-info">' +
                       '<span class="prod-nombre">' + esc(p.nombre) + '</span>' +
                       '<span class="prod-precio">' + (agotado ? 'Agotado' : dinero(p.precio)) + '</span>' +
                   '</span>' +
                   (en ? '<span class="prod-cant">' + en.cantidad + '</span>' : '') +
                   '</button></div>';
        }).join('');
    }

    $('chipsCategoria').addEventListener('click', e => {
        const ch = e.target.closest('.ped-chip');
        if (!ch) return;
        categoriaActiva = ch.dataset.cat;
        document.querySelectorAll('#chipsCategoria .ped-chip')
            .forEach(b => b.classList.toggle('activo', b === ch));
        renderProductos();
    });
    $('buscador').addEventListener('input', renderProductos);

    $('gridProductos').addEventListener('click', e => {
        const btn = e.target.closest('[data-agregar]');
        if (!btn) return;
        const p = PRODUCTOS.find(x => x.id === Number(btn.dataset.agregar));
        if (!p || p.estado === 'agotado') return;
        const en = carrito.get(p.id);
        if (en) en.cantidad++;
        else carrito.set(p.id, { id: p.id, nombre: p.nombre, precio: p.precio, cantidad: 1, notas: '' });
        $('errLineas').classList.add('d-none');
        renderTicket();
        renderProductos();
    });

    /* ---------- Resumen del pedido ---------- */
    function renderTicket() {
        const lineas = Array.from(carrito.values());
        $('ticketVacio').classList.toggle('d-none', lineas.length > 0 || BLOQUEADAS.length > 0);

        $('ticketBloqueadas').innerHTML = BLOQUEADAS.length
            ? '<div class="small text-secondary mb-2"><i class="bi bi-lock-fill me-1"></i>Cocina ya empezó estos productos y no se pueden cambiar:</div>' +
              BLOQUEADAS.map(b =>
                '<div class="linea">' +
                    '<div class="d-flex justify-content-between gap-2">' +
                        '<span class="linea-nombre">' + b.cantidad + '× ' + esc(b.nombre) +
                            ' <span class="text-secondary small">(' + esc(b.estatus) + ')</span></span>' +
                        '<span class="linea-sub">' + dinero(b.precio * b.cantidad) + '</span>' +
                    '</div>' +
                '</div>').join('')
            : '';

        $('ticketLineas').innerHTML = lineas.map(l =>
            '<div class="linea" data-id="' + l.id + '">' +
                '<div class="d-flex justify-content-between gap-2">' +
                    '<span class="linea-nombre">' + esc(l.nombre) + '</span>' +
                    '<span class="linea-sub">' + dinero(l.precio * l.cantidad) + '</span>' +
                '</div>' +
                '<div class="d-flex align-items-center gap-2 mt-2">' +
                    '<div class="stepper">' +
                        '<button type="button" data-menos="' + l.id + '" aria-label="Quitar uno">−</button>' +
                        '<span>' + l.cantidad + '</span>' +
                        '<button type="button" data-mas="' + l.id + '" aria-label="Agregar uno">+</button>' +
                    '</div>' +
                    '<span class="text-secondary small">× ' + dinero(l.precio) + '</span>' +
                    '<button type="button" class="linea-quitar ms-auto" data-quitar="' + l.id + '" aria-label="Quitar ' + esc(l.nombre) + '"><i class="bi bi-trash3"></i></button>' +
                '</div>' +
                '<input type="text" class="form-control linea-notas" data-notas="' + l.id + '" maxlength="150"' +
                       ' placeholder="Notas (ej. sin cebolla)" value="' + esc(l.notas) + '" autocomplete="off">' +
            '</div>').join('');

        const total = lineas.reduce((s, l) => s + l.precio * l.cantidad, 0) + TOTAL_BLOQUEADAS;
        const piezas = lineas.reduce((s, l) => s + l.cantidad, 0) + PIEZAS_BLOQUEADAS;
        $('total').textContent = dinero(total);
        $('barraTotal').textContent = dinero(total);
        $('barraCantidad').textContent = piezas + (piezas === 1 ? ' producto' : ' productos');
    }

    $('ticketLineas').addEventListener('click', e => {
        const mas = e.target.closest('[data-mas]');
        const menos = e.target.closest('[data-menos]');
        const quitar = e.target.closest('[data-quitar]');
        if (mas)    carrito.get(Number(mas.dataset.mas)).cantidad++;
        if (menos) {
            const l = carrito.get(Number(menos.dataset.menos));
            l.cantidad--;                              // cantidad debe ser mayor a 0
            if (l.cantidad < 1) carrito.delete(l.id);
        }
        if (quitar) carrito.delete(Number(quitar.dataset.quitar));
        if (mas || menos || quitar) { renderTicket(); renderProductos(); }
    });

    // Las notas se guardan al escribir, sin volver a dibujar (para no perder el foco)
    $('ticketLineas').addEventListener('input', e => {
        const n = e.target.closest('[data-notas]');
        if (n) carrito.get(Number(n.dataset.notas)).notas = n.value;
    });

    /* ---------- Enviar (solo diseño) ---------- */
    ['mesa', 'mesero'].forEach(id => $(id).addEventListener('change', e => e.target.classList.remove('is-invalid')));

    $('formPedido').addEventListener('submit', function (e) {
        e.preventDefault();

        const okMesa   = $('mesa').value !== '';
        const okMesero = $('mesero').value !== '';
        const okLineas = carrito.size > 0 || BLOQUEADAS.length > 0;

        $('mesa').classList.toggle('is-invalid', !okMesa);
        $('mesero').classList.toggle('is-invalid', !okMesero);
        $('errLineas').classList.toggle('d-none', okLineas);

        if (!okMesa || !okMesero || !okLineas) {
            (!okMesa ? $('mesa') : !okMesero ? $('mesero') : $('ticket')).scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }

        const payload = {
            csrf_token: CSRF_TOKEN,
            id: ID_EDICION,
            fk_mesa: Number($('mesa').value),
            fk_usuario: Number($('mesero').value),
            detalles: Array.from(carrito.values()).map(l => ({ fk_producto: l.id, cantidad: l.cantidad, notas: l.notas.trim() }))
        };

        // El servidor vuelve a validar todo y toma los precios de la base de datos
        const boton = this.querySelector('button[type="submit"]');
        boton.disabled = true;

        fetch('../acciones/pedido-guardar.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        })
        .then(r => r.json().catch(() => ({ ok: false, mensaje: 'Respuesta no válida del servidor.' })))
        .then(res => {
            if (res.ok) {
                window.location.href = 'pedidos.php';     // el aviso de éxito llega por la sesión (flash)
                return;
            }
            aviso(res.mensaje || 'No se pudo guardar el pedido.', true);
            boton.disabled = false;
        })
        .catch(() => {
            aviso('No se pudo conectar con el servidor.', true);
            boton.disabled = false;
        });
    });

    function aviso(texto, esError) {
        const t = document.createElement('div');
        t.className = 'ped-toast';
        if (esError) t.style.background = '#a4161a';
        t.innerHTML = '<i class="bi ' + (esError ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill') + '"></i><span>' + esc(texto) + '</span>';
        $('avisos').appendChild(t);
        setTimeout(() => { t.classList.add('saliendo'); setTimeout(() => t.remove(), 300); }, 3200);
    }

    renderProductos();
    renderTicket();
})();
</script>
</body>
</html>
