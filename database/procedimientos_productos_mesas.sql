-- =====================================================================
-- PRODUCTOS Y MESAS: consultas, validaciones y bitácora
-- (insertar_producto, editar_producto, insertar_mesa y editar_mesa ya existen arriba)
-- Este bloque se puede ejecutar varias veces (DROP IF EXISTS en cada uno).
-- Solo se devuelven las columnas necesarias; nunca SELECT * (para no exponer password_hash).
-- =====================================================================

-- ---------- PRODUCTOS ----------

DROP PROCEDURE IF EXISTS listar_productos;
DELIMITER $$
CREATE PROCEDURE listar_productos ()
BEGIN
    SELECT p.pk_producto, p.producto, p.descripcion, p.precio, p.imagen,
           p.stock, p.estado, c.pk_categoria, c.categoria
    FROM productos p
    INNER JOIN categorias c ON c.pk_categoria = p.fk_categoria
    WHERE p.estatus = '1'
    ORDER BY p.pk_producto DESC;
END $$
DELIMITER ;

DROP PROCEDURE IF EXISTS obtener_producto;
DELIMITER $$
CREATE PROCEDURE obtener_producto (IN p_pk_producto INT)
BEGIN
    SELECT pk_producto, fk_categoria, producto, descripcion, precio, imagen, stock, estado
    FROM productos
    WHERE pk_producto = p_pk_producto AND estatus = '1';
END $$
DELIMITER ;

DROP PROCEDURE IF EXISTS listar_categorias;
DELIMITER $$
CREATE PROCEDURE listar_categorias ()
BEGIN
    SELECT pk_categoria, categoria
    FROM categorias
    ORDER BY categoria;
END $$
DELIMITER ;

DROP PROCEDURE IF EXISTS existe_categoria;
DELIMITER $$
CREATE PROCEDURE existe_categoria (IN p_pk_categoria INT)
BEGIN
    SELECT COUNT(*) AS existe
    FROM categorias
    WHERE pk_categoria = p_pk_categoria;
END $$
DELIMITER ;

-- p_excluir_id = el producto que se está editando (0 al crear)
DROP PROCEDURE IF EXISTS existe_producto_nombre;
DELIMITER $$
CREATE PROCEDURE existe_producto_nombre (
    IN p_producto VARCHAR(50),
    IN p_fk_categoria INT,
    IN p_excluir_id INT
)
BEGIN
    SELECT COUNT(*) AS existe
    FROM productos
    WHERE producto = p_producto
      AND fk_categoria = p_fk_categoria
      AND estatus = '1'
      AND pk_producto <> p_excluir_id;
END $$
DELIMITER ;

-- ---------- MESAS ----------

-- 'minutos' = tiempo desde el pedido abierto más antiguo de la mesa (0 si no tiene)
DROP PROCEDURE IF EXISTS listar_mesas;
DELIMITER $$
CREATE PROCEDURE listar_mesas ()
BEGIN
    SELECT m.pk_mesa, m.cod_mesa, m.fk_usuario_encargado, m.estado, m.estatus,
           CONCAT(u.nombres, ' ', u.apellido_paterno) AS mesero,
           COALESCE((
               SELECT GREATEST(0, TIMESTAMPDIFF(MINUTE, MIN(p.fecha_hora), NOW()))
               FROM pedidos p
               WHERE p.fk_mesa = m.pk_mesa AND p.estado = 'abierto'
           ), 0) AS minutos
    FROM mesas m
    LEFT JOIN usuarios u ON u.pk_usuario = m.fk_usuario_encargado
    ORDER BY m.cod_mesa;
END $$
DELIMITER ;

DROP PROCEDURE IF EXISTS obtener_mesa;
DELIMITER $$
CREATE PROCEDURE obtener_mesa (IN p_pk_mesa INT)
BEGIN
    SELECT pk_mesa, cod_mesa, fk_usuario_encargado, estado, estatus
    FROM mesas
    WHERE pk_mesa = p_pk_mesa;
END $$
DELIMITER ;

DROP PROCEDURE IF EXISTS listar_meseros;
DELIMITER $$
CREATE PROCEDURE listar_meseros ()
BEGIN
    SELECT u.pk_usuario, u.nombres, u.apellido_paterno
    FROM usuarios u
    INNER JOIN roles r ON r.pk_rol = u.fk_rol
    WHERE r.rol = 'mesero' AND u.estatus = '1'
    ORDER BY u.nombres, u.apellido_paterno;
END $$
DELIMITER ;

DROP PROCEDURE IF EXISTS existe_mesero;
DELIMITER $$
CREATE PROCEDURE existe_mesero (IN p_pk_usuario INT)
BEGIN
    SELECT COUNT(*) AS existe
    FROM usuarios u
    INNER JOIN roles r ON r.pk_rol = u.fk_rol
    WHERE u.pk_usuario = p_pk_usuario AND r.rol = 'mesero' AND u.estatus = '1';
END $$
DELIMITER ;

-- p_excluir_id = la mesa que se está editando (0 al crear)
DROP PROCEDURE IF EXISTS existe_cod_mesa;
DELIMITER $$
CREATE PROCEDURE existe_cod_mesa (IN p_cod_mesa VARCHAR(10), IN p_excluir_id INT)
BEGIN
    SELECT COUNT(*) AS existe
    FROM mesas
    WHERE cod_mesa = p_cod_mesa AND pk_mesa <> p_excluir_id;
END $$
DELIMITER ;

-- ---------- BITÁCORA ----------

DROP PROCEDURE IF EXISTS registrar_bitacora;
DELIMITER $$
CREATE PROCEDURE registrar_bitacora (
    IN p_fk_usuario INT,
    IN p_accion VARCHAR(30),
    IN p_detalle VARCHAR(255),
    IN p_ip VARCHAR(45)
)
BEGIN
    INSERT INTO bitacora (fk_usuario, accion, detalle, ip, fecha, hora)
    VALUES (p_fk_usuario, p_accion, p_detalle, p_ip, CURDATE(), CURTIME());
END $$
DELIMITER ;

-- ---------------------------------------------------------------------
-- (Opcional, recomendado para la materia) Mínimo privilegio:
-- un usuario de MySQL solo con EXECUTE en vez de root. Cuando TODOS los
-- módulos usen procedimientos, la app ya no necesita SELECT/INSERT/UPDATE directos.
--
--   CREATE USER 'comandas_app'@'localhost' IDENTIFIED BY 'cambia_esta_clave';
--   GRANT EXECUTE ON comandas.* TO 'comandas_app'@'localhost';
--   (y en .env: DB_USER=comandas_app / DB_PASSWORD=cambia_esta_clave)
-- ---------------------------------------------------------------------
