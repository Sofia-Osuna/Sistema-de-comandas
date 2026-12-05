<?php
require_once __DIR__ . '/../../includes/auth.php';   // sesión iniciada (si no, manda al login)
requerirRol(['admin']);                              // solo el administrador captura productos

require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../modelos/Producto.php';

$id        = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$esEdicion = $id > 0;

// Valores por defecto para "Nuevo producto"
$producto = [
    'producto' => '', 'fk_categoria' => 0, 'descripcion' => '',
    'precio' => '', 'imagen' => '', 'stock' => 0, 'estado' => 'disponible',
];
$categorias   = [];   // pk_categoria => nombre
$errorCarga   = '';

try {
    foreach (Producto::categorias() as $c) {
        $categorias[(int) $c['pk_categoria']] = $c['categoria'];
    }
    if ($esEdicion) {
        $encontrado = Producto::obtener($id);
        if ($encontrado === null) {
            $_SESSION['flash_menu'] = ['tipo' => 'aviso', 'msg' => 'El producto que intentas editar no existe.'];
            header('Location: menu.php');
            exit;
        }
        $producto = array_merge($producto, $encontrado);
        $producto['imagen'] = (string) $producto['imagen'];
    }
} catch (Throwable $ex) {
    error_log('[Beanora] formulario-producto: ' . $ex->getMessage());
    $errorCarga = 'No se pudo conectar con la base de datos. Intenta de nuevo en unos minutos.';
}

// Si el servidor rechazó el envío anterior, se reponen los datos escritos y se muestran los errores
$errores = [];
$errorGeneral = '';
if (isset($_SESSION['producto_form']) && (int) ($_SESSION['producto_form']['id'] ?? -1) === $id) {
    $rebote       = $_SESSION['producto_form'];
    $errores      = $rebote['errores'] ?? [];
    $errorGeneral = $rebote['general'] ?? '';
    $producto     = array_merge($producto, $rebote['old'] ?? []);
}
unset($_SESSION['producto_form']);

// Las fotos se guardan en public/assets/img/platillos/ (campo productos.imagen = solo el nombre del archivo)
$rutaImagenes = '../assets/img/platillos/';
$imagenActual = $producto['imagen'] !== '' ? $rutaImagenes . basename($producto['imagen']) : '';

$titulo = $esEdicion ? 'Editar Producto' : 'Nuevo Producto';
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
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
    <link rel="stylesheet" href="../assets/css/producto-perfil.css">
