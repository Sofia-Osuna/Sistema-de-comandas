<?php
/**
 * Beanora - Formulario de Mesa (nueva / editar)
 * Ubicación: public/paginas/formulario-mesas.php
 *
 *   formulario-mesas.php          -> nueva mesa
 *   formulario-mesas.php?id=4     -> editar la mesa con pk_mesa = 4
 *
 * Esta página es SOLO VISTA: lee con el modelo (procedimientos almacenados) y pinta el formulario.
 * El formulario se envía a public/acciones/mesa_guardar.php, que valida, guarda y regresa a mesas.php.
 *
 * Campos según el diccionario de datos (tabla `mesas`):
 *   cod_mesa              VARCHAR(10)  NOT NULL, UNIQUE  (ej. M-01)
 *   fk_usuario_encargado  INT NULL     -> usuarios.pk_usuario (rol mesero). NULL = sin asignar
 *   estatus               CHAR(1)      '1' = disponible, '0' = fuera de servicio (solo se cambia al editar)
 *   estado                (libre | ocupada | esperando_cuenta) NO se captura aquí:
 *                         nace como 'libre' y lo cambia la operación del salón.
 */

require_once __DIR__ . '/../../includes/auth.php';   // sesión iniciada (si no, manda al login)
requerirRol(['admin']);                              // solo el administrador da de alta / edita mesas
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../modelos/Mesa.php';

$paginaActual = 'mesas'; // por si el sidebar marca el ítem activo con esta variable

$estadosMesa = [
    'libre'            => ['Libre',          'libre'],
    'ocupada'          => ['Ocupada',        'ocupada'],
    'esperando_cuenta' => ['Esperando Cta.', 'cuenta'],
];

/* ---------- Modo: nueva o editar ---------- */
$id          = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$modoEdicion = $id > 0;
$mesaActual  = null;
$meseros     = [];     // pk_usuario => nombre
$errorCarga  = '';

try {
    foreach (Mesa::meseros() as $m) {
        $meseros[(int) $m['pk_usuario']] = trim($m['nombres'] . ' ' . $m['apellido_paterno']);
    }
    if ($modoEdicion) {
        $mesaActual = Mesa::obtener($id);
        if ($mesaActual === null) {
            $_SESSION['flash_mesas'] = ['tipo' => 'aviso', 'msg' => 'La mesa que intentas editar no existe.'];
            header('Location: mesas.php');
            exit;
        }
    }
} catch (Throwable $ex) {
    error_log('[Beanora] formulario-mesas: ' . $ex->getMessage());
    $errorCarga = 'No se pudo conectar con la base de datos. Intenta de nuevo en unos minutos.';
}

$datos = [
    'cod_mesa'             => $mesaActual['cod_mesa'] ?? '',
    'fk_usuario_encargado' => $mesaActual['fk_usuario_encargado'] ?? '',
    'estatus'              => $mesaActual['estatus'] ?? '1',
];

/* ---------- Si el servidor rechazó el envío anterior, se reponen los datos y se muestran los errores ---------- */
$errores      = [];
$errorGeneral = '';
if (isset($_SESSION['mesa_form']) && (int) ($_SESSION['mesa_form']['id'] ?? -1) === $id) {
    $rebote       = $_SESSION['mesa_form'];
    $errores      = $rebote['errores'] ?? [];
    $errorGeneral = $rebote['general'] ?? '';
    $datos        = array_merge($datos, $rebote['old'] ?? []);
}
unset($_SESSION['mesa_form']);

