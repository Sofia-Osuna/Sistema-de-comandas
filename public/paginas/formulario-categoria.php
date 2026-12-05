<?php
require_once __DIR__ . '/../../includes/csrf.php';   // inicia la sesión

// TODO auth: cuando exista includes/auth.php, cambiar este bloque por su función.
if (empty($_SESSION['usuario']['id'])) {
    header('Location: login.php');
    exit;
}

if (($_SESSION['usuario']['rol'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Acceso denegado.');
}

$paginaActual = 'categorias';

$id        = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$esEdicion = $id > 0;

// Valores por defecto para "Nueva categoría"
$categoria   = ['categoria' => ''];
$errorGlobal = '';
$errorCampo  = '';

// Si la acción regresó con error, se vuelve a mostrar lo que escribió la persona
$flash = $_SESSION['flash_categorias'] ?? null;
unset($_SESSION['flash_categorias']);

try {
    require_once __DIR__ . '/../../modelos/Conexion.php';
    require_once __DIR__ . '/../../modelos/Categoria.php';

    if ($esEdicion) {
        $encontrada = (new Categoria((new Conexion())->conectar()))->obtener($id);
        if ($encontrada === null) {
            $_SESSION['flash_categorias'] = ['ok' => false, 'mensaje' => 'La categoría que buscas no existe.'];
            header('Location: categoria.php');
            exit;
        }
        $categoria = ['categoria' => $encontrada['categoria']];
    }
} catch (Throwable $e) {
    error_log('[formulario-categoria] ' . $e->getMessage());
    $errorGlobal = 'No se pudo conectar con la base de datos.';
}

if (is_array($flash) && empty($flash['ok'])) {
    $errorCampo = (string) ($flash['mensaje'] ?? '');
    if (isset($flash['form']['categoria']) && is_string($flash['form']['categoria'])) {
        $categoria['categoria'] = $flash['form']['categoria'];
    }
}

$titulo = $esEdicion ? 'Editar Categoría' : 'Nueva Categoría';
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
</head>
<body>
<div class="d-flex flex-column flex-lg-row">

    <?php include '../../includes/sidebar.php'; ?>

    <main class="contenido-panel flex-grow-1 p-4 d-flex">

        <!-- Contenedor centrado (versión angosta: solo hay un campo) -->
        <div class="form-centrado form-centrado-sm">

            <!-- Encabezado -->
            <a href="categoria.php" class="volver d-inline-flex align-items-center gap-2 mb-2">
                <i class="bi bi-arrow-left"></i> Volver a categorías
            </a>
            <h1 class="titulo-pagina mb-1"><?= $titulo ?></h1>
            <p class="form-subtitulo mb-4">
                <?= $esEdicion ? 'Actualiza el nombre de esta categoría.' : 'Crea una categoría para agrupar los productos del menú.' ?>
            </p>

            <!-- Formulario -->
            <form id="formCategoria" class="form-card needs-validation" action="../acciones/categoria-guardar.php" method="POST" novalidate>
                <?= csrf_campo() ?>
                <input type="hidden" name="id" value="<?= $id ?>">

                <?php if ($errorGlobal): ?>
                    <div class="alert alert-danger" role="alert"><?= htmlspecialchars($errorGlobal, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>

                <section class="form-seccion">
                    <h2 class="form-seccion-titulo">Datos de la categoría</h2>

                    <div>
                        <label for="categoria" class="form-etiqueta">Nombre de la categoría</label>
                        <input type="text" class="form-control<?= $errorCampo ? ' is-invalid' : '' ?>" id="categoria" name="categoria"
                               value="<?= htmlspecialchars($categoria['categoria']) ?>"
                               placeholder="Ej. Bebidas calientes" maxlength="30"
                               autocomplete="off" required>
                        <div class="invalid-feedback"><?= htmlspecialchars($errorCampo ?: 'Escribe el nombre de la categoría.', ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="d-flex justify-content-between gap-3">
                            <div class="form-ayuda">Ej. entradas, bebidas, postres. No se puede repetir.</div>
                            <div class="form-ayuda text-nowrap"><span id="contador">0</span>/30</div>
                        </div>
                    </div>
                </section>

                <!-- Acciones -->
                <div class="form-acciones">
                    <a href="categoria.php" class="btn btn-light">Cancelar</a>
                    <button type="submit" class="btn btn-principal d-inline-flex align-items-center justify-content-center gap-2">
                        <i class="bi bi-check-lg"></i> <?= $esEdicion ? 'Guardar cambios' : 'Crear categoría' ?>
                    </button>
                </div>
            </form>

        </div>
    </main>
</div>

<script src="../assets/lib/bootstrap/js/bootstrap.bundle.min.js"></script>
<script>
    (function () {
        const form     = document.getElementById('formCategoria');
        const input    = document.getElementById('categoria');
        const contador = document.getElementById('contador');

        // Contador de caracteres (límite de la BD: VARCHAR(30))
        function actualizarContador() {
            contador.textContent = input.value.length;
        }
        input.addEventListener('input', actualizarContador);
        actualizarContador();

        form.addEventListener('submit', function (e) {
            // Evita que pase un nombre de solo espacios
            input.value = input.value.trim();
            input.setCustomValidity(input.value === '' ? 'Vacío' : '');

            if (!form.checkValidity()) {
                e.preventDefault();          // inválido: no se envía
                form.classList.add('was-validated');
            }
            // válido: el formulario se envía a ../acciones/categoria-guardar.php
        });
        input.addEventListener('input', function () { input.classList.remove('is-invalid'); });
    })();
</script>
</body>
</html>