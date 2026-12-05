<?php
/**
 * Base de los modelos que hablan con la BD SOLO mediante procedimientos almacenados.
 *
 * - Nunca se arma SQL con datos del usuario: siempre "CALL nombre(?, ?, ...)" con bindValue.
 * - Cada parámetro se enlaza con su tipo (INT / NULL / STR), no como texto genérico.
 * - Los errores de PDO se lanzan como excepción; quien llama decide qué mostrar al usuario
 *   (el detalle técnico va al log, nunca a la pantalla).
 */

require_once __DIR__ . '/Conexion.php';

abstract class ModeloSP
{
    private static ?PDO $pdo = null;

    /** Una sola conexión por petición. */
    protected static function pdo(): PDO
    {
        return self::$pdo ??= (new Conexion())->conectar();
    }

    private static function llamar(string $sql, array $params): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        foreach (array_values($params) as $i => $valor) {
            $tipo = match (true) {
                is_int($valor)  => PDO::PARAM_INT,
                $valor === null => PDO::PARAM_NULL,
                default         => PDO::PARAM_STR,
            };
            $st->bindValue($i + 1, $valor, $tipo);
        }
        $st->execute();
        return $st;
    }

    /** CALL que devuelve filas (SELECT dentro del procedimiento). */
    protected static function consultar(string $sql, array $params = []): array
    {
        $st    = self::llamar($sql, $params);
        $filas = $st->fetchAll();
        $st->closeCursor(); // libera el CALL para poder hacer otro después
        return $filas;
    }

    /** CALL que devuelve una sola fila o null. */
    protected static function consultarUno(string $sql, array $params = []): ?array
    {
        return self::consultar($sql, $params)[0] ?? null;
    }

    /** CALL de un procedimiento "existe_*": devuelve true si COUNT(*) > 0. */
    protected static function existe(string $sql, array $params = []): bool
    {
        return (int) (self::consultarUno($sql, $params)['existe'] ?? 0) > 0;
    }

    /** CALL que no devuelve filas (INSERT / UPDATE dentro del procedimiento). */
    protected static function ejecutar(string $sql, array $params = []): void
    {
        self::llamar($sql, $params)->closeCursor();
    }
}
