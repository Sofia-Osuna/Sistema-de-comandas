<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../modelos/Mesa.php';
require_once __DIR__ . '/../../modelos/Bitacora.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'mensaje' => 'Método no permitido.']);
    exit;
}

$rol = strtolower((string) ($_SESSION['usuario']['rol'] ?? $_SESSION['rol'] ?? ''));
if (!in_array($rol, ['admin', 'mesero'], true)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'mensaje' => 'No tienes permiso para cambiar el estado de las mesas.']);
    exit;
}

$raw  = file_get_contents('php://input');
$data = json_decode($raw ?: '', true);
if (!is_array($data)) {
    $data = $_POST;
}

if (!csrf_validar($data['csrf_token'] ?? null)) {
    http_response_code(419);
    echo json_encode(['ok' => false, 'mensaje' => 'La sesión del formulario expiró. Recarga la página.']);
    exit;
}

$idMesa   = (int) ($data['id'] ?? 0);
$estadoUI = (string) ($data['estado'] ?? '');

$mapaEstados = [
    'libre'   => 'libre',
    'ocupada' => 'ocupada',
    'cuenta'  => 'esperando_cuenta',
];

if ($idMesa <= 0 || !isset($mapaEstados[$estadoUI])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'mensaje' => 'Datos de mesa o estado no válidos.']);
    exit;
}

try {
    $actualizada = Mesa::cambiarEstado($idMesa, $mapaEstados[$estadoUI]);
    if (!$actualizada) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'No se pudo cambiar el estado (revisa que la mesa exista y esté activa).']);
        exit;
    }

    $idUsuario = (int) ($_SESSION['usuario']['pk_usuario'] ?? $_SESSION['usuario']['id'] ?? $_SESSION['pk_usuario'] ?? 0);
    $ip        = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if ($idUsuario > 0 && class_exists('Bitacora')) {
        Bitacora::registrar($idUsuario, 'MESA_ESTADO', "Mesa ID {$idMesa} -> {$mapaEstados[$estadoUI]}", $ip);
    }

    echo json_encode([
        'ok'      => true,
        'estado'  => $estadoUI,
        'minutos' => $estadoUI === 'libre' ? 0 : ($estadoUI === 'ocupada' ? 1 : null),
    ]);
} catch (Throwable $e) {
    error_log('[Beanora] mesa_estado: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'mensaje' => 'Error al actualizar la mesa en la base de datos.']);
}