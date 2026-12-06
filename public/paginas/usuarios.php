<?php
require_once __DIR__ . '/../../includes/auth.php';
requerirRol(['admin']);
require_once __DIR__ . '/../../modelos/Usuario.php';

$usuarios = Usuario::listar();

$mensajeExito = $_SESSION['usuario_exito'] ?? null;
$mensajeError = $_SESSION['usuario_error'] ?? null;
unset($_SESSION['usuario_exito'], $_SESSION['usuario_error']);

$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Usuarios y Roles | Beanora</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,500&family=Outfit:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet" href="../assets/lib/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/usuarios.css">
</head>
<body>
<div class="d-flex flex-column flex-lg-row">

    <?php include '../../includes/sidebar.php'; ?>

    <main class="contenido-panel flex-grow-1 p-4 p-lg-5">

        <!-- Encabezado -->
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
            <div>
                <h1 class="titulo-pagina mb-1">Usuarios y Roles</h1>
                <p class="fs-5 text-secondary mb-0">Administración de credenciales y permisos del personal.</p>
            </div>
            <a href="formulario-usuario.php" class="btn btn-principal btn-lg rounded-3 d-inline-flex align-items-center justify-content-center gap-2">
                <i class="bi bi-person-plus-fill"></i> Nuevo Usuario
            </a>
        </div>

        <?php if ($mensajeExito): ?>
            <div class="alert alert-success d-flex align-items-center gap-2 mb-4" role="alert">
                <i class="bi bi-check-circle-fill"></i>
                <div><?= $e($mensajeExito) ?></div>
            </div>
        <?php endif; ?>

        <?php if ($mensajeError): ?>
            <div class="alert alert-danger d-flex align-items-center gap-2 mb-4" role="alert">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <div><?= $e($mensajeError) ?></div>
            </div>
        <?php endif; ?>

        <!-- ================= TARJETAS (celular) ================= -->
        <div class="d-md-none">
            <?php foreach ($usuarios as $u):
                $nombreCompleto = trim($u['nombres'] . ' ' . $u['apellido_paterno'] . ' ' . ($u['apellido_materno'] ?? ''));
                $estaBloqueado  = !empty($u['bloqueado_hasta']) && strtotime((string)$u['bloqueado_hasta']) > time();
                $estaActivo     = (string)$u['estatus'] === '1';
                $accesoTexto    = !empty($u['ultimo_acceso']) ? date('d/m/Y H:i', strtotime((string)$u['ultimo_acceso'])) : 'Sin acceso';
                $rolTexto       = ucfirst((string)$u['rol']);
                $rolClase       = strtolower((string)$u['rol']);
                $idUsuario      = (int)$u['pk_usuario'];
            ?>
                <div class="card border-0 shadow-sm rounded-4 mb-3">
                    <div class="card-body p-4">

                        <div class="d-flex align-items-center gap-3 mb-3">
                            <span class="avatar-inicial">
                                <?= $e(mb_strtoupper(mb_substr((string)$u['nombres'], 0, 1))) ?>
                            </span>
                            <div class="overflow-hidden">
                                <div class="fw-semibold fs-5 text-truncate"><?= $e($nombreCompleto) ?></div>
                                <div class="text-secondary text-truncate"><?= $e($u['correo']) ?></div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                            <span class="badge rounded-pill rol-<?= $e($rolClase) ?>">
                                <?= $e($rolTexto) ?>
                            </span>
                            <?php if ($estaBloqueado): ?>
                                <span class="badge estado-bloqueado"><i class="bi bi-lock-fill"></i> BLOQUEADO</span>
                            <?php elseif ($estaActivo): ?>
                                <span class="badge estado-activo">ACTIVO</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">INACTIVO</span>
                            <?php endif; ?>
                            <span class="text-muted small ms-auto">
                                <i class="bi bi-clock"></i> <?= $e($accesoTexto) ?>
                            </span>
                        </div>

                        <div class="d-flex flex-wrap gap-2 border-top pt-3">
                            <?php if ($estaBloqueado): ?>
                                <form action="../acciones/usuario_acciones.php" method="POST" class="flex-fill">
                                    <input type="hidden" name="accion" value="desbloquear">
                                    <input type="hidden" name="id" value="<?= $idUsuario ?>">
                                    <button type="submit" class="btn btn-warning w-100">
                                        <i class="bi bi-key-fill"></i> Desbloquear
                                    </button>
                                </form>
                            <?php endif; ?>

                            <a href="formulario-usuario.php?id=<?= $idUsuario ?>" class="btn btn-light flex-fill">
                                <i class="bi bi-pencil"></i> Editar
                            </a>

                            <form action="../acciones/usuario_acciones.php" method="POST" class="flex-fill">
                                <input type="hidden" name="accion" value="toggle_estatus">
                                <input type="hidden" name="id" value="<?= $idUsuario ?>">
                                <input type="hidden" name="estatus" value="<?= $estaActivo ? '0' : '1' ?>">
                                <button type="submit" class="btn btn-light w-100">
                                    <?= $estaActivo ? 'Desactivar' : 'Activar' ?>
                                </button>
                            </form>

                            <form action="../acciones/usuario_acciones.php" method="POST" onsubmit="return confirm('¿Restablecer la contraseña de este usuario a Beanora2026!?');">
                                <input type="hidden" name="accion" value="reset_password">
                                <input type="hidden" name="id" value="<?= $idUsuario ?>">
                                <button type="submit" class="btn btn-light" title="Restablecer contraseña">
                                    <i class="bi bi-arrow-counterclockwise"></i>
                                </button>
                            </form>
                        </div>

                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- ================= TABLA (tableta y escritorio) ================= -->
        <div class="d-none d-md-block bg-white rounded-4 shadow-sm overflow-hidden">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 tabla-usuarios">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th>Usuario</th>
                            <th>Correo</th>
                            <th>Rol</th>
                            <th>Estado</th>
                            <th class="d-none d-lg-table-cell">Último acceso</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($usuarios as $u):
                        $nombreCompleto = trim($u['nombres'] . ' ' . $u['apellido_paterno'] . ' ' . ($u['apellido_materno'] ?? ''));
                        $estaBloqueado  = !empty($u['bloqueado_hasta']) && strtotime((string)$u['bloqueado_hasta']) > time();
                        $estaActivo     = (string)$u['estatus'] === '1';
                        $accesoTexto    = !empty($u['ultimo_acceso']) ? date('d/m/Y H:i', strtotime((string)$u['ultimo_acceso'])) : 'Sin acceso';
                        $rolTexto       = ucfirst((string)$u['rol']);
                        $rolClase       = strtolower((string)$u['rol']);
                        $idUsuario      = (int)$u['pk_usuario'];
                    ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <span class="avatar-inicial">
                                        <?= $e(mb_strtoupper(mb_substr((string)$u['nombres'], 0, 1))) ?>
                                    </span>
                                    <span class="fw-semibold"><?= $e($nombreCompleto) ?></span>
                                </div>
                            </td>
                            <td class="text-secondary"><?= $e($u['correo']) ?></td>
                            <td>
                                <span class="badge rounded-pill rol-<?= $e($rolClase) ?>">
                                    <?= $e($rolTexto) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($estaBloqueado): ?>
                                    <span class="badge estado-bloqueado"><i class="bi bi-lock-fill"></i> BLOQUEADO</span>
                                <?php elseif ($estaActivo): ?>
                                    <span class="badge estado-activo">ACTIVO</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">INACTIVO</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-muted d-none d-lg-table-cell"><?= $e($accesoTexto) ?></td>
                            <td>
                                <div class="d-flex justify-content-end align-items-center flex-wrap gap-2">
                                    <?php if ($estaBloqueado): ?>
                                        <form action="../acciones/usuario_acciones.php" method="POST" class="d-inline">
                                            <input type="hidden" name="accion" value="desbloquear">
                                            <input type="hidden" name="id" value="<?= $idUsuario ?>">
                                            <button type="submit" class="btn btn-warning">
                                                <i class="bi bi-key-fill"></i> Desbloquear
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <a href="formulario-usuario.php?id=<?= $idUsuario ?>" class="btn btn-light" title="Editar usuario">
                                        <i class="bi bi-pencil"></i>
                                    </a>

                                    <form action="../acciones/usuario_acciones.php" method="POST" class="d-inline">
                                        <input type="hidden" name="accion" value="toggle_estatus">
                                        <input type="hidden" name="id" value="<?= $idUsuario ?>">
                                        <input type="hidden" name="estatus" value="<?= $estaActivo ? '0' : '1' ?>">
                                        <button type="submit" class="btn btn-light">
                                            <?= $estaActivo ? 'Desactivar' : 'Activar' ?>
                                        </button>
                                    </form>

                                    <form action="../acciones/usuario_acciones.php" method="POST" class="d-inline" onsubmit="return confirm('¿Restablecer la contraseña de este usuario a Beanora2026!?');">
                                        <input type="hidden" name="accion" value="reset_password">
                                        <input type="hidden" name="id" value="<?= $idUsuario ?>">
                                        <button type="submit" class="btn btn-link text-secondary" title="Restablecer contraseña">
                                            <i class="bi bi-arrow-counterclockwise"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </main>
</div>

<script src="../assets/lib/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>