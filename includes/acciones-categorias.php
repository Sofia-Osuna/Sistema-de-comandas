<?php
// includes/acciones-categorias.php
// Comprobaciones COMUNES de las acciones de categorías (sesión, rol, POST, CSRF
// y conexión). Cada archivo public/acciones/categoria-*.php lo incluye en su
// primera línea.
//
// Al terminar deja disponibles: $modelo (Categoria), $idUsuario, $ip y redirigir().

require_once __DIR__ . '/csrf.php';          // inicia la sesión

const PAGINA_CATEGORIAS = '../paginas/categoria.php';

/** Guarda el resultado en sesión (flash) y redirige. $destino por defecto: la tabla. */
function redirigir(array $flash = [], string $destino = PAGINA_CATEGORIAS): void
{
    if ($flash) {
        $_SESSION['flash_categorias'] = $flash;
    }
    header('Location: ' . $destino);
    exit;
}

// 1) Sesión y rol (igual que metodos de pago).
// TODO auth: cuando exista includes/auth.php, cambiar este bloque por su función.
if (
    empty($_SESSION['usuario']['id']) ||
    (($_SESSION['usuario']['rol'] ?? '') !== 'admin')
) {
    http_response_code(403);
    exit('Acceso denegado.');
}

$idUsuario = (int) $_SESSION['usuario']['id'];

// 2) Solo POST.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido.');
}

// 3) CSRF.
if (!csrf_validar($_POST['csrf_token'] ?? null)) {
    redirigir(['ok' => false, 'mensaje' => 'La sesión del formulario expiró. Intenta de nuevo.']);
}

// 4) Conexión y modelo.
try {
    require_once __DIR__ . '/../modelos/Conexion.php';
    require_once __DIR__ . '/../modelos/Categoria.php';
    $modelo = new Categoria((new Conexion())->conectar());
} catch (Throwable $e) {
    error_log('[categorias] ' . $e->getMessage());
    redirigir(['ok' => false, 'mensaje' => 'No se pudo conectar con la base de datos.']);
}

$ip = $_SERVER['REMOTE_ADDR'] ?? '';

// Lee un campo del POST como texto; si llega un arreglo (campo[]=x) lo ignora.
function post_texto(string $campo): string
{
    $v = $_POST[$campo] ?? '';
    return is_string($v) ? $v : '';
}