$titulo       = $modoEdicion ? 'Editar Mesa' : 'Nueva Mesa';
$estadoActual = $mesaActual['estado'] ?? 'libre';
if (!isset($estadosMesa[$estadoActual])) {
    $estadoActual = 'libre';
}
$codTitulo = (string) ($mesaActual['cod_mesa'] ?? '');
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Beanora - <?= htmlspecialchars($titulo) ?></title>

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
                <a href="mesas.php" class="enlace-acento d-inline-flex align-items-center gap-1 mb-2">
                    <i class="bi bi-arrow-left"></i> Volver al Tablero de Mesas
                </a>
                <h1 class="bn-titulo">
                    <?= htmlspecialchars($titulo) ?><?= ($modoEdicion && $codTitulo !== '') ? ' <span class="bn-form-cod">' . $e($codTitulo) . '</span>' : '' ?>
                </h1>
                <p class="bn-subtitulo">
                    <?= $modoEdicion
                        ? 'Modifica el código, el mesero asignado o el estatus de la mesa.'
                        : 'Registra una mesa nueva en el salón. Quedará como Libre al crearse.' ?>
                </p>
            </div>
        </div>

        <?php if ($errorCarga): ?>
            <div class="alert alert-danger" role="alert"><?= $e($errorCarga) ?></div>
        <?php endif; ?>

        <!-- ================= Formulario ================= -->
        <form id="formMesa" method="post" action="../acciones/mesa_guardar.php" novalidate class="bn-card bn-form-card">
            <?= csrf_campo() ?>
            <input type="hidden" name="id" value="<?= (int) $id ?>">

            <?php if ($errorGeneral): ?>
                <div class="alert alert-danger rounded-0 mb-0" role="alert"><?= $e($errorGeneral) ?></div>
            <?php endif; ?>

            <div class="p-3 p-md-4">
                <div class="row g-3 g-md-4">

                    <!-- Código de mesa -->
                    <div class="col-12 col-md-6">
                        <label for="codMesa" class="bn-label">Código de mesa</label>
                        <input type="text" id="codMesa" name="cod_mesa"
                               class="bn-input w-100 <?= isset($errores['cod_mesa']) ? 'is-invalid' : '' ?>"
                               value="<?= htmlspecialchars($datos['cod_mesa']) ?>"
                               maxlength="10" required placeholder="Ej. M-01" autocomplete="off">
                        <div class="invalid-feedback" id="codMesaError"><?= htmlspecialchars($errores['cod_mesa'] ?? 'El código de la mesa es obligatorio.') ?></div>
                        <div class="bn-ayuda">Código visible de la mesa, único. Máximo 10 caracteres.</div>
                    </div>

                    <!-- Mesero asignado -->
                    <div class="col-12 col-md-6">
                        <label for="mesero" class="bn-label">Mesero asignado</label>
                        <select id="mesero" name="fk_usuario_encargado"
                                class="bn-select form-select <?= isset($errores['fk_usuario_encargado']) ? 'is-invalid' : '' ?>">
                            <option value="">Sin asignar</option>
                            <?php foreach ($meseros as $pk => $nombre): ?>
                                <option value="<?= (int)$pk ?>" <?= (string)$datos['fk_usuario_encargado'] === (string)$pk ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($nombre) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback"><?= htmlspecialchars($errores['fk_usuario_encargado'] ?? '') ?></div>
                        <div class="bn-ayuda">Solo aparecen usuarios con rol mesero.</div>
                    </div>

                    <?php if ($modoEdicion): ?>
                    <!-- Estatus (solo al editar: una mesa nueva siempre nace Disponible) -->
                    <div class="col-12">
                        <span class="bn-label">Estatus de la mesa</span>
                        <div class="bn-estatus-box d-flex align-items-center justify-content-between gap-3">
                            <div class="form-check form-switch bn-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="estatus" name="estatus" value="1"
                                       <?= $datos['estatus'] === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label bn-switch-texto <?= $datos['estatus'] === '1' ? 'ok' : 'off' ?>" for="estatus" id="estatusTexto">
                                    <?= $datos['estatus'] === '1' ? 'Disponible' : 'Fuera de servicio' ?>
                                </label>
                            </div>
                            <?php if ($modoEdicion): ?>
                                <span class="d-inline-flex align-items-center gap-2 small" style="color: var(--texto-suave);">
                                    Estado actual:
                                    <span class="bn-estado bn-estado-mesa-<?= $estadosMesa[$estadoActual][1] ?>">
                                        <?= htmlspecialchars($estadosMesa[$estadoActual][0]) ?>
                                    </span>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Notas informativas -->
                    <div class="col-12">
                        <div class="bn-nota d-none" id="notaFuera">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>
                            Una mesa fuera de servicio no se puede ocupar ni recibir pedidos.
                            <?php if ($modoEdicion && $estadoActual !== 'libre'): ?>
                                Esta mesa está <strong><?= htmlspecialchars(strtolower($estadosMesa[$estadoActual][0])) ?></strong> ahora mismo: verifica que ya no tenga clientes antes de sacarla de servicio.
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                </div>
            </div>

            <!-- Pie del formulario -->
            <div class="bn-form-pie d-flex flex-column-reverse flex-sm-row justify-content-end gap-2 p-3 p-md-4">
                <a href="mesas.php" class="bn-btn bn-btn-suave justify-content-center text-decoration-none">Cancelar</a>
                <button type="submit" class="bn-btn bn-btn-verde justify-content-center">
                    <i class="bi bi-check-lg"></i> <?= $modoEdicion ? 'Guardar cambios' : 'Registrar mesa' ?>
                </button>
            </div>
        </form>

    </main>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const formEl   = document.getElementById('formMesa');
    const codEl    = document.getElementById('codMesa');
    const codErr   = document.getElementById('codMesaError');
    const switchEl = document.getElementById('estatus');        // solo existe al editar
    const textoEl  = document.getElementById('estatusTexto');
    const notaEl   = document.getElementById('notaFuera');

    /* ---------- Código: siempre en mayúsculas y sin espacios ---------- */
    codEl.addEventListener('input', () => {
        codEl.value = codEl.value.toUpperCase().replace(/\s+/g, '');
        codEl.classList.remove('is-invalid');
    });

    /* ---------- Interruptor de estatus (solo al editar) ---------- */
    function actualizarEstatus() {
        const activo = switchEl.checked;
        textoEl.textContent = activo ? 'Disponible' : 'Fuera de servicio';
        textoEl.classList.toggle('ok', activo);
        textoEl.classList.toggle('off', !activo);
        notaEl.classList.toggle('d-none', activo);
    }
    if (switchEl) {
        switchEl.addEventListener('change', actualizarEstatus);
        actualizarEstatus();
    }

    /* ---------- Validación en el navegador (el servidor vuelve a validar) ---------- */
    formEl.addEventListener('submit', e => {
        const cod = codEl.value.trim();
        let error = '';
        if (cod === '')           error = 'El código de la mesa es obligatorio.';
        else if (cod.length > 10) error = 'El código no puede pasar de 10 caracteres.';
        else if (!/^[A-Z0-9][A-Z0-9-]*$/.test(cod)) error = 'Usa solo letras, números y guion (ej. M-01).';

        codEl.classList.toggle('is-invalid', !!error);
        if (error) {
            e.preventDefault();
            codErr.textContent = error;
            codEl.focus();
        }
    });
</script>
</body>
</html>
