<?php
/**
 * Modelo de productos. TODO pasa por procedimientos almacenados (ver database/procedures.sql):
 *   insertar_producto, editar_producto, listar_productos, obtener_producto,
 *   listar_categorias, existe_categoria, existe_producto_nombre.
 *
 * La "baja" de un producto es lógica: estatus = '0' (las ventas lo siguen referenciando).
 */

require_once __DIR__ . '/ModeloSP.php';

class Producto extends ModeloSP
{
    /** Productos activos para la pantalla de menú (el más reciente primero). */
    public static function listar(): array
    {
        return self::consultar('CALL listar_productos()');
    }

    /** Un producto activo por id, o null si no existe / está dado de baja. */
    public static function obtener(int $id): ?array
    {
        return self::consultarUno('CALL obtener_producto(?)', [$id]);
    }

    /** Categorías para el <select> del formulario y los filtros del menú. */
    public static function categorias(): array
    {
        return self::consultar('CALL listar_categorias()');
    }

    public static function existeCategoria(int $pk): bool
    {
        return self::existe('CALL existe_categoria(?)', [$pk]);
    }

    /** ¿Ya hay un producto activo con ese nombre en esa categoría? ($excluirId = el que se edita) */
    public static function existeNombre(string $nombre, int $fkCategoria, int $excluirId = 0): bool
    {
        return self::existe('CALL existe_producto_nombre(?, ?, ?)', [$nombre, $fkCategoria, $excluirId]);
    }

    /** Inserta un producto. $d: producto, fk_categoria, descripcion, precio, imagen, stock, estado */
    public static function crear(array $d): void
    {
        self::ejecutar('CALL insertar_producto(?, ?, ?, ?, ?, ?, ?)', [
            (int) $d['fk_categoria'],
            (string) $d['producto'],
            $d['descripcion'],            // string o null
            (string) $d['precio'],        // DECIMAL como texto "12.50" (sin errores de redondeo de float)
            $d['imagen'],                 // string o null
            (int) $d['stock'],
            (string) $d['estado'],
        ]);
    }

    /** Actualiza un producto activo. Devuelve true si el producto existe (aunque no cambie ningún dato). */
    public static function actualizar(int $id, array $d): bool
    {
        if (self::obtener($id) === null) {
            return false;
        }
        self::ejecutar('CALL editar_producto(?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $id,
            (int) $d['fk_categoria'],
            (string) $d['producto'],
            $d['descripcion'],
            (string) $d['precio'],
            $d['imagen'],
            (int) $d['stock'],
            (string) $d['estado'],
            '1',                          // solo se editan productos activos; la baja es otra acción
        ]);
        return true;
    }
}
