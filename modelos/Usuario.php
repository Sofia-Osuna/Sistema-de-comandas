<?php
require_once __DIR__ . '/ModeloSP.php';

class Usuario extends ModeloSP
{
    public static function listar(): array
    {
        return self::consultar('CALL listar_usuarios()');
    }

    public static function obtenerPorId(int $id): ?array
    {
        return self::consultarUno('CALL obtener_usuario_por_id(?)', [$id]);
    }

    public static function buscarPorCorreo(string $correo): ?array
    {
        return self::consultarUno('CALL buscar_usuario(?)', [$correo]);
    }

    public static function listarRoles(): array
    {
        return self::consultar('CALL listar_roles()');
    }

    public static function correoExiste(string $correo, int $excluirId = 0): bool
    {
        return self::existe('CALL existe_usuario_correo(?, ?)', [$correo, $excluirId]);
    }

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

        if (isset($d['estatus']) && (string)$d['estatus'] !== '1') {
            $u = self::buscarPorCorreo((string)$d['correo']);
            if ($u) {
                self::cambiarEstatus((int)$u['pk_usuario'], (string)$d['estatus']);
            }
        }
    }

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

        self::ejecutar('CALL actualizar_perfil_usuario(?, ?, ?, ?, ?)', [
            $id,
            (string)$d['nombres'],
            (string)$d['apellido_paterno'],
            $apMaterno,
            (string)$d['correo'],
        ]);
    }

    public static function actualizarPassword(int $id, string $passwordPlano): void
    {
        $hash = password_hash($passwordPlano, PASSWORD_BCRYPT);
        self::ejecutar('CALL actualizar_password_usuario(?, ?)', [$id, $hash]);
    }

    public static function cambiarEstatus(int $id, string $estatus): void
    {
        self::ejecutar('CALL cambiar_estatus_usuario(?, ?)', [$id, $estatus === '1' ? '1' : '0']);
    }

    public static function desbloquear(int $id): void
    {
        self::ejecutar('CALL desbloquear_usuario(?)', [$id]);
    }
}