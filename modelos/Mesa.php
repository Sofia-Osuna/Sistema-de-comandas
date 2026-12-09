<?php
/**
 * Modelo de mesas. TODO pasa por procedimientos almacenados (ver database/procedures.sql):
 *   insertar_mesa, editar_mesa, listar_mesas, obtener_mesa,
 *   listar_meseros, existe_mesero, existe_cod_mesa.
 */

require_once __DIR__ . '/ModeloSP.php';

class Mesa extends ModeloSP
{
    public const ESTADOS = ['libre', 'ocupada', 'esperando_cuenta'];

    /** Todas las mesas (incluye las fuera de servicio) con el nombre del mesero y los minutos de ocupación. */
    public static function listar(): array
    {
        return self::consultar('CALL listar_mesas()');
    }

    public static function obtener(int $id): ?array
    {
        return self::consultarUno('CALL obtener_mesa(?)', [$id]);
    }

    /** Usuarios activos con rol mesero (para el <select>). */
    public static function meseros(): array
    {
        return self::consultar('CALL listar_meseros()');
    }

    /** ¿Existe y está activo ese usuario con rol mesero? */
    public static function existeMesero(int $pkUsuario): bool
    {
        return self::existe('CALL existe_mesero(?)', [$pkUsuario]);
    }

    /** ¿Ya hay otra mesa con ese código? ($excluirId = la que se edita) */
    public static function existeCodigo(string $cod, int $excluirId = 0): bool
    {
        return self::existe('CALL existe_cod_mesa(?, ?)', [$cod, $excluirId]);
    }

    /** Inserta una mesa. Nace 'libre' y disponible (estatus '1' por defecto en la tabla). */
    public static function crear(string $cod, ?int $fkMesero): void
    {
        self::ejecutar('CALL insertar_mesa(?, ?, ?)', [$cod, $fkMesero, 'libre']);
    }

    /**
     * Edita código, mesero y estatus. El 'estado' (libre/ocupada/esperando_cuenta) NO se captura
     * en el formulario: se vuelve a leer de la BD para que editar_mesa no lo pise con un valor viejo.
     * Devuelve false si la mesa no existe.
     */
    public static function actualizar(int $id, string $cod, ?int $fkMesero, string $estatus): bool
    {
        $actual = self::obtener($id);
        if ($actual === null) {
            return false;
        }
        self::ejecutar('CALL editar_mesa(?, ?, ?, ?, ?)', [$id, $cod, $fkMesero, (string) $actual['estado'], $estatus]);
        return true;
    }

    public static function cambiarEstado(int $id, string $nuevoEstado): bool
    {
        if (!in_array($nuevoEstado, self::ESTADOS, true)) {
            return false;
        }
        $actual = self::obtener($id);
        if ($actual === null || (string) ($actual['estatus'] ?? '') !== '1') {
            return false;
        }
        $fkMesero = isset($actual['fk_mesero']) && $actual['fk_mesero'] !== null ? (int) $actual['fk_mesero'] : null;
        self::ejecutar('CALL editar_mesa(?, ?, ?, ?, ?)', [
            $id,
            (string) $actual['cod_mesa'],
            $fkMesero,
            $nuevoEstado,
            (string) $actual['estatus'],
        ]);
        return true;
    }
}
