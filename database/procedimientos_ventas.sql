-- =====================================================================
-- Procedimientos de CUENTAS Y VENTAS (pantalla solo de consulta + ticket + exportar)
-- Cargar en phpMyAdmin (base comandas, pestaña SQL). Se puede ejecutar varias veces.
-- Todos son de lectura: no modifican ventas, pedidos ni detalles.
-- =====================================================================

-- Lista de métodos de pago (activos e inactivos: una venta vieja pudo usar uno ya desactivado)
DROP PROCEDURE IF EXISTS listar_metodos_pago;
DELIMITER $$
CREATE PROCEDURE listar_metodos_pago ()
BEGIN
    SELECT pk_metodo_pago, metodo, estatus
    FROM metodos_pago
    ORDER BY metodo;
END $$
DELIMITER ;

-- Ventas de un día. p_fk_mesero = 0 -> todos los meseros; p_fk_metodo_pago = 0 -> todos los métodos.
DROP PROCEDURE IF EXISTS listar_ventas;
DELIMITER $$
CREATE PROCEDURE listar_ventas (
    IN p_fecha DATE,
    IN p_fk_mesero INT,
    IN p_fk_metodo_pago INT
)
BEGIN
    SELECT v.pk_venta,
           p.cod_pedido,
           m.cod_mesa,
           CONCAT(um.nombres, ' ', LEFT(um.apellido_paterno, 1), '.') AS mesero,
           CONCAT(uc.nombres, ' ', LEFT(uc.apellido_paterno, 1), '.') AS cajero,
           mp.metodo,
           v.fecha,
           v.hora,
           v.total
    FROM ventas v
    JOIN pedidos      p  ON p.pk_pedido        = v.fk_pedido
    JOIN mesas        m  ON m.pk_mesa          = p.fk_mesa
    JOIN usuarios     um ON um.pk_usuario      = p.fk_usuario
    JOIN usuarios     uc ON uc.pk_usuario      = v.fk_cajero
    JOIN metodos_pago mp ON mp.pk_metodo_pago  = v.fk_metodo_pago
    WHERE v.fecha = p_fecha
      AND (p_fk_mesero = 0      OR p.fk_usuario     = p_fk_mesero)
      AND (p_fk_metodo_pago = 0 OR v.fk_metodo_pago = p_fk_metodo_pago)
    ORDER BY v.hora DESC, v.pk_venta DESC;
END $$
DELIMITER ;

-- Tarjetas de arriba: total y cuentas del día, total de la semana (lunes a domingo)
-- y de la semana anterior, y cancelaciones del día sin motivo.
DROP PROCEDURE IF EXISTS resumen_ventas;
DELIMITER $$
CREATE PROCEDURE resumen_ventas (IN p_fecha DATE)
BEGIN
    DECLARE v_lunes     DATE;
    DECLARE v_lunes_ant DATE;
    SET v_lunes     = DATE_SUB(p_fecha, INTERVAL WEEKDAY(p_fecha) DAY);
    SET v_lunes_ant = DATE_SUB(v_lunes, INTERVAL 7 DAY);

    SELECT
        COALESCE((SELECT SUM(total) FROM ventas WHERE fecha = p_fecha), 0) AS total_dia,
        (SELECT COUNT(*) FROM ventas WHERE fecha = p_fecha)                AS cuentas_dia,
        COALESCE((SELECT SUM(total) FROM ventas
                  WHERE fecha BETWEEN v_lunes AND DATE_ADD(v_lunes, INTERVAL 6 DAY)), 0)         AS total_semana,
        COALESCE((SELECT SUM(total) FROM ventas
                  WHERE fecha BETWEEN v_lunes_ant AND DATE_ADD(v_lunes_ant, INTERVAL 6 DAY)), 0) AS total_semana_pasada,
        (SELECT COUNT(*) FROM pedidos
         WHERE estado = 'cancelado'
           AND fecha_hora >= p_fecha AND fecha_hora < DATE_ADD(p_fecha, INTERVAL 1 DAY)
           AND (motivo_cancelacion IS NULL OR TRIM(motivo_cancelacion) = ''))                    AS cancelaciones_sin_motivo;
END $$
DELIMITER ;

-- Gráfica: total vendido por día de la semana (lunes a domingo) a la que pertenece p_fecha.
-- Solo devuelve los días con ventas; el PHP rellena con 0 los demás.
DROP PROCEDURE IF EXISTS ventas_semana;
DELIMITER $$
CREATE PROCEDURE ventas_semana (IN p_fecha DATE)
BEGIN
    DECLARE v_lunes DATE;
    SET v_lunes = DATE_SUB(p_fecha, INTERVAL WEEKDAY(p_fecha) DAY);

    SELECT fecha, SUM(total) AS total
    FROM ventas
    WHERE fecha BETWEEN v_lunes AND DATE_ADD(v_lunes, INTERVAL 6 DAY)
    GROUP BY fecha
    ORDER BY fecha;
END $$
DELIMITER ;

-- Encabezado de un ticket
DROP PROCEDURE IF EXISTS obtener_ticket;
DELIMITER $$
CREATE PROCEDURE obtener_ticket (IN p_pk_venta INT)
BEGIN
    SELECT v.pk_venta,
           p.cod_pedido,
           m.cod_mesa,
           CONCAT(um.nombres, ' ', um.apellido_paterno) AS mesero,
           CONCAT(uc.nombres, ' ', uc.apellido_paterno) AS cajero,
           mp.metodo,
           v.fecha,
           v.hora,
           v.total
    FROM ventas v
    JOIN pedidos      p  ON p.pk_pedido        = v.fk_pedido
    JOIN mesas        m  ON m.pk_mesa          = p.fk_mesa
    JOIN usuarios     um ON um.pk_usuario      = p.fk_usuario
    JOIN usuarios     uc ON uc.pk_usuario      = v.fk_cajero
    JOIN metodos_pago mp ON mp.pk_metodo_pago  = v.fk_metodo_pago
    WHERE v.pk_venta = p_pk_venta;
END $$
DELIMITER ;

-- Renglones de un ticket (los cancelados no se cobran)
DROP PROCEDURE IF EXISTS listar_detalle_ticket;
DELIMITER $$
CREATE PROCEDURE listar_detalle_ticket (IN p_pk_venta INT)
BEGIN
    SELECT pr.producto,
           d.cantidad,
           d.precio_unitario,
           d.cantidad * d.precio_unitario AS importe
    FROM ventas v
    JOIN detalles_pedido d  ON d.fk_pedido   = v.fk_pedido
    JOIN productos       pr ON pr.pk_producto = d.fk_producto
    WHERE v.pk_venta = p_pk_venta
      AND d.estatus <> 'cancelado'
    ORDER BY d.pk_detalle_pedido;
END $$
DELIMITER ;
