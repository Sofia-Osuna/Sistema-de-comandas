<?php
require_once __DIR__ . '/../../includes/auth.php';
requerirRol(['admin']);
require_once __DIR__ . '/../../modelos/Conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../paginas/usuarios.php');
    exit;
}

$conexionObj = new Conexion();
$pdo = $conexionObj->conectar();
$adminId = (int)($_SESSION['usuario']['id'] ?? 0);

function bitacoraUsuario(PDO $pdo, int $fkUsuario, string $accion, string $detalle): void
{
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $sql = "INSERT INTO bitacora (fk_usuario, accion, detalle, ip, fecha, hora)
                VALUES (:fk_usuario, :accion, :detalle, :ip, CURDATE(), CURTIME())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':fk_usuario' => $fkUsuario,
            ':accion'     => $accion,
            ':detalle'    => mb_substr($detalle, 0, 255),
            ':ip'         => $ip,
        ]);
    } catch (Throwable $e) {
        // Ignorar si falla bitácora
    }
}

$accion = $_POST['accion'] ?? 'guardar';
$id     = (int)($_POST['id'] ?? 0);

// ================= 1. GUARDAR (CREAR O EDITAR) =================
if ($accion === 'guardar') {
    $nombres         = trim($_POST['nombres'] ?? '');
    $apellidoPaterno = trim($_POST['apellido_paterno'] ?? '');
    $apellidoMaterno = trim($_POST['apellido_materno'] ?? '');
    $correo          = trim($_POST['correo'] ?? '');
    $fkRol           = (int)($_POST['fk_rol'] ?? 0);
    $password        = $_POST['password'] ?? '';
    $confirmar       = $_POST['confirmar'] ?? '';
    $estatus         = isset($_POST['activo']) ? '1' : '0';

    $urlRetorno = $id > 0 ? "../paginas/formulario-usuario.php?id=$id" : '../paginas/formulario-usuario.php';

    if ($nombres === '' || $apellidoPaterno === '' || $correo === '' || $fkRol <= 0) {
        $_SESSION['usuario_error'] = 'Completa todos los campos obligatorios.';
        header("Location: $urlRetorno");
        exit;
    }

    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['usuario_error'] = 'El correo electrónico no es válido.';
        header("Location: $urlRetorno");
        exit;
    }

    // Evitar que el admin se desactive a sí mismo
    if ($id === $adminId && $estatus === '0') {
        $_SESSION['usuario_error'] = 'No puedes desactivar tu propia cuenta.';
        header("Location: $urlRetorno");
        exit;
    }

    // Verificar correo duplicado
    $dup = $pdo->prepare("SELECT pk_usuario FROM usuarios WHERE correo = :correo AND pk_usuario <> :id LIMIT 1");
    $dup->execute([':correo' => $correo, ':id' => $id]);
    if ($dup->fetch()) {
        $_SESSION['usuario_error'] = 'Ese correo ya pertenece a otro usuario.';
        header("Location: $urlRetorno");
        exit;
    }

    // Validar contraseña (obligatoria al crear, opcional al editar)
    if ($id === 0 || $password !== '') {
        if (strlen($password) < 8 || strlen($password) > 72) {
            $_SESSION['usuario_error'] = 'La contraseña debe tener entre 8 y 72 caracteres.';
            header("Location: $urlRetorno");
            exit;
        }
        if ($password !== $confirmar) {
            $_SESSION['usuario_error'] = 'Las contraseñas no coinciden.';
            header("Location: $urlRetorno");
            exit;
        }
    }

    if ($id === 0) {
        // CREAR
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $sql = "INSERT INTO usuarios (fk_rol, nombres, apellido_paterno, apellido_materno, correo, password_hash, estatus)
                VALUES (:fk_rol, :nombres, :ap_paterno, :ap_materno, :correo, :hash, :estatus)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':fk_rol'     => $fkRol,
            ':nombres'    => $nombres,
            ':ap_paterno' => $apellidoPaterno,
            ':ap_materno' => $apellidoMaterno !== '' ? $apellidoMaterno : null,
            ':correo'     => $correo,
            ':hash'       => $hash,
            ':estatus'    => $estatus,
        ]);

        bitacoraUsuario($pdo, $adminId, 'CREAR_USUARIO', "Creó al usuario $correo");
        $_SESSION['usuario_exito'] = 'Usuario creado correctamente.';
    } else {
        // EDITAR
        if ($password !== '') {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $sql = "UPDATE usuarios
                    SET fk_rol = :fk_rol,
                        nombres = :nombres,
                        apellido_paterno = :ap_paterno,
                        apellido_materno = :ap_materno,
                        correo = :correo,
                        password_hash = :hash,
                        estatus = :estatus
                    WHERE pk_usuario = :id";
            $params = [
                ':fk_rol'     => $fkRol,
                ':nombres'    => $nombres,
                ':ap_paterno' => $apellidoPaterno,
                ':ap_materno' => $apellidoMaterno !== '' ? $apellidoMaterno : null,
                ':correo'     => $correo,
                ':hash'       => $hash,
                ':estatus'    => $estatus,
                ':id'         => $id,
            ];
        } else {
            $sql = "UPDATE usuarios
                    SET fk_rol = :fk_rol,
                        nombres = :nombres,
                        apellido_paterno = :ap_paterno,
                        apellido_materno = :ap_materno,
                        correo = :correo,
                        estatus = :estatus
                    WHERE pk_usuario = :id";
            $params = [
                ':fk_rol'     => $fkRol,
                ':nombres'    => $nombres,
                ':ap_paterno' => $apellidoPaterno,
                ':ap_materno' => $apellidoMaterno !== '' ? $apellidoMaterno : null,
                ':correo'     => $correo,
                ':estatus'    => $estatus,
                ':id'         => $id,
            ];
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        bitacoraUsuario($pdo, $adminId, 'EDITAR_USUARIO', "Editó al usuario ID $id ($correo)");
        $_SESSION['usuario_exito'] = 'Cambios guardados correctamente.';
    }

    header('Location: ../paginas/usuarios.php');
    exit;
}