</head>
<body>
<div class="d-flex flex-column flex-lg-row">

    <?php include '../../includes/sidebar.php'; ?>

    <main class="contenido-panel flex-grow-1 p-4 d-flex">

        <!-- Contenedor centrado -->
        <div class="form-centrado">

            <!-- Encabezado -->
            <a href="menu.php" class="volver d-inline-flex align-items-center gap-2 mb-2">
                <i class="bi bi-arrow-left"></i> Volver al menú
            </a>
            <h1 class="titulo-pagina mb-1"><?= $titulo ?></h1>
            <p class="form-subtitulo mb-4">
                <?= $esEdicion ? 'Actualiza la información, el precio y la disponibilidad de este producto.' : 'Registra un platillo o bebida para el catálogo del menú.' ?>
            </p>

            <?php if ($errorCarga): ?>
                <div class="alert alert-danger" role="alert"><?= $e($errorCarga) ?></div>
            <?php endif; ?>

            <form id="formProducto" class="form-card needs-validation" action="../acciones/producto_guardar.php" method="POST" enctype="multipart/form-data" novalidate>
                <?= csrf_campo() ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="quitar_imagen" id="quitarImagen" value="0">

                <?php if ($errorGeneral): ?>
                    <div class="alert alert-danger rounded-0 mb-0" role="alert"><?= $e($errorGeneral) ?></div>
                <?php endif; ?>

                <div class="form-cuerpo">

                    <!-- ===== Columna izquierda ===== -->
                    <div class="form-col">

                        <section class="form-seccion">
                            <h2 class="form-seccion-titulo">Datos del producto</h2>

                            <div class="mb-3">
                                <label for="producto" class="form-etiqueta">Nombre</label>
                                <input type="text" class="form-control<?= isset($errores['producto']) ? ' is-invalid' : '' ?>" id="producto" name="producto"
                                       value="<?= $e($producto['producto']) ?>"
                                       placeholder="Ej. Cappuccino de vainilla" maxlength="50"
                                       autocomplete="off" required>
                                <div class="invalid-feedback"><?= $e($errores['producto'] ?? 'Escribe el nombre del producto.') ?></div>
                            </div>

                            <div class="mb-3">
                                <label for="fk_categoria" class="form-etiqueta">Categoría</label>
                                <select class="form-select<?= isset($errores['fk_categoria']) ? ' is-invalid' : '' ?>" id="fk_categoria" name="fk_categoria" required>
                                    <option value="">Selecciona una categoría...</option>
                                    <?php foreach ($categorias as $pk => $nombre): ?>
                                        <option value="<?= $pk ?>" <?= (int) $producto['fk_categoria'] === $pk ? 'selected' : '' ?>><?= $e($nombre) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback"><?= $e($errores['fk_categoria'] ?? 'Selecciona una categoría.') ?></div>
                                <div class="form-ayuda">¿No está la que necesitas? <a href="formulario-categoria.php">Crear categoría</a></div>
                            </div>

                            <div class="mb-3">
                                <label for="descripcion" class="form-etiqueta">Descripción <span class="text-lowercase fw-normal text-muted">(opcional)</span></label>
                                <textarea class="form-control<?= isset($errores['descripcion']) ? ' is-invalid' : '' ?>" id="descripcion" name="descripcion" rows="3"
                                          maxlength="255" placeholder="Describe brevemente el platillo o la bebida..."><?= $e($producto['descripcion']) ?></textarea>
                                <?php if (isset($errores['descripcion'])): ?>
                                    <div class="invalid-feedback d-block"><?= $e($errores['descripcion']) ?></div>
                                <?php endif; ?>
                                <div class="d-flex justify-content-end">
                                    <div class="form-ayuda text-nowrap"><span id="contadorDesc">0</span>/255</div>
                                </div>
                            </div>

                            <div>
                                <label for="precio" class="form-etiqueta">Precio de venta (MXN)</label>
                                <div class="campo-prefijo">
                                    <span>$</span>
                                    <input type="number" class="form-control<?= isset($errores['precio']) ? ' is-invalid' : '' ?>" id="precio" name="precio"
                                           value="<?= $producto['precio'] === '' ? '' : $e(number_format((float) $producto['precio'], 2, '.', '')) ?>"
                                           min="0.01" max="9999.99" step="0.01" inputmode="decimal"
                                           placeholder="0.00" required>
                                    <div class="invalid-feedback"><?= $e($errores['precio'] ?? 'Ingresa un precio entre $0.01 y $9,999.99.') ?></div>
                                </div>
                            </div>
                        </section>

                    </div>

                    <!-- ===== Columna derecha ===== -->
                    <div class="form-col">

                        <section class="form-seccion">
                            <h2 class="form-seccion-titulo">Imagen</h2>

                            <div class="img-preview<?= $imagenActual ? ' con-imagen' : '' ?>" id="imgPreview">
                                <?php if ($imagenActual): ?>
                                    <img src="<?= $e($imagenActual) ?>" alt="Imagen actual de <?= $e($producto['producto']) ?>">
                                <?php endif; ?>
                                <i class="bi bi-image"></i>
                                <small>Aún no hay imagen</small>
                            </div>

                            <input type="file" id="imagen" name="imagen" class="d-none" accept="image/jpeg,image/png,image/webp">
                            <div class="d-flex flex-wrap gap-2 align-items-center mt-3">
                                <label for="imagen" class="btn btn-suave d-inline-flex align-items-center gap-2 mb-0">
                                    <i class="bi bi-upload"></i> <span id="textoBtnImg"><?= $imagenActual ? 'Cambiar imagen' : 'Elegir imagen' ?></span>
                                </label>
                                <button type="button" class="btn btn-peligro-suave <?= $imagenActual ? '' : 'd-none' ?>" id="btnQuitarImg">
                                    <i class="bi bi-trash3"></i> Quitar
                                </button>
                            </div>
                            <div class="form-ayuda">JPG, PNG o WEBP. Máximo 2 MB.</div>
                            <div class="form-error<?= isset($errores['imagen']) ? ' visible' : '' ?>" id="errorImagen" role="alert"><?= $e($errores['imagen'] ?? '') ?></div>
                        </section>

                        <section class="form-seccion">
                            <h2 class="form-seccion-titulo">Inventario y disponibilidad</h2>

                            <div class="mb-3">
                                <label for="stock" class="form-etiqueta">Stock (existencias)</label>
                                <input type="number" class="form-control<?= isset($errores['stock']) ? ' is-invalid' : '' ?>" id="stock" name="stock"
                                       value="<?= $e($producto['stock']) ?>" min="0" max="9999" step="1"
                                       inputmode="numeric" required>
                                <div class="invalid-feedback"><?= $e($errores['stock'] ?? 'Ingresa un número entero de 0 a 9,999.') ?></div>
                                <div class="form-ayuda">Con stock en 0 el producto se marca como agotado.</div>
                            </div>

                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="estado" name="estado"
                                       value="disponible" <?= $producto['estado'] === 'disponible' ? 'checked' : '' ?>>
                                <label class="form-check-label" for="estado">
                                    Estado: <span id="estadoTexto" class="estado-texto"></span>
                                </label>
                            </div>
                        </section>

                    </div>
                </div>

                <!-- Acciones -->
                <div class="form-acciones">
                    <a href="menu.php" class="btn btn-light">Cancelar</a>
                    <button type="submit" class="btn btn-principal d-inline-flex align-items-center justify-content-center gap-2">
                        <i class="bi bi-check-lg"></i> <?= $esEdicion ? 'Guardar cambios' : 'Crear producto' ?>
                    </button>
                </div>
            </form>

        </div>
    </main>
