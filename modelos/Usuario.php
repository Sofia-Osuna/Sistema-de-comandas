<?php
require_once __DIR__ . '/ModeloSP.php';

class Usuario extends ModeloSP
{
    public static function listar(): array
    {
        $sql = "SELECT u.pk_usuario, u.nombres, u.apellido_paterno, u.apellido_materno,
                       u.correo, u.estatus, u.bloqueado_hasta, u.ultimo_acceso, r.rol
                FROM usuarios u
                INNER JOIN roles r ON u.fk_rol = r.pk_rol
                ORDER BY u.pk_usuario ASC";
        return self::consultar($sql);
    }

    public static function obtenerPorId(int $id): ?array
    {
        $sql = "SELECT u.pk_usuario, u.fk_rol, u.nombres, u.apellido_paterno,
                       u.apellido_materno, u.correo, u.password_hash, u.google_id,
                       u.estatus, u.intentos_fallidos, u.bloqueado_hasta,
                       u.ultimo_acceso, r.rol
                FROM usuarios u
                INNER JOIN roles r ON u.fk_rol = r.pk_rol
                WHERE u.pk_usuario = ?
                LIMIT 1";
        return self::consultarUno($sql, [$id]);
    }

    public static function buscarPorCorreo(string $correo): ?array
    {
        // Usa el SP buscar_usuario(p_correo) cuando ya esté creado en BD
        return self::consultarUno('CALL buscar_usuario(?)', [$correo]);
    }

    public static function listarRoles(): array
    {
        return self::consultar('SELECT pk_rol, rol FROM roles ORDER BY pk_rol ASC');
    }

    public static function correoExiste(string $correo, int $excluirId = 0): bool
    {
        $sql = "SELECT COUNT(*) AS existe
                FROM usuarios
                WHERE correo = ? AND pk_usuario <> ?";
        return self::existe($sql, [$correo, $excluirId]);
    }

    /** Usa insertar_usuario(p_fk_rol, p_nombres, p_apellido_paterno, p_apellido_materno, p_correo, p_password_hash, p_google_id) */
    public static function crear(array $d): void
    {
        $hash = password_hash((string)$d['password'], PASSWORD_BCRYPT);
        $apMaterno = ($d['apellido_materno'] ?? '') !== '' ? (string)$d['apellido_materno'] : null;

        self::ejecutar('CALL insertar_usuario(?, ?, ?, ?, ?, ?, ?)', [
            (int)$d['fk_rol'],
            (string)$d['nombres'],
            (string)$d['apellido_paterno'],
            $apMaterno,
            (string)$d['correo'],
            $hash,
            null,
        ]);

        // Si se creó con estatus distinto al default ('1'), sincronizarlo
        if (isset($d['estatus']) && (string)$d['estatus'] !== '1') {
            $u = self::buscarPorCorreo((string)$d['correo']);
            if ($u) {
                self::cambiarEstatus((int)$u['pk_usuario'], (string)$d['estatus']);
            }
        }
    }

    /** Usa editar_usuario(p_pk_usuario, p_fk_rol, p_nombres, p_apellido_paterno, p_apellido_materno, p_correo, p_estatus) */
    public static function actualizar(int $id, array $d): void
    {
        $apMaterno = ($d['apellido_materno'] ?? '') !== '' ? (string)$d['apellido_materno'] : null;

        self::ejecutar('CALL editar_usuario(?, ?, ?, ?, ?, ?, ?)', [
            $id,
            (int)$d['fk_rol'],
            (string)$d['nombres'],
            (string)$d['apellido_paterno'],
            $apMaterno,
            (string)$d['correo'],
            (string)$d['estatus'],
        ]);

        if (!empty($d['password'])) {
            self::actualizarPassword($id, (string)$d['password']);
        }
    }

    public static function actualizarDatosPropios(int $id, array $d): void
    {
        $apMaterno = ($d['apellido_materno'] ?? '') !== '' ? (string)$d['apellido_materno'] : null;
        $sql = "UPDATE usuarios
                SET nombres = ?, apellido_paterno = ?, apellido_materno = ?, correo = ?
                WHERE pk_usuario = ?";
        self::ejecutar($sql, [
            (string)$d['nombres'],
            (string)$d['apellido_paterno'],
            $apMaterno,
            (string)$d['correo'],
            $id,
        ]);
    }

    public static function actualizarPassword(int $id, string $passwordPlano): void
    {
        $hash = password_hash($passwordPlano, PASSWORD_BCRYPT);
        $sql = "UPDATE usuarios
                SET password_hash = ?, intentos_fallidos = 0, bloqueado_hasta = NULL
                WHERE pk_usuario = ?";
        self::ejecutar($sql, [$hash, $id]);
    }

    public static function cambiarEstatus(int $id, string $estatus): void
    {
        $sql = "UPDATE usuarios SET estatus = ? WHERE pk_usuario = ?";
        self::ejecutar($sql, [$estatus === '1' ? '1' : '0', $id]);
    }

    public static function desbloquear(int $id): void
    {
        $sql = "UPDATE usuarios
                SET intentos_fallidos = 0, bloqueado_hasta = NULL
                WHERE pk_usuario = ?";
        self::ejecutar($sql, [$id]);
    }
}