// ================= 2. ACTIVAR / DESACTIVAR =================
if ($accion === 'toggle_estatus' && $id > 0) {
    if ($id === $adminId) {
        $_SESSION['usuario_error'] = 'No puedes desactivar tu propia cuenta.';
        header('Location: ../paginas/usuarios.php');
        exit;
    }

    $nuevoEstatus = ($_POST['estatus'] ?? '0') === '1' ? '1' : '0';
    $stmt = $pdo->prepare("UPDATE usuarios SET estatus = :estatus WHERE pk_usuario = :id");
    $stmt->execute([':estatus' => $nuevoEstatus, ':id' => $id]);

    $texto = $nuevoEstatus === '1' ? 'Activó' : 'Desactivó';
    bitacoraUsuario($pdo, $adminId, 'ESTATUS_USUARIO', "$texto al usuario ID $id");
    $_SESSION['usuario_exito'] = "Usuario " . ($nuevoEstatus === '1' ? 'activado' : 'desactivado') . " correctamente.";
    header('Location: ../paginas/usuarios.php');
    exit;
}

// ================= 3. DESBLOQUEAR =================
if ($accion === 'desbloquear' && $id > 0) {
    $stmt = $pdo->prepare("UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL WHERE pk_usuario = :id");
    $stmt->execute([':id' => $id]);

    bitacoraUsuario($pdo, $adminId, 'DESBLOQUEAR_USUARIO', "Desbloqueó al usuario ID $id");
    $_SESSION['usuario_exito'] = 'Cuenta desbloqueada correctamente.';
    header('Location: ../paginas/usuarios.php');
    exit;
}

// ================= 4. RESTABLECER CONTRASEÑA =================
if ($accion === 'reset_password' && $id > 0) {
    $claveTemporal = 'Beanora2026!';
    $hash = password_hash($claveTemporal, PASSWORD_BCRYPT);

    $stmt = $pdo->prepare("UPDATE usuarios
                           SET password_hash = :hash, intentos_fallidos = 0, bloqueado_hasta = NULL
                           WHERE pk_usuario = :id");
    $stmt->execute([':hash' => $hash, ':id' => $id]);

    bitacoraUsuario($pdo, $adminId, 'RESET_PASSWORD', "Restableció contraseña del usuario ID $id");
    $_SESSION['usuario_exito'] = "Contraseña restablecida a: $claveTemporal";
    header('Location: ../paginas/usuarios.php');
    exit;
}

header('Location: ../paginas/usuarios.php');
exit;