<?php
// modelos/Pedido.php
// Toda la lógica de pedidos (tablas pedidos y detalles_pedido) con PDO.
// Usa los procedimientos que ya existen: insertar_pedido y editar_pedido.
// Los renglones (detalles_pedido) y el estado de la mesa usan consultas normales.
//
// Estados en la BD:
//   pedidos.estado          -> abierto | pagado | cancelado
//   detalles_pedido.estatus -> pendiente | preparando | listo | entregado | cancelado
// La pantalla de pedidos muestra UN estado por pedido (pendiente, preparando, listo,
// entregado, cancelado); ese estado se calcula a partir de los renglones (ver estadoVisible()).

class Pedido
{
    public const MAX_RENGLONES = 50;
    public const MAX_CANTIDAD  = 99;
    public const MAX_NOTAS     = 150;   // detalles_pedido.notas VARCHAR(150)
    public const MAX_MOTIVO    = 150;   // pedidos.motivo_cancelacion VARCHAR(150)

    /** Motivos que ofrece el modal de cancelación (el servidor no acepta otros). */
    public const MOTIVOS = [
        'Cliente se retiró antes de tiempo',
        'Error de captura del mesero',
        'Sin insumos en cocina o barra',
        'Otro motivo',
    ];

    private PDO $conn;

    public function __construct(PDO $conn)
    {
        $this->conn = $conn;
    }

    // =================================================================
    // CONSULTAS
    // =================================================================

    /**
     * Pedidos para la tabla del monitor: los de hoy + todos los que siguen abiertos
     * (aunque sean de otro día). Ya viene con la forma que usa el JavaScript de pedidos.php.
     *
     * @param int|null $idUsuarioPropio si es mesero, solo él puede editar/cancelar sus pedidos
     * @param string   $rol             rol de la sesión (admin | mesero | cocina | cajero)
     */
    public function listarParaTabla(string $rol, int $idUsuario): array
    {
        $sql = "SELECT p.pk_pedido, p.cod_pedido, p.fk_mesa, m.cod_mesa, p.fk_usuario,
                       CONCAT(u.nombres, ' ', u.apellido_paterno) AS mesero,
                       p.estado, p.motivo_cancelacion,
                       UNIX_TIMESTAMP(p.fecha_hora) * 1000 AS creado,
                       (SELECT UNIX_TIMESTAMP(TIMESTAMP(v.fecha, v.hora)) * 1000
                          FROM ventas v WHERE v.fk_pedido = p.pk_pedido
                          ORDER BY v.pk_venta DESC LIMIT 1) AS fin
                FROM pedidos p
                JOIN mesas    m ON m.pk_mesa    = p.fk_mesa
                JOIN usuarios u ON u.pk_usuario = p.fk_usuario
                WHERE DATE(p.fecha_hora) = CURDATE() OR p.estado = 'abierto'
                ORDER BY p.fecha_hora DESC, p.pk_pedido DESC";
        $pedidos = $this->conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        $renglones = $this->renglonesDe(array_map(fn($p) => (int) $p['pk_pedido'], $pedidos));

        $salida = [];
        foreach ($pedidos as $p) {
            $id    = (int) $p['pk_pedido'];
            $lineas = $renglones[$id] ?? [];

            $notas = [];
            foreach ($lineas as $l) {
                if ($l['notas'] !== null && $l['notas'] !== '') {
                    $notas[] = $l['producto'] . ': ' . $l['notas'];
                }
            }

            $esAbierto = $p['estado'] === 'abierto';
            $esDeLaPersona = (int) $p['fk_usuario'] === $idUsuario;
            $puedeGestionar = $esAbierto && ($rol === 'admin' || ($rol === 'mesero' && $esDeLaPersona));
            $estadoVisible  = $this->estadoVisible($p['estado'], $lineas);
            // Avanzar la preparación: solo Cocina y Admin, y solo si el pedido sigue abierto
            // y su estado visible es pendiente, preparando o listo.
            $puedeAvanzar   = $esAbierto && in_array($rol, ['cocina', 'admin'], true)
                && in_array($estadoVisible, ['pendiente', 'preparando', 'listo'], true);

            $salida[] = [
                'pk'      => $id,
                'id'      => $p['cod_pedido'],
                'mesaId'  => (int) $p['fk_mesa'],
                'mesa'    => $p['cod_mesa'],
                'mesero'  => $p['mesero'],
                'estado'  => $estadoVisible,
                'creado'  => (int) $p['creado'],
                'fin'     => $p['fin'] !== null ? (int) $p['fin'] : null,
                'items'   => array_map(fn($l) => [
                    'nombre' => $l['producto'],
                    'cant'   => (int) $l['cantidad'],
                    'precio' => (float) $l['precio_unitario'],
                ], $lineas),
                'notas'   => implode(' · ', $notas),
                'motivo'  => (string) ($p['motivo_cancelacion'] ?? ''),
                'obs'     => '',
                'puedeEditar'   => $puedeGestionar,
                'puedeCancelar' => $puedeGestionar,
                'puedeAvanzar'  => $puedeAvanzar,
            ];
        }
        return $salida;
    }

