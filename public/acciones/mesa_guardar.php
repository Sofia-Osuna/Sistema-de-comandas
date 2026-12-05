<?php
/**
 * Acción: crear o editar una mesa.
 * Recibe el POST de public/paginas/formulario-mesas.php (id = 0 → crear, id > 0 → editar).
 *
 * El servidor es la autoridad: se vuelve a validar todo aunque el navegador ya lo haya hecho.
 * Patrón Post/Redirect/Get: al terminar siempre se redirige (nunca se muestra HTML aquí).
 * Todo el acceso a la BD es con procedimientos almacenados (modelos/Mesa.php).
 */

// Sesión + rol admin + solo POST (si algo falla, corta aquí). Deja listos $idUsuario, $ip y post_texto().
require_once __DIR__ . '/../../includes/acciones-admin.php';
require_once __DIR__ . '/../../modelos/Mesa.php';
require_once __DIR__ . '/../../modelos/Bitacora.php';

function irA(string $url): never
{
    header('Location: ' . $url);
    exit;
}

$id        = (int) post_texto('id');
$esEdicion = $id > 0;
$volver    = '../paginas/formulario-mesas.php' . ($esEdicion ? '?id=' . $id : '');

if (!csrf_validar($_POST['csrf_token'] ?? null)) {
    $_SESSION['mesa_form'] = ['id' => $id, 'general' => 'La sesión del formulario expiró. Intenta de nuevo.', 'errores' => [], 'old' => []];
    irA($volver);
}

// ----- Leer y limpiar lo que mandó el usuario -----
$cod       = mb_strtoupper(trim(post_texto('cod_mesa')), 'UTF-8');
$meseroTxt = trim(post_texto('fk_usuario_encargado'));
// Al crear, la mesa nace disponible; el interruptor de estatus solo existe al editar.
$estatus   = $esEdicion ? (isset($_POST['estatus']) ? '1' : '0') : '1';

$errores = [];

try {
    // ----- Validar -----
    if ($cod === '') {
        $errores['cod_mesa'] = 'El código de la mesa es obligatorio.';
    } elseif (mb_strlen($cod, 'UTF-8') > 10) {
        $errores['cod_mesa'] = 'El código no puede pasar de 10 caracteres.';
    } elseif (!preg_match('/^[A-Z0-9][A-Z0-9-]*$/', $cod)) {
        $errores['cod_mesa'] = 'Usa solo letras, números y guion (ej. M-01).';
    } elseif (Mesa::existeCodigo($cod, $id)) {
        $errores['cod_mesa'] = "El código $cod ya está registrado en otra mesa.";
    }

    // Mesero: vacío = sin asignar (NULL); si viene, debe ser un usuario activo con rol mesero
    $fkMesero = null;
    if ($meseroTxt !== '') {
        $n = filter_var($meseroTxt, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($n === false || !Mesa::existeMesero($n)) {
            $errores['fk_usuario_encargado'] = 'Selecciona un mesero válido.';
        } else {
            $fkMesero = $n;
        }
    }

    // En edición, la mesa debe existir
    if ($esEdicion && Mesa::obtener($id) === null) {
        $_SESSION['flash_mesas'] = ['tipo' => 'aviso', 'msg' => 'La mesa que intentas editar ya no existe.'];
        irA('../paginas/mesas.php');
    }

    if ($errores) {
        $_SESSION['mesa_form'] = [
            'id'      => $id,
            'general' => '',
            'errores' => $errores,
            'old'     => ['cod_mesa' => $cod, 'fk_usuario_encargado' => $meseroTxt, 'estatus' => $estatus],
        ];
        irA($volver);
    }

    // ----- Guardar (procedimientos almacenados editar_mesa / insertar_mesa) -----
    try {
        if ($esEdicion) {
            Mesa::actualizar($id, $cod, $fkMesero, $estatus);
        } else {
            Mesa::crear($cod, $fkMesero);
        }
    } catch (PDOException $e) {
        // 1062 = entrada duplicada: otra persona registró el mismo código justo antes (UNIQUE de cod_mesa)
        if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
            $_SESSION['mesa_form'] = [
                'id' => $id, 'general' => '',
                'errores' => ['cod_mesa' => "El código $cod ya está registrado en otra mesa."],
                'old' => ['cod_mesa' => $cod, 'fk_usuario_encargado' => $meseroTxt, 'estatus' => $estatus],
            ];
            irA($volver);
        }
        throw $e;
    }

    Bitacora::registrar(
        $idUsuario,
        $esEdicion ? 'MESA_EDITAR' : 'MESA_CREAR',
        ($esEdicion ? "Edición de la mesa id $id: " : 'Alta de mesa: ') . $cod . ($esEdicion ? " (estatus $estatus)" : ''),
        $ip
    );

    $_SESSION['flash_mesas'] = [
        'tipo' => 'ok',
        'msg'  => $esEdicion ? "Mesa $cod actualizada correctamente." : "Mesa $cod registrada correctamente.",
    ];
    irA('../paginas/mesas.php');

} catch (Throwable $e) {
    error_log('[Beanora] mesa_guardar: ' . $e->getMessage());   // el detalle técnico solo va al log
    $_SESSION['mesa_form'] = [
        'id' => $id, 'errores' => [], 'old' => [],
        'general' => 'Ocurrió un error al guardar la mesa. Intenta de nuevo.',
    ];
    irA($volver);
}
