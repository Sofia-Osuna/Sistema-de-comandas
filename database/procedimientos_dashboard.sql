-- =====================================================================
-- DASHBOARD: Procedimientos almacenados
-- =====================================================================

-- 1. Ventas del día y de ayer (pedidos cerrados/pagados/entregados)
DROP PROCEDURE IF EXISTS dashboard_ventas_resumen;
DELIMITER $$
CREATE PROCEDURE dashboard_ventas_resumen ()
BEGIN
    SELECT
        COALESCE(SUM(CASE
            WHEN DATE(p.fecha_hora) = CURDATE()
             AND LOWER(p.estado) IN ('pagado', 'cerrado', 'entregado')
            THEN dp.cantidad * dp.precio_unitario
            ELSE 0
        END), 0) AS ventas_hoy,
        COALESCE(SUM(CASE
            WHEN DATE(p.fecha_hora) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)
             AND LOWER(p.estado) IN ('pagado', 'cerrado', 'entregado')
            THEN dp.cantidad * dp.precio_unitario
            ELSE 0
        END), 0) AS ventas_ayer
    FROM pedidos p
    LEFT JOIN detalle_pedido dp ON dp.fk_pedido = p.pk_pedido;
END $$
DELIMITER ;

-- 2. Pedidos activos del día y desglose en cocina / listos
DROP PROCEDURE IF EXISTS dashboard_pedidos_activos;
DELIMITER $$
CREATE PROCEDURE dashboard_pedidos_activos ()
BEGIN
    SELECT
        COUNT(*) AS activos,
        COALESCE(SUM(CASE
            WHEN LOWER(estado) IN ('abierto', 'pendiente', 'preparando') THEN 1
            ELSE 0
        END), 0) AS en_cocina,
        COALESCE(SUM(CASE
            WHEN LOWER(estado) = 'listo' THEN 1
            ELSE 0
        END), 0) AS listos
    FROM pedidos
    WHERE DATE(fecha_hora) = CURDATE()
      AND LOWER(estado) NOT IN ('pagado', 'cerrado', 'cancelado');
END $$
DELIMITER ;

-- 3. Mesas ocupadas vs total de mesas activas
DROP PROCEDURE IF EXISTS dashboard_mesas_resumen;
DELIMITER $$
CREATE PROCEDURE dashboard_mesas_resumen ()
BEGIN
    SELECT
        COUNT(*) AS total_mesas,
        COALESCE(SUM(CASE
            WHEN LOWER(estado) IN ('ocupada', 'con_pedido', 'ocupado') THEN 1
            ELSE 0
        END), 0) AS ocupadas
    FROM mesas
    WHERE estatus = '1';
END $$
DELIMITER ;

-- 4. Producto más vendido hoy
DROP PROCEDURE IF EXISTS dashboard_producto_mas_vendido;
DELIMITER $$
CREATE PROCEDURE dashboard_producto_mas_vendido ()
BEGIN
    SELECT
        pr.producto,
        COALESCE(SUM(dp.cantidad), 0) AS unidades
    FROM detalle_pedido dp
    INNER JOIN pedidos p ON p.pk_pedido = dp.fk_pedido
    INNER JOIN productos pr ON pr.pk_producto = dp.fk_producto
    WHERE DATE(p.fecha_hora) = CURDATE()
      AND LOWER(p.estado) <> 'cancelado'
    GROUP BY pr.pk_producto, pr.producto
    ORDER BY unidades DESC
    LIMIT 1;
END $$
DELIMITER ;

-- 5. Alerta de mesa con mayor tiempo de espera (a partir de p_min_alerta minutos)
DROP PROCEDURE IF EXISTS dashboard_alerta_mesa;
DELIMITER $$
CREATE PROCEDURE dashboard_alerta_mesa (IN p_min_alerta INT)
BEGIN
    SELECT
        m.cod_mesa,
        GREATEST(0, TIMESTAMPDIFF(MINUTE, MIN(p.fecha_hora), NOW())) AS minutos,
        TRIM(CONCAT(COALESCE(u.nombres, ''), ' ', COALESCE(u.apellido_paterno, ''))) AS mesero
    FROM pedidos p
    INNER JOIN mesas m ON m.pk_mesa = p.fk_mesa
    LEFT JOIN usuarios u ON u.pk_usuario = p.fk_usuario
    WHERE LOWER(p.estado) NOT IN ('pagado', 'cerrado', 'cancelado')
    GROUP BY m.pk_mesa, m.cod_mesa, u.nombres, u.apellido_paterno
    HAVING minutos >= p_min_alerta
    ORDER BY minutos DESC
    LIMIT 1;
END $$
DELIMITER ;

-- 6. Últimos pedidos del día (límite configurable con p_limite)
DROP PROCEDURE IF EXISTS dashboard_ultimos_pedidos;
DELIMITER $$
CREATE PROCEDURE dashboard_ultimos_pedidos (IN p_limite INT)
BEGIN
    SELECT
        p.pk_pedido,
        p.cod_pedido,
        p.estado,
        m.cod_mesa,
        TRIM(CONCAT(COALESCE(u.nombres, ''), ' ', LEFT(COALESCE(u.apellido_paterno, ''), 1), '.')) AS mesero,
        COALESCE(SUM(dp.cantidad * dp.precio_unitario), 0) AS total
    FROM pedidos p
    LEFT JOIN mesas m ON m.pk_mesa = p.fk_mesa
    LEFT JOIN usuarios u ON u.pk_usuario = p.fk_usuario
    LEFT JOIN detalle_pedido dp ON dp.fk_pedido = p.pk_pedido
    WHERE DATE(p.fecha_hora) = CURDATE()
    GROUP BY p.pk_pedido, p.cod_pedido, p.estado, m.cod_mesa, u.nombres, u.apellido_paterno
    ORDER BY p.pk_pedido DESC
    LIMIT p_limite;
END $$
DELIMITER ;

-- 7. Ventas por hora del día (para agrupar en bloques en PHP o Chart.js)
DROP PROCEDURE IF EXISTS dashboard_ventas_por_hora;
DELIMITER $$
CREATE PROCEDURE dashboard_ventas_por_hora ()
BEGIN
    SELECT
        HOUR(p.fecha_hora) AS hora,
        COALESCE(SUM(dp.cantidad * dp.precio_unitario), 0) AS total
    FROM pedidos p
    INNER JOIN detalle_pedido dp ON dp.fk_pedido = p.pk_pedido
    WHERE DATE(p.fecha_hora) = CURDATE()
      AND LOWER(p.estado) IN ('pagado', 'cerrado', 'entregado')
    GROUP BY HOUR(p.fecha_hora)
    ORDER BY hora ASC;
END $$
DELIMITER ;