    /** Un pedido con sus renglones (para el formulario de edición). */
    public function obtener(int $id): ?array
    {
        $stmt = $this->conn->prepare(
            "SELECT p.pk_pedido, p.cod_pedido, p.fk_mesa, p.fk_usuario, p.estado
             FROM pedidos p WHERE p.pk_pedido = :id"
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        if (!$fila) {
            return null;
        }
        $fila['renglones'] = $this->renglonesDe([$id])[$id] ?? [];
        return $fila;
    }

    /** Código que tendrá el siguiente pedido (solo informativo; el real se asigna al guardar). */
    public function siguienteCodigo(): string
    {
        $n = (int) $this->conn->query("SELECT COALESCE(MAX(pk_pedido), 0) + 1 FROM pedidos")->fetchColumn();
        return self::codigoDe($n);
    }

    /** Mesas con su estado, para el select del formulario. */
    public function listarMesas(): array
    {
        return $this->conn->query(
            "SELECT pk_mesa AS id, cod_mesa AS cod, estado, estatus FROM mesas ORDER BY cod_mesa"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Usuarios activos con rol mesero. */
    public function listarMeseros(): array
    {
        return $this->conn->query(
            "SELECT u.pk_usuario AS id, CONCAT(u.nombres, ' ', u.apellido_paterno) AS nombre
             FROM usuarios u JOIN roles r ON r.pk_rol = u.fk_rol
             WHERE r.rol = 'mesero' AND u.estatus = '1'
             ORDER BY u.nombres, u.apellido_paterno"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Nombre de un usuario cualquiera (por si el mesero del pedido ya no está activo). */
    public function nombreUsuario(int $id): ?string
    {
        $stmt = $this->conn->prepare(
            "SELECT CONCAT(nombres, ' ', apellido_paterno) FROM usuarios WHERE pk_usuario = :id"
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        $n = $stmt->fetchColumn();
        $stmt->closeCursor();
        return $n === false ? null : (string) $n;
    }

    /** Productos activos del menú (los 'agotado' se muestran pero no se pueden agregar). */
    public function listarProductos(): array
    {
        $filas = $this->conn->query(
            "SELECT p.pk_producto AS id, p.producto AS nombre, c.categoria, p.precio, p.estado
             FROM productos p JOIN categorias c ON c.pk_categoria = p.fk_categoria
             WHERE p.estatus = '1'
             ORDER BY c.categoria, p.producto"
        )->fetchAll(PDO::FETCH_ASSOC);

        foreach ($filas as &$f) {
            $f['id']     = (int) $f['id'];
            $f['precio'] = (float) $f['precio'];
        }
        return $filas;
    }

    // =================================================================
    // CREAR
    // =================================================================

    /**
     * @param array $datos ['fk_mesa' => int, 'fk_usuario' => int, 'detalles' => [['fk_producto','cantidad','notas'], ...]]
     */
    public function crear(array $datos, int $idSesion, string $ip): array
    {
        [$mesa, $mesero, $lineas, $error] = $this->validarDatos($datos);
        if ($error !== null) {
            return ['ok' => false, 'mensaje' => $error];
        }

        try {
            $this->conn->beginTransaction();

            $this->exigirMesaDisponible($mesa);
            $this->exigirMesero($mesero);

            // 1) Pedido con código temporal único; se reemplaza enseguida por PED-001, PED-002...
            $temporal = 'T' . substr(bin2hex(random_bytes(5)), 0, 9);
            $stmt = $this->conn->prepare("CALL insertar_pedido(:cod, :mesa, :usuario, 'abierto', NULL)");
            $stmt->bindValue(':cod', $temporal, PDO::PARAM_STR);
            $stmt->bindValue(':mesa', $mesa, PDO::PARAM_INT);
            $stmt->bindValue(':usuario', $mesero, PDO::PARAM_INT);
            $stmt->execute();
            $stmt->closeCursor();

            $stmt = $this->conn->prepare("SELECT pk_pedido FROM pedidos WHERE cod_pedido = :cod");
            $stmt->bindValue(':cod', $temporal, PDO::PARAM_STR);
            $stmt->execute();
            $idPedido = (int) $stmt->fetchColumn();
            $stmt->closeCursor();

            $codigo = self::codigoDe($idPedido);
            $this->llamarEditarPedido($idPedido, $codigo, $mesa, $mesero, 'abierto', null);

            // 2) Renglones: el precio SIEMPRE se toma de la BD
            foreach ($lineas as $l) {
                $prod = $this->productoParaPedir($l['fk_producto']);
                $this->insertarRenglon($idPedido, $l['fk_producto'], $l['cantidad'], $prod['precio'], $l['notas']);
            }

            // 3) La mesa pasa a ocupada si estaba libre
            $this->conn->prepare("UPDATE mesas SET estado = 'ocupada' WHERE pk_mesa = ? AND estado = 'libre'")
                       ->execute([$mesa]);

            $this->registrarBitacora($idSesion, 'pedido_crear', "Alta: $codigo (id $idPedido), mesa id $mesa, " . count($lineas) . ' renglón(es)', $ip);

            $this->conn->commit();
            return ['ok' => true, 'mensaje' => "Pedido $codigo enviado a cocina.", 'id' => $idPedido];
        } catch (RuntimeException $e) {          // regla de negocio (mensaje seguro para el usuario)
            $this->deshacer();
            return ['ok' => false, 'mensaje' => $e->getMessage()];
        } catch (PDOException $e) {
            return $this->manejarError($e);
        }
    }

    // =================================================================
    // EDITAR
    // =================================================================

    /**
     * Edita un pedido ABIERTO: mesa, mesero y renglones.
     * Los renglones que cocina ya empezó (preparando/listo/entregado) NO se tocan;
     * los renglones 'pendiente' se reemplazan por los que llegan en $datos['detalles'].
     */
    public function actualizar(int $id, array $datos, int $idSesion, string $rolSesion, string $ip): array
    {
        [$mesa, $mesero, $lineas, $error] = $this->validarDatos($datos, true);
        if ($error !== null) {
            return ['ok' => false, 'mensaje' => $error];
        }

        try {
            $this->conn->beginTransaction();

            $stmt = $this->conn->prepare("SELECT * FROM pedidos WHERE pk_pedido = :id FOR UPDATE");
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();
            $pedido = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            if (!$pedido) {
                throw new RuntimeException('El pedido que intentas editar no existe.');
            }
            if ($pedido['estado'] !== 'abierto') {
                throw new RuntimeException('Solo se pueden editar pedidos abiertos.');
            }
            if ($rolSesion === 'mesero' && (int) $pedido['fk_usuario'] !== $idSesion) {
                throw new RuntimeException('Solo puedes editar tus propios pedidos.');
            }
            if ($rolSesion === 'mesero') {
                $mesero = (int) $pedido['fk_usuario'];   // un mesero no reasigna pedidos
            }

            $mesaAnterior = (int) $pedido['fk_mesa'];
            if ($mesa !== $mesaAnterior) {
                $this->exigirMesaDisponible($mesa);
            }
            if ($mesero !== (int) $pedido['fk_usuario']) {
                $this->exigirMesero($mesero);
            }

            // Renglones actuales
            $actuales = $this->renglonesDe([$id])[$id] ?? [];
            $pendientes = [];       // fk_producto => precio_unitario original
            $hayBloqueados = false;
            foreach ($actuales as $r) {
                if ($r['estatus'] === 'pendiente') {
                    $pendientes[(int) $r['fk_producto']] ??= (float) $r['precio_unitario'];
                } elseif ($r['estatus'] !== 'cancelado') {
                    $hayBloqueados = true;
                }
            }
            if (!$lineas && !$hayBloqueados) {
                throw new RuntimeException('Agrega al menos un producto.');
            }

            // Reemplazar solo los pendientes
            $this->conn->prepare("DELETE FROM detalles_pedido WHERE fk_pedido = ? AND estatus = 'pendiente'")
                       ->execute([$id]);

            foreach ($lineas as $l) {
                if (isset($pendientes[$l['fk_producto']])) {
                    $precio = $pendientes[$l['fk_producto']];          // ya estaba pedido: conserva su precio
                } else {
                    $precio = $this->productoParaPedir($l['fk_producto'])['precio'];   // nuevo: valida y toma precio actual
                }
                $this->insertarRenglon($id, $l['fk_producto'], $l['cantidad'], $precio, $l['notas']);
            }

            // Encabezado (procedimiento existente)
            $this->llamarEditarPedido($id, $pedido['cod_pedido'], $mesa, $mesero, 'abierto', null);

            // Cambio de mesa: la nueva se ocupa y la anterior se libera si ya no tiene pedidos abiertos
            if ($mesa !== $mesaAnterior) {
                $this->conn->prepare("UPDATE mesas SET estado = 'ocupada' WHERE pk_mesa = ? AND estado = 'libre'")
                           ->execute([$mesa]);
                $this->liberarMesaSiCorresponde($mesaAnterior);
            }

            $this->registrarBitacora($idSesion, 'pedido_editar', "Edición: {$pedido['cod_pedido']} (id $id), mesa id $mesa", $ip);

            $this->conn->commit();
            return ['ok' => true, 'mensaje' => "Pedido {$pedido['cod_pedido']} actualizado correctamente.", 'id' => $id];
        } catch (RuntimeException $e) {
            $this->deshacer();
            return ['ok' => false, 'mensaje' => $e->getMessage()];
        } catch (PDOException $e) {
            return $this->manejarError($e);
        }
    }

    // =================================================================
    // CANCELAR (el "eliminar" de esta pantalla es un cambio de estado, no un DELETE)
    // =================================================================

    public function cancelar(int $id, string $motivo, string $obs, int $idSesion, string $rolSesion, string $ip): array
    {
        $motivo = trim($motivo);
        if (!in_array($motivo, self::MOTIVOS, true)) {
            return ['ok' => false, 'mensaje' => 'Selecciona un motivo de cancelación válido.'];
        }
        $obs = trim((string) preg_replace('/\s+/u', ' ', $obs));
        $texto = $obs !== '' ? "$motivo — $obs" : $motivo;
        $texto = mb_substr($texto, 0, self::MAX_MOTIVO, 'UTF-8');

        try {
            $this->conn->beginTransaction();

            $stmt = $this->conn->prepare("SELECT * FROM pedidos WHERE pk_pedido = :id FOR UPDATE");
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();
            $pedido = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            if (!$pedido) {
                throw new RuntimeException('El pedido no existe.');
            }
            if ($pedido['estado'] !== 'abierto') {
                throw new RuntimeException('Solo se pueden cancelar pedidos abiertos.');
            }
            if ($rolSesion === 'mesero' && (int) $pedido['fk_usuario'] !== $idSesion) {
                throw new RuntimeException('Solo puedes cancelar tus propios pedidos.');
            }

            $this->llamarEditarPedido(
                $id, $pedido['cod_pedido'], (int) $pedido['fk_mesa'], (int) $pedido['fk_usuario'], 'cancelado', $texto
            );
            $this->conn->prepare("UPDATE detalles_pedido SET estatus = 'cancelado' WHERE fk_pedido = ? AND estatus <> 'entregado'")
                       ->execute([$id]);
            $this->liberarMesaSiCorresponde((int) $pedido['fk_mesa']);

            $this->registrarBitacora($idSesion, 'pedido_cancelar', "Cancelación: {$pedido['cod_pedido']} (id $id). Motivo: $texto", $ip);

            $this->conn->commit();
            return ['ok' => true, 'mensaje' => "Pedido {$pedido['cod_pedido']} cancelado y registrado en la bitácora."];
        } catch (RuntimeException $e) {
            $this->deshacer();
            return ['ok' => false, 'mensaje' => $e->getMessage()];
        } catch (PDOException $e) {
            return $this->manejarError($e);
        }
    }


    // =================================================================
    // AVANZAR PREPARACIÓN (Cocina / Admin)
    // =================================================================

    /**
     * Avanza UN paso el renglón más atrasado del pedido:
     * pendiente -> preparando -> listo -> entregado.
     * El estado visible del pedido es el renglón más atrasado, así que al avanzar
     * ese renglón el pedido avanza en el monitor. No toca pedidos cerrados ni
     * cancelados, y nunca retrocede. Solo Cocina y Admin (el endpoint también lo valida).
     */
    public function avanzarEstado(int $id, int $idSesion, string $rolSesion, string $ip): array
    {
        if (!in_array($rolSesion, ['cocina', 'admin'], true)) {
            return ['ok' => false, 'mensaje' => 'No tienes permiso para avanzar pedidos.'];
        }

        try {
            $this->conn->beginTransaction();

            $stmt = $this->conn->prepare("SELECT * FROM pedidos WHERE pk_pedido = :id FOR UPDATE");
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();
            $pedido = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            if (!$pedido) {
                throw new RuntimeException('El pedido no existe.');
            }
            if ($pedido['estado'] !== 'abierto') {
                throw new RuntimeException('Solo se pueden avanzar pedidos abiertos.');
            }

            // El renglón más atrasado (pendiente antes que preparando, etc.).
            $stmt = $this->conn->prepare(
                "SELECT pk_detalle_pedido, estatus FROM detalles_pedido
                 WHERE fk_pedido = :id AND estatus IN ('pendiente', 'preparando', 'listo')
                 ORDER BY FIELD(estatus, 'pendiente', 'preparando', 'listo'), pk_detalle_pedido
                 LIMIT 1 FOR UPDATE"
            );
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();
            $renglon = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            if (!$renglon) {
                throw new RuntimeException('El pedido ya está entregado.');
            }

            $siguiente = ['pendiente' => 'preparando', 'preparando' => 'listo', 'listo' => 'entregado'][$renglon['estatus']];
            $this->conn->prepare("UPDATE detalles_pedido SET estatus = ? WHERE pk_detalle_pedido = ?")
                       ->execute([$siguiente, (int) $renglon['pk_detalle_pedido']]);

            $this->registrarBitacora($idSesion, 'pedido_avanzar', "Avance: {$pedido['cod_pedido']} (id $id), renglón {$renglon['pk_detalle_pedido']}: {$renglon['estatus']} -> $siguiente", $ip);

            $this->conn->commit();
            return ['ok' => true, 'mensaje' => "Pedido {$pedido['cod_pedido']} avanzó a $siguiente.", 'id' => $id];
        } catch (RuntimeException $e) {
            $this->deshacer();
            return ['ok' => false, 'mensaje' => $e->getMessage()];
        } catch (PDOException $e) {
            return $this->manejarError($e);
        }
    }

    // =================================================================
    // PRIVADOS
    // =================================================================

    public static function codigoDe(int $id): string
    {
        return 'PED-' . str_pad((string) $id, 3, '0', STR_PAD_LEFT);   // máx. 10 caracteres
    }

    /**
     * Estado que se muestra en la tabla. pagado -> entregado; cancelado -> cancelado;
     * abierto -> el renglón más atrasado (pendiente < preparando < listo < entregado).
     */
    private function estadoVisible(string $estadoPedido, array $lineas): string
    {
        if ($estadoPedido === 'cancelado') {
            return 'cancelado';
        }
        if ($estadoPedido === 'pagado') {
            return 'entregado';
        }
        $estatus = array_column(array_filter($lineas, fn($l) => $l['estatus'] !== 'cancelado'), 'estatus');
        foreach (['pendiente', 'preparando', 'listo'] as $e) {
            if (in_array($e, $estatus, true)) {
                return $e;
            }
        }
        return $estatus ? 'entregado' : 'pendiente';
    }

    /** Renglones de varios pedidos: [id_pedido => [renglon, ...]] */
    private function renglonesDe(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->conn->prepare(
            "SELECT d.pk_detalle_pedido, d.fk_pedido, d.fk_producto, pr.producto, d.cantidad,
                    d.precio_unitario, d.notas, d.estatus
             FROM detalles_pedido d JOIN productos pr ON pr.pk_producto = d.fk_producto
             WHERE d.fk_pedido IN ($marcas)
             ORDER BY d.pk_detalle_pedido"
        );
        $stmt->execute(array_values($ids));

        $res = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $res[(int) $r['fk_pedido']][] = $r;
        }
        return $res;
    }

    /**
     * Valida y limpia lo que llega del formulario.
     * Devuelve [mesa, mesero, lineas, error]. Los productos repetidos se juntan en un renglón.
     */
    private function validarDatos(array $datos, bool $esEdicion = false): array
    {
        $mesa   = filter_var($datos['fk_mesa'] ?? null, FILTER_VALIDATE_INT);
        $mesero = filter_var($datos['fk_usuario'] ?? null, FILTER_VALIDATE_INT);
        if (!$mesa || $mesa < 1) {
            return [0, 0, [], 'Selecciona la mesa.'];
        }
        if (!$mesero || $mesero < 1) {
            return [0, 0, [], 'Selecciona quién toma el pedido.'];
        }

        $crudas = $datos['detalles'] ?? [];
        if (!is_array($crudas)) {
            return [0, 0, [], 'Los productos del pedido no son válidos.'];
        }
        if (count($crudas) > self::MAX_RENGLONES) {
            return [0, 0, [], 'El pedido tiene demasiados productos.'];
        }

        $lineas = [];
        foreach ($crudas as $c) {
            if (!is_array($c)) {
                return [0, 0, [], 'Los productos del pedido no son válidos.'];
            }
            $prod = filter_var($c['fk_producto'] ?? null, FILTER_VALIDATE_INT);
            $cant = filter_var($c['cantidad'] ?? null, FILTER_VALIDATE_INT);
            if (!$prod || $prod < 1 || !$cant || $cant < 1 || $cant > self::MAX_CANTIDAD) {
                return [0, 0, [], 'Cantidad no válida (de 1 a ' . self::MAX_CANTIDAD . ').'];
            }
            $notas = is_string($c['notas'] ?? null) ? $c['notas'] : '';
            $notas = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $notas));
            if (mb_strlen($notas, 'UTF-8') > self::MAX_NOTAS) {
                return [0, 0, [], 'Las notas no pueden pasar de ' . self::MAX_NOTAS . ' caracteres.'];
            }

            if (isset($lineas[$prod])) {
                $lineas[$prod]['cantidad'] += $cant;
                if ($lineas[$prod]['notas'] === '') {
                    $lineas[$prod]['notas'] = $notas;
                }
                if ($lineas[$prod]['cantidad'] > self::MAX_CANTIDAD) {
                    return [0, 0, [], 'Cantidad no válida (de 1 a ' . self::MAX_CANTIDAD . ').'];
                }
            } else {
                $lineas[$prod] = ['fk_producto' => $prod, 'cantidad' => $cant, 'notas' => $notas];
            }
        }

        if (!$lineas && !$esEdicion) {
            return [0, 0, [], 'Agrega al menos un producto.'];
        }
        return [$mesa, $mesero, array_values($lineas), null];
    }

    /** La mesa debe existir, estar en servicio y en estado libre u ocupada. Bloquea la fila. */
    private function exigirMesaDisponible(int $idMesa): void
    {
        $stmt = $this->conn->prepare("SELECT cod_mesa, estado, estatus FROM mesas WHERE pk_mesa = :id FOR UPDATE");
        $stmt->bindValue(':id', $idMesa, PDO::PARAM_INT);
        $stmt->execute();
        $m = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        if (!$m) {
            throw new RuntimeException('La mesa seleccionada no existe.');
        }
        if ($m['estatus'] !== '1') {
            throw new RuntimeException("La mesa {$m['cod_mesa']} está fuera de servicio.");
        }
        if (!in_array($m['estado'], ['libre', 'ocupada'], true)) {
            throw new RuntimeException("La mesa {$m['cod_mesa']} no puede recibir pedidos ahora (está esperando la cuenta).");
        }
    }

    private function exigirMesero(int $idUsuario): void
    {
        $stmt = $this->conn->prepare(
            "SELECT 1 FROM usuarios u JOIN roles r ON r.pk_rol = u.fk_rol
             WHERE u.pk_usuario = :id AND r.rol = 'mesero' AND u.estatus = '1'"
        );
        $stmt->bindValue(':id', $idUsuario, PDO::PARAM_INT);
        $stmt->execute();
        $ok = $stmt->fetchColumn();
        $stmt->closeCursor();

        if (!$ok) {
            throw new RuntimeException('El mesero seleccionado no es válido.');
        }
    }

    /** Producto que se puede pedir (activo y disponible). Devuelve ['precio' => float]. */
    private function productoParaPedir(int $idProducto): array
    {
        $stmt = $this->conn->prepare(
            "SELECT producto, precio, estado, estatus FROM productos WHERE pk_producto = :id"
        );
        $stmt->bindValue(':id', $idProducto, PDO::PARAM_INT);
        $stmt->execute();
        $p = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        if (!$p || $p['estatus'] !== '1') {
            throw new RuntimeException('Uno de los productos ya no existe en el menú.');
        }
        if ($p['estado'] !== 'disponible') {
            throw new RuntimeException("El producto \"{$p['producto']}\" está agotado.");
        }
        return ['precio' => (float) $p['precio']];
    }

    private function insertarRenglon(int $idPedido, int $idProducto, int $cantidad, float $precio, string $notas): void
    {
        $stmt = $this->conn->prepare(
            "INSERT INTO detalles_pedido (fk_pedido, fk_producto, cantidad, precio_unitario, notas)
             VALUES (:pedido, :producto, :cantidad, :precio, :notas)"
        );
        $stmt->bindValue(':pedido', $idPedido, PDO::PARAM_INT);
        $stmt->bindValue(':producto', $idProducto, PDO::PARAM_INT);
        $stmt->bindValue(':cantidad', $cantidad, PDO::PARAM_INT);
        $stmt->bindValue(':precio', number_format($precio, 2, '.', ''), PDO::PARAM_STR);
        $stmt->bindValue(':notas', $notas === '' ? null : $notas, $notas === '' ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->execute();
    }

    private function llamarEditarPedido(int $id, string $cod, int $mesa, int $usuario, string $estado, ?string $motivo): void
    {
        $stmt = $this->conn->prepare("CALL editar_pedido(:id, :cod, :mesa, :usuario, :estado, :motivo)");
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->bindValue(':cod', $cod, PDO::PARAM_STR);
        $stmt->bindValue(':mesa', $mesa, PDO::PARAM_INT);
        $stmt->bindValue(':usuario', $usuario, PDO::PARAM_INT);
        $stmt->bindValue(':estado', $estado, PDO::PARAM_STR);
        $stmt->bindValue(':motivo', $motivo, $motivo === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->execute();
        $stmt->closeCursor();
    }

    /** La mesa vuelve a 'libre' si estaba 'ocupada' y ya no le quedan pedidos abiertos. */
    private function liberarMesaSiCorresponde(int $idMesa): void
    {
        $stmt = $this->conn->prepare("SELECT COUNT(*) FROM pedidos WHERE fk_mesa = ? AND estado = 'abierto'");
        $stmt->execute([$idMesa]);
        $abiertos = (int) $stmt->fetchColumn();
        $stmt->closeCursor();

        if ($abiertos === 0) {
            $this->conn->prepare("UPDATE mesas SET estado = 'libre' WHERE pk_mesa = ? AND estado = 'ocupada'")
                       ->execute([$idMesa]);
        }
    }

    private function registrarBitacora(int $idUsuario, string $accion, string $detalle, string $ip): void
    {
        $stmt = $this->conn->prepare(
            "INSERT INTO bitacora (fk_usuario, accion, detalle, ip, fecha, hora)
             VALUES (:usuario, :accion, :detalle, :ip, CURDATE(), CURTIME())"
        );
        $stmt->bindValue(':usuario', $idUsuario, PDO::PARAM_INT);
        $stmt->bindValue(':accion', $accion, PDO::PARAM_STR);
        $stmt->bindValue(':detalle', mb_substr($detalle, 0, 255, 'UTF-8'), PDO::PARAM_STR);
        $stmt->bindValue(':ip', $ip, PDO::PARAM_STR);
        $stmt->execute();
    }

    private function deshacer(): void
    {
        if ($this->conn->inTransaction()) {
            $this->conn->rollBack();
        }
    }

    private function manejarError(PDOException $e): array
    {
        $this->deshacer();

        // 1062 = código de pedido duplicado (muy poco probable)
        if (isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1062) {
            return ['ok' => false, 'mensaje' => 'No se pudo generar el código del pedido. Intenta de nuevo.'];
        }
        // 1452 = una llave foránea no existe (mesa, usuario o producto borrados justo ahora)
        if (isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1452) {
            return ['ok' => false, 'mensaje' => 'La mesa, el mesero o un producto ya no existe. Recarga la página.'];
        }

        error_log('[Pedido] ' . $e->getMessage());
        return ['ok' => false, 'mensaje' => 'Ocurrió un error inesperado. Intenta de nuevo.'];
    }
}
