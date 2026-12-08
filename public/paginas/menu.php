<?php
// ==========================================
// PANTALLA: Gestión del Menú (lectura para todo el personal; alta/edición solo Admin)
// ==========================================
// Muestra los productos de la tabla `productos` (solo los activos, estatus = '1').
// Alta y edición: formulario-producto.php  →  acciones/producto_guardar.php

require_once __DIR__ . '/../../includes/auth.php';   // sesión iniciada (si no, manda al login)
requerirRol(['admin', 'mesero', 'cocina', 'cajero']);  // lectura para todo el personal; crear/editar solo Admin (ver abajo)
$esAdmin = (($_SESSION['usuario']['rol'] ?? '') === 'admin');

require_once __DIR__ . '/../../includes/csrf.php';   // inicia la sesión (para el aviso flash)
require_once __DIR__ . '/../../modelos/Producto.php';

$rutaImagenes = '../assets/img/platillos/';

$categorias = [];   // nombres, para los chips de filtro
$menu       = [];   // productos que se pintan en la cuadrícula
$errorBD    = '';

try {
    foreach (Producto::categorias() as $c) {
        $categorias[] = $c['categoria'];
    }
    foreach (Producto::listar() as $p) {
        $menu[] = [
            'id'          => (int) $p['pk_producto'],
            'nombre'      => $p['producto'],
            'categoria'   => $p['categoria'],
            'precio'      => (float) $p['precio'],
            'disponible'  => $p['estado'] === 'disponible',
            'descripcion' => (string) $p['descripcion'],
            'stock'       => (int) $p['stock'],
            // productos.imagen guarda solo el nombre del archivo; vacío = se muestra el ícono de la categoría
            'img'         => !empty($p['imagen']) ? $rutaImagenes . rawurlencode(basename($p['imagen'])) : '',
        ];
    }
} catch (Throwable $ex) {
    error_log('[Beanora] menu.php: ' . $ex->getMessage());
    $errorBD = 'No se pudo cargar el menú. Revisa la conexión con la base de datos e intenta de nuevo.';
}

// Aviso de la última operación (alta/edición); se muestra una sola vez
$flash = $_SESSION['flash_menu'] ?? null;
unset($_SESSION['flash_menu']);

// Flags seguros para incrustar JSON dentro de <script>
$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
?>
<!DOCTYPE html>
<html lang="es" class="h-100">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Beanora - Gestión del Menú</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,600;0,700;1,600&family=Outfit:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet" href="../assets/lib/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/modulos-admin.css">
</head>
<body class="d-flex flex-column flex-lg-row h-100" style="overflow-x: hidden;">

    <!-- 1. SIDEBAR / NAVBAR GLOBAL (marca "Gestión del Menú" como activo según el archivo actual) -->
    <?php include '../../includes/sidebar.php'; ?>

    <!-- 2. CONTENIDO PRINCIPAL -->
    <main class="w-100 flex-grow-1 p-3 p-lg-4 overflow-y-auto" style="background-color: var(--fondo); min-height: 100vh;">

        <!-- Cabecera -->
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-end gap-3 mb-4">
            <div>
                <h2 class="bn-titulo">Gestión del Menú</h2>
                <p class="bn-subtitulo">Catálogo de productos disponibles para comensales y meseros</p>
            </div>
            <?php if ($esAdmin): ?>
            <a href="formulario-producto.php" class="bn-btn bn-btn-verde align-self-start align-self-sm-auto text-decoration-none">
                <i class="bi bi-plus-lg"></i> Nuevo Platillo
            </a>
            <?php endif; ?>
        </div>

        <?php if ($errorBD): ?>
            <div class="alert alert-danger" role="alert"><?= htmlspecialchars($errorBD, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <!-- Búsqueda + filtros por categoría -->
        <div class="bn-card bn-filtros mb-4">
            <div class="d-flex flex-column flex-xl-row gap-3 justify-content-between align-items-xl-center">
                <div class="bn-buscador flex-grow-1" style="max-width: 420px;">
                    <i class="bi bi-search"></i>
                    <input type="search" id="buscador" class="bn-input" placeholder="Buscar por nombre o descripción..." autocomplete="off" maxlength="60" aria-label="Buscar platillo">
                </div>
                <div class="d-flex flex-wrap gap-2" id="chipsCategoria">
                    <button type="button" class="bn-chip activo" data-cat="todos">Todos<span class="n"></span></button>
                    <?php foreach ($categorias as $c): ?>
                        <button type="button" class="bn-chip" data-cat="<?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>"><?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?><span class="n"></span></button>
                    <?php endforeach; ?>
                </div>
            </div>
            <small class="text-muted d-block mt-3" id="resumenMenu"></small>
        </div>

        <!-- Cuadrícula de productos -->
        <div class="row g-4 row-cols-1 row-cols-sm-2 row-cols-xl-3 row-cols-xxl-4 mb-5" id="gridMenu"></div>

        <div id="vacioMenu" class="bn-card bn-vacio d-none mb-5">
            <i class="bi bi-cup-hot"></i>
            <h4>No encontramos platillos</h4>
            <p class="mb-0">Prueba con otra búsqueda o cambia la categoría.</p>
        </div>
    </main>

    <div class="bn-toasts" id="avisos" aria-live="polite"></div>

    <script src="../assets/lib/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script>
    (function () {
        'use strict';

        // ---------- Datos (vienen de la BD, ya sanitizados por el servidor) ----------
        const MENU = <?= json_encode($menu, $json_flags); ?>;
        const ES_ADMIN = <?= $esAdmin ? 'true' : 'false' ?>;   // solo Admin ve el lápiz de editar (el servidor también lo valida)
        const FLASH = <?= json_encode($flash, $json_flags); ?>;
        const ICONOS = { 'Café': 'bi-cup-hot', 'Repostería': 'bi-cake2', 'Desayunos': 'bi-egg-fried', 'Bebidas Frías': 'bi-cup-straw' };

        let categoriaActiva = 'todos';

        // ---------- Utilidades ----------
        const $ = id => document.getElementById(id);
        const MAPA_HTML = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
        const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => MAPA_HTML[c]);
        const dinero = n => n.toLocaleString('es-MX', { style: 'currency', currency: 'MXN' });
        const normaliza = s => String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();

        function aviso(mensaje, tipo) {
            const t = document.createElement('div');
            t.className = 'bn-toast' + (tipo === 'aviso' ? ' aviso' : '');
            const i = document.createElement('i');
            i.className = 'bi ' + (tipo === 'aviso' ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill');
            const s = document.createElement('span');
            s.textContent = mensaje;
            t.append(i, s);
            $('avisos').appendChild(t);
            setTimeout(() => { t.classList.add('saliendo'); setTimeout(() => t.remove(), 300); }, 3200);
        }

        function marcador(cat) {
            return '<div class="bn-img-vacia"><i class="bi ' + (ICONOS[cat] || 'bi-cup-hot') + '"></i></div>';
        }

        // ---------- Render ----------
        function render() {
            const q = normaliza($('buscador').value);

            // Contadores de los chips (por categoría, sin considerar la búsqueda)
            document.querySelectorAll('#chipsCategoria .bn-chip').forEach(ch => {
                const cat = ch.dataset.cat;
                const n = cat === 'todos' ? MENU.length : MENU.filter(p => p.categoria === cat).length;
                ch.querySelector('.n').textContent = n;
                ch.classList.toggle('activo', cat === categoriaActiva);
            });

            const lista = MENU.filter(p => {
                const okCat = categoriaActiva === 'todos' || p.categoria === categoriaActiva;
                const okBusqueda = !q || normaliza(p.nombre).includes(q) || normaliza(p.descripcion).includes(q);
                return okCat && okBusqueda;
            });

            const disp = MENU.filter(p => p.disponible).length;
            $('resumenMenu').textContent = MENU.length + ' platillos en el menú · ' + disp + ' disponibles · ' + (MENU.length - disp) + ' agotados';

            $('vacioMenu').classList.toggle('d-none', lista.length > 0);
            $('gridMenu').innerHTML = lista.map(p => {
                const agotado = !p.disponible;
                return '<div class="col"><article class="bn-card bn-producto' + (agotado ? ' is-agotado' : '') + '">' +
                    '<div class="bn-producto-img">' +
                        (p.img ? '<img src="' + esc(p.img) + '" alt="' + esc(p.nombre) + '" loading="lazy" data-cat="' + esc(p.categoria) + '">' : marcador(p.categoria)) +
                        '<span class="bn-cat-pill">' + esc(p.categoria) + '</span>' +
                        (agotado ? '<span class="bn-agotado-tag">Agotado</span>' : '') +
                    '</div>' +
                    '<div class="p-3 d-flex flex-column gap-2">' +
                        '<div class="d-flex justify-content-between align-items-start gap-2">' +
                            '<h3 class="bn-producto-nombre">' + esc(p.nombre) + '</h3>' +
                            '<span class="bn-precio">' + dinero(p.precio) + '</span>' +
                        '</div>' +
                        '<p class="bn-producto-desc">' + esc(p.descripcion) + '</p>' +
                    '</div>' +
                    '<div class="bn-producto-pie">' +
                        '<div class="d-flex flex-column lh-sm">' +
                            '<span class="bn-switch-texto ' + (p.disponible ? 'ok' : 'off') + '">' + (p.disponible ? 'Disponible' : 'Agotado') + '</span>' +
                            '<small class="text-muted">Stock: ' + esc(p.stock) + '</small>' +
                        '</div>' +
                        (ES_ADMIN ? '<a class="bn-btn-icono" href="formulario-producto.php?id=' + encodeURIComponent(p.id) + '" title="Editar producto" aria-label="Editar ' + esc(p.nombre) + '"><i class="bi bi-pencil-square"></i></a>' : '') +
                    '</div></article></div>';
            }).join('');

            // Si una imagen falla (archivo borrado o ruta rota), se muestra el marcador
            $('gridMenu').querySelectorAll('img[data-cat]').forEach(img => {
                img.addEventListener('error', function () {
                    this.replaceWith(Object.assign(document.createElement('div'), { className: 'bn-img-vacia', innerHTML: '<i class="bi ' + (ICONOS[this.dataset.cat] || 'bi-cup-hot') + '"></i>' }));
                }, { once: true });
            });
        }

        // ---------- Filtros y búsqueda ----------
        $('chipsCategoria').addEventListener('click', e => {
            const ch = e.target.closest('.bn-chip');
            if (!ch) return;
            categoriaActiva = ch.dataset.cat;
            render();
        });
        $('buscador').addEventListener('input', render);

        render();
        if (FLASH && FLASH.msg) aviso(FLASH.msg, FLASH.tipo);
    })();
    </script>
</body>
</html>