</div>

<script src="../assets/lib/bootstrap/js/bootstrap.bundle.min.js"></script>
<script>
    (function () {
        'use strict';
        const $ = id => document.getElementById(id);
        const form     = $('formProducto');
        const nombre   = $('producto');
        const desc     = $('descripcion');
        const stock    = $('stock');
        const estado   = $('estado');
        const archivo  = $('imagen');
        const preview  = $('imgPreview');
        const errorImg = $('errorImagen');
        const btnQuitar = $('btnQuitarImg');
        const TIENE_IMG_INICIAL = <?= $imagenActual ? 'true' : 'false' ?>;
        const TIPOS = ['image/jpeg', 'image/png', 'image/webp'];
        const MAX_BYTES = 2 * 1024 * 1024;
        let urlTemporal = null;
        let errorImgJS = false; // true si el navegador rechazó la imagen (formato o peso)

        // ----- Contador de la descripción (VARCHAR(255)) -----
        function contarDesc() { $('contadorDesc').textContent = desc.value.length; }
        desc.addEventListener('input', contarDesc);
        contarDesc();

        // ----- Estado: texto + sincronía con el stock -----
        function pintarEstado() {
            const on = estado.checked;
            const t = $('estadoTexto');
            t.textContent = on ? 'Disponible' : 'Agotado';
            t.className = 'estado-texto ' + (on ? 'ok' : 'off');
        }
        estado.addEventListener('change', pintarEstado);
        stock.addEventListener('input', function () {
            if (stock.value === '') return;
            estado.checked = parseInt(stock.value, 10) > 0;
            pintarEstado();
        });
        pintarEstado();

        // ----- Imagen: validar tipo/tamaño y mostrar vista previa -----
        function mostrarError(msg) {
            errorImgJS = !!msg;
            errorImg.textContent = msg || '';
            errorImg.classList.toggle('visible', !!msg);
        }
        function ponerPreview(src) {
            let img = preview.querySelector('img');
            if (!img) { img = document.createElement('img'); preview.prepend(img); }
            img.src = src;
            img.alt = 'Vista previa de la imagen';
            preview.classList.add('con-imagen');
        }
        function quitarPreview() {
            const img = preview.querySelector('img');
            if (img) img.remove();
            preview.classList.remove('con-imagen');
            if (urlTemporal) { URL.revokeObjectURL(urlTemporal); urlTemporal = null; }
        }

        archivo.addEventListener('change', function () {
            mostrarError('');
            const f = archivo.files[0];
            if (!f) return;
            if (!TIPOS.includes(f.type)) {
                mostrarError('Formato no permitido. Usa JPG, PNG o WEBP.');
                archivo.value = ''; return;
            }
            if (f.size > MAX_BYTES) {
                mostrarError('La imagen pesa más de 2 MB. Elige una más ligera.');
                archivo.value = ''; return;
            }
            if (urlTemporal) URL.revokeObjectURL(urlTemporal);
            urlTemporal = URL.createObjectURL(f);
            ponerPreview(urlTemporal);
            $('quitarImagen').value = '0';
            $('textoBtnImg').textContent = 'Cambiar imagen';
            btnQuitar.classList.remove('d-none');
        });

        btnQuitar.addEventListener('click', function () {
            archivo.value = '';
            quitarPreview();
            mostrarError('');
            // En edición, avisa al servidor que debe borrar la imagen guardada
            $('quitarImagen').value = TIENE_IMG_INICIAL ? '1' : '0';
            $('textoBtnImg').textContent = 'Elegir imagen';
            btnQuitar.classList.add('d-none');
        });

        // ----- Quitar el rojo del servidor en cuanto la persona corrige el campo -----
        form.addEventListener('input', function (e) { e.target.classList.remove('is-invalid'); });
        form.addEventListener('change', function (e) { e.target.classList.remove('is-invalid'); });

        // ----- Envío: se valida en el navegador y, si todo está bien, se manda al servidor -----
        form.addEventListener('submit', function (e) {
            // Evita nombres hechos solo de espacios
            nombre.value = nombre.value.trim();
            nombre.setCustomValidity(nombre.value === '' ? 'Vacío' : '');
            desc.value = desc.value.trim();
            contarDesc();

            form.classList.add('was-validated');
            if (!form.checkValidity() || errorImgJS) {
                e.preventDefault();
                return;
            }
            // Evita doble clic (dos productos duplicados)
            form.querySelector('button[type="submit"]').disabled = true;
        });
        // Si la persona regresa con "atrás", el botón vuelve a estar activo
        window.addEventListener('pageshow', function () { form.querySelector('button[type="submit"]').disabled = false; });

    })();
</script>
</body>
</html>
