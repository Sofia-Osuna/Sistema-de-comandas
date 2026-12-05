<?php
// modelos/Categoria.php
// Toda la lógica de la tabla categorias (PDO). Las páginas y acciones no escriben SQL.
// Usa los procedimientos insertar_categoria y editar_categoria (database/procedures.sql).

class Categoria
{
    public const LONGITUD_MIN = 2;
    public const LONGITUD_MAX = 30;   // categorias.categoria es VARCHAR(30)

    private PDO $conn;

    public function __construct(PDO $conn)
    {
        $this->conn = $conn;
    }

    /** Lista para la tabla: id, categoria y cuántos productos tiene cada una. */
    public function listar(): array
    {
        $sql = "SELECT c.pk_categoria AS id,
                       c.categoria,
                       COUNT(p.pk_producto) AS productos
                FROM categorias c
                LEFT JOIN productos p ON p.fk_categoria = c.pk_categoria
                GROUP BY c.pk_categoria, c.categoria
                ORDER BY c.categoria ASC";

        $filas = $this->conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($filas as &$f) {
            $f['id']        = (int) $f['id'];
            $f['productos'] = (int) $f['productos'];
        }
        return $filas;
    }

    /** Una categoría por id (para el formulario de edición). */
    public function obtener(int $id): ?array
    {
        $stmt = $this->conn->prepare(
            "SELECT pk_categoria AS id, categoria FROM categorias WHERE pk_categoria = :id"
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        return $fila ?: null;
    }

    /** Limpia y valida el nombre. Devuelve [nombre_limpio, error]. */
    public function validarNombre(string $nombre): array
    {
        // quita espacios al inicio/final y colapsa espacios repetidos
        $nombre = trim((string) preg_replace('/\s+/u', ' ', $nombre));

        if ($nombre === '') {
            return [null, 'Escribe el nombre de la categoría.'];
        }

        $largo = mb_strlen($nombre, 'UTF-8');
        if ($largo < self::LONGITUD_MIN || $largo > self::LONGITUD_MAX) {
            return [null, 'El nombre debe tener entre ' . self::LONGITUD_MIN . ' y ' . self::LONGITUD_MAX . ' caracteres.'];
        }

        // letras (con acentos), números, espacios y . - & /
        if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} .\-&\/]*$/u', $nombre)) {
            return [null, 'El nombre contiene caracteres no permitidos.'];
        }

        return [$nombre, null];
    }

    public function crear(string $nombre, int $idUsuario, string $ip): array
    {
        [$nombre, $error] = $this->validarNombre($nombre);
        if ($error !== null) {
            return ['ok' => false, 'mensaje' => $error];
        }

        try {
            $this->conn->beginTransaction();

            $stmt = $this->conn->prepare("CALL insertar_categoria(:categoria)");
            $stmt->bindValue(':categoria', $nombre, PDO::PARAM_STR);
            $stmt->execute();
            $stmt->closeCursor();

            $this->registrarBitacora($idUsuario, 'categoria_crear', "Alta de categoría: $nombre", $ip);

            $this->conn->commit();
            return ['ok' => true, 'mensaje' => "Categoría \"$nombre\" creada correctamente."];
        } catch (PDOException $e) {
            return $this->manejarError($e);
        }
    }

    public function actualizar(int $id, string $nombre, int $idUsuario, string $ip): array
    {
        [$nombre, $error] = $this->validarNombre($nombre);
        if ($error !== null) {
            return ['ok' => false, 'mensaje' => $error];
        }
        if ($this->obtener($id) === null) {
            return ['ok' => false, 'mensaje' => 'La categoría que intentas editar no existe.'];
        }

        try {
            $this->conn->beginTransaction();

            $stmt = $this->conn->prepare("CALL editar_categoria(:id, :categoria)");
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->bindValue(':categoria', $nombre, PDO::PARAM_STR);
            $stmt->execute();
            $stmt->closeCursor();

            $this->registrarBitacora($idUsuario, 'categoria_editar', "Edición de categoría id $id -> $nombre", $ip);

            $this->conn->commit();
            return ['ok' => true, 'mensaje' => "Categoría \"$nombre\" actualizada correctamente."];
        } catch (PDOException $e) {
            return $this->manejarError($e);
        }
    }


    /** Cuántos productos (activos o dados de baja) usan esta categoría. */
    public function contarProductos(int $id): int
    {
        $stmt = $this->conn->prepare("SELECT COUNT(*) FROM productos WHERE fk_categoria = :id");
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        $total = (int) $stmt->fetchColumn();
        $stmt->closeCursor();

        return $total;
    }

    /**
     * Elimina la categoría (DELETE real, la tabla no tiene baja lógica).
     * productos.fk_categoria no tiene ON DELETE, así que MySQL RECHAZA el borrado
     * si queda algún producto (incluidos los dados de baja, estatus '0').
     */
    public function eliminar(int $id, int $idUsuario, string $ip): array
    {
        $actual = $this->obtener($id);
        if ($actual === null) {
            return ['ok' => false, 'mensaje' => 'La categoría no existe o ya fue eliminada.'];
        }

        // Aviso amable antes de que lo detenga la llave foránea
        $productos = $this->contarProductos($id);
        if ($productos > 0) {
            return [
                'ok' => false,
                'mensaje' => "No se puede eliminar \"{$actual['categoria']}\": tiene $productos "
                           . ($productos === 1 ? 'producto asignado' : 'productos asignados')
                           . '. Reasígnalos a otra categoría primero.',
            ];
        }

        try {
            $this->conn->beginTransaction();

            $stmt = $this->conn->prepare("DELETE FROM categorias WHERE pk_categoria = :id");
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();

            if ($stmt->rowCount() === 0) {          // otra persona la borró justo antes
                $this->conn->rollBack();
                return ['ok' => false, 'mensaje' => 'La categoría no existe o ya fue eliminada.'];
            }

            $this->registrarBitacora($idUsuario, 'categoria_eliminar', "Baja de categoría: {$actual['categoria']} (id $id)", $ip);

            $this->conn->commit();
            return ['ok' => true, 'mensaje' => "Categoría \"{$actual['categoria']}\" eliminada correctamente."];
        } catch (PDOException $e) {
            return $this->manejarError($e);
        }
    }

    // ---------------------------------------------------------------

    private function registrarBitacora(int $idUsuario, string $accion, string $detalle, string $ip): void
    {
        $stmt = $this->conn->prepare(
            "INSERT INTO bitacora (fk_usuario, accion, detalle, ip, fecha, hora)
             VALUES (:usuario, :accion, :detalle, :ip, CURDATE(), CURTIME())"
        );
        $stmt->bindValue(':usuario', $idUsuario, PDO::PARAM_INT);
        $stmt->bindValue(':accion', $accion, PDO::PARAM_STR);
        $stmt->bindValue(':detalle', $detalle, PDO::PARAM_STR);
        $stmt->bindValue(':ip', $ip, PDO::PARAM_STR);
        $stmt->execute();
    }

    private function manejarError(PDOException $e): array
    {
        if ($this->conn->inTransaction()) {
            $this->conn->rollBack();
        }

        // 1062 = entrada duplicada (UNIQUE de categoria)
        if (isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1062) {
            return ['ok' => false, 'mensaje' => 'Ya existe una categoría con ese nombre.'];
        }

        // 1451 = no se puede borrar: otra tabla (productos) todavía la usa
        if (isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1451) {
            return ['ok' => false, 'mensaje' => 'No se puede eliminar la categoría porque tiene productos asignados.'];
        }

        // el detalle técnico va al log del servidor, no al usuario
        error_log('[Categoria] ' . $e->getMessage());
        return ['ok' => false, 'mensaje' => 'Ocurrió un error inesperado. Intenta de nuevo.'];
    }
}
