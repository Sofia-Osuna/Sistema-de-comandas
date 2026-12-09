<?php
/**
 * Acción: crear o editar un producto.
 * Recibe el POST de public/paginas/formulario-producto.php (id = 0 → crear, id > 0 → editar).
 *
 * El servidor es la autoridad: se vuelve a validar todo aunque el navegador ya lo haya hecho.
 * Patrón Post/Redirect/Get: al terminar siempre se redirige (nunca se muestra HTML aquí).
 */

// Sesión + rol admin + solo POST (si algo falla, corta aquí). Deja listos $idUsuario, $ip y post_texto().
require_once __DIR__ . '/../../includes/acciones-admin.php';
require_once __DIR__ . '/../../modelos/Producto.php';   // todo el acceso a BD es con procedimientos almacenados
require_once __DIR__ . '/../../modelos/Bitacora.php';

const DIR_IMAGENES = __DIR__ . '/../assets/img/platillos/';
const MAX_BYTES    = 2 * 1024 * 1024; // 2 MB
const TIPOS_IMG    = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

function irA(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/** Devuelve el nombre de archivo guardado, null si no se subió nada, o string con el error en $error. */
function guardarImagen(array $archivo, ?string &$error): ?string
{
    $error = null;
    $codigo = $archivo['error'] ?? UPLOAD_ERR_NO_FILE;

    if ($codigo === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($codigo === UPLOAD_ERR_INI_SIZE || $codigo === UPLOAD_ERR_FORM_SIZE) {
        $error = 'La imagen pesa más de 2 MB. Elige una más ligera.';
        return null;
    }
    if ($codigo !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
        error_log('[DEBUG IMG] fallo upload codigo=' . $codigo . ' tmp_name=' . ($archivo['tmp_name'] ?? ''));
        $error = 'No se pudo subir la imagen. Intenta de nuevo.';
        return null;
    }
    if ($archivo['size'] > MAX_BYTES) {
        $error = 'La imagen pesa más de 2 MB. Elige una más ligera.';
        return null;
    }

    // El tipo se detecta por el CONTENIDO del archivo, no por el nombre ni por el tipo que manda el navegador
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
    if (!isset(TIPOS_IMG[$mime]) || @getimagesize($archivo['tmp_name']) === false) {
        error_log('[DEBUG IMG] mime/getimagesize rechazado mime=' . var_export($mime, true));
        $error = 'Formato no permitido. Usa JPG, PNG o WEBP.';
        return null;
    }

    // Crear carpeta si no existe y comprobar permisos de escritura
    if (!is_dir(DIR_IMAGENES) && !mkdir(DIR_IMAGENES, 0775, true) && !is_dir(DIR_IMAGENES)) {
        error_log('[DEBUG IMG] no se pudo crear dir=' . DIR_IMAGENES);
        $error = 'No se pudo preparar la carpeta para guardar la imagen en el servidor.';
        return null;
    }

    if (!is_writable(DIR_IMAGENES)) {
        error_log('[DEBUG IMG] sin escritura en dir=' . DIR_IMAGENES . ' realpath=' . var_export(realpath(DIR_IMAGENES), true));
        $error = 'La carpeta de imágenes no tiene permisos de escritura en el servidor.';
        return null;
    }

    // Nombre aleatorio: se ignora por completo el nombre que mandó el usuario
    $nombre = bin2hex(random_bytes(16)) . '.' . TIPOS_IMG[$mime];
    $destino = DIR_IMAGENES . $nombre;

    if (!move_uploaded_file($archivo['tmp_name'], $destino)) {
        error_log('[DEBUG IMG] move_uploaded_file fallo tmp=' . $archivo['tmp_name'] . ' destino=' . $destino . ' exists=' . (file_exists($destino) ? '1' : '0'));
        $error = 'No se pudo guardar la imagen en el servidor.';
        return null;
    }
    return $nombre;
}

function borrarImagen(?string $nombre): void
{
    if ($nombre === null || $nombre === '') {
        return;
    }
    $ruta = DIR_IMAGENES . basename($nombre);
    if (is_file($ruta)) {
        @unlink($ruta);
    }
}

// ---------------------------------------------------------------------------
$id        = (int) post_texto('id');
$esEdicion = $id > 0;
$volver    = '../paginas/formulario-producto.php' . ($esEdicion ? '?id=' . $id : '');

if (!csrf_validar($_POST['csrf_token'] ?? null)) {
    $_SESSION['producto_form'] = ['id' => $id, 'general' => 'La sesión del formulario expiró. Intenta de nuevo.', 'errores' => [], 'old' => []];
    irA($volver);
}

// ----- Leer y limpiar lo que mandó el usuario -----
// post_texto() ignora los campos que lleguen como arreglo (producto[]=x)
$nombre      = trim(post_texto('producto'));
$descripcion = trim(post_texto('descripcion'));
$fkCategoria = (int) post_texto('fk_categoria');
$precioTxt   = trim(post_texto('precio'));
$stockTxt    = trim(post_texto('stock'));
$quitarImg   = post_texto('quitar_imagen') === '1';
$marcadoDisp = isset($_POST['estado']); // checkbox "Disponible"

$errores = [];

try {
    // ----- Validar -----
    $len = mb_strlen($nombre, 'UTF-8');
    if ($len < 1 || $len > 50) {
        $errores['producto'] = 'El nombre es obligatorio y admite hasta 50 caracteres.';
    } elseif (preg_match('/[\x00-\x1F\x7F]/', $nombre)) {
        $errores['producto'] = 'El nombre contiene caracteres no permitidos.';
    }
    if (mb_strlen($descripcion, 'UTF-8') > 255) {
        $errores['descripcion'] = 'La descripción admite hasta 255 caracteres.';
    } elseif (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $descripcion)) {
        $errores['descripcion'] = 'La descripción contiene caracteres no permitidos.';
    }
    if ($fkCategoria <= 0 || !Producto::existeCategoria($fkCategoria)) {
        $errores['fk_categoria'] = 'Selecciona una categoría válida.';
    }
    if (!preg_match('/^\d{1,4}(\.\d{1,2})?$/', $precioTxt) || (float) $precioTxt < 0.01) {
        $errores['precio'] = 'Ingresa un precio entre $0.01 y $9,999.99.';
    }
    $stock = filter_var($stockTxt, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 9999]]);
    if ($stock === false) {
        $errores['stock'] = 'Ingresa un número entero de 0 a 9,999.';
    }
    if (!isset($errores['producto']) && !isset($errores['fk_categoria'])
        && Producto::existeNombre($nombre, $fkCategoria, $id)) {
        $errores['producto'] = 'Ya existe un producto con ese nombre en esta categoría.';
    }

    // En edición, el producto debe existir y seguir activo
    $actual = null;
    if ($esEdicion) {
        $actual = Producto::obtener($id);
        if ($actual === null) {
            $_SESSION['flash_menu'] = ['tipo' => 'aviso', 'msg' => 'El producto que intentas editar ya no existe.'];
            irA('../paginas/menu.php');
        }
    }

    // ----- Imagen (solo se procesa si el resto es válido, para no dejar archivos huérfanos) -----
    $imagenNueva = null;
    $errorImagen = null;
    if (!$errores) {
        $imagenNueva = guardarImagen($_FILES['imagen'] ?? [], $errorImagen);
        if ($errorImagen !== null) {
            $errores['imagen'] = $errorImagen;
        }
    }

    if ($errores) {
        $_SESSION['producto_form'] = [
            'id'      => $id,
            'general' => '',
            'errores' => $errores,
            'old'     => [
                'producto' => $nombre, 'fk_categoria' => $fkCategoria, 'descripcion' => $descripcion,
                'precio' => $precioTxt, 'stock' => $stockTxt,
                'estado' => $marcadoDisp ? 'disponible' : 'agotado',
            ],
        ];
        irA($volver);
    }

    // ----- Reglas de negocio -----
    // Con stock 0 siempre queda agotado; con stock > 0 manda el interruptor.
    $estado = ($stock === 0 || !$marcadoDisp) ? 'agotado' : 'disponible';

    $imagenAnterior = $actual['imagen'] ?? null;
    if ($imagenNueva !== null) {
        $imagenFinal = $imagenNueva;            // se subió una nueva
    } elseif ($quitarImg) {
        $imagenFinal = null;                    // pidió quitar la actual
    } else {
        $imagenFinal = $imagenAnterior;         // se conserva la actual
    }

    $datos = [
        'producto'     => $nombre,
        'fk_categoria' => $fkCategoria,
        'descripcion'  => $descripcion === '' ? null : $descripcion,
        'precio'       => number_format((float) $precioTxt, 2, '.', ''),
        'imagen'       => $imagenFinal,
        'stock'        => $stock,
        'estado'       => $estado,
    ];

    // ----- Guardar (procedimientos almacenados editar_producto / insertar_producto) -----
    try {
        if ($esEdicion) {
            Producto::actualizar($id, $datos);
        } else {
            Producto::crear($datos);
        }
    } catch (Throwable $e) {
        borrarImagen($imagenNueva); // no dejar la foto subida si la BD falló
        throw $e;
    }

    // La imagen vieja solo se borra cuando ya quedó guardado el cambio
    if ($esEdicion && $imagenAnterior !== $imagenFinal) {
        borrarImagen($imagenAnterior);
    }

    Bitacora::registrar(
        $idUsuario,
        $esEdicion ? 'PRODUCTO_EDITAR' : 'PRODUCTO_CREAR',
        ($esEdicion ? "Edición del producto id $id: " : 'Alta de producto: ') . $nombre,
        $ip
    );

    $_SESSION['flash_menu'] = [
        'tipo' => 'ok',
        'msg'  => $esEdicion ? "Producto \"{$nombre}\" actualizado correctamente."
                             : "Producto \"{$nombre}\" registrado correctamente.",
    ];
    irA('../paginas/menu.php');

} catch (Throwable $e) {
    error_log('[Beanora] producto_guardar: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    $_SESSION['producto_form'] = [
        'id' => $id, 'errores' => [], 'old' => [],
        'general' => 'Ocurrió un error al guardar el producto. Intenta de nuevo.',
    ];
    irA($volver);
}