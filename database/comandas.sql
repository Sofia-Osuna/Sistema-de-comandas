-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Servidor: localhost
-- Tiempo de generación: 02-12-2026 a las 09:07:19
-- Versión del servidor: 10.4.28-MariaDB
-- Versión de PHP: 8.2.4
-- ! AGREGUEN UN CORREO PROPIO xd

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `comandas`
--

DELIMITER $$
--
-- Procedimientos
--
CREATE DEFINER=`root`@`localhost` PROCEDURE `buscar_usuario` (IN `p_correo` VARCHAR(50))   BEGIN
SELECT * FROM usuarios WHERE correo = p_correo;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `editar_categoria` (IN `p_pk_categoria` INT, IN `p_categoria` VARCHAR(30))   BEGIN
    UPDATE categorias
    SET categoria = p_categoria
    WHERE pk_categoria = p_pk_categoria;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `editar_mesa` (IN `p_pk_mesa` INT, IN `p_cod_mesa` VARCHAR(10), IN `p_fk_usuario_encargado` INT, IN `p_estado` VARCHAR(20), IN `p_estatus` CHAR(1))   BEGIN
    UPDATE mesas
    SET cod_mesa = p_cod_mesa,
        fk_usuario_encargado = p_fk_usuario_encargado,
        estado = p_estado,
        estatus = p_estatus
    WHERE pk_mesa = p_pk_mesa;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `editar_metodo_pago` (IN `p_pk_metodo_pago` INT, IN `p_metodo` VARCHAR(30), IN `p_estatus` CHAR(1))   BEGIN
    UPDATE metodos_pago
    SET metodo = p_metodo,
        estatus = p_estatus
    WHERE pk_metodo_pago = p_pk_metodo_pago;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `editar_pedido` (IN `p_pk_pedido` INT, IN `p_cod_pedido` VARCHAR(10), IN `p_fk_mesa` INT, IN `p_fk_usuario` INT, IN `p_estado` VARCHAR(20), IN `p_motivo_cancelacion` VARCHAR(150))   BEGIN
    UPDATE pedidos
    SET cod_pedido = p_cod_pedido,
        fk_mesa = p_fk_mesa,
        fk_usuario = p_fk_usuario,
        estado = p_estado,
        motivo_cancelacion = p_motivo_cancelacion
    WHERE pk_pedido = p_pk_pedido;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `editar_producto` (IN `p_pk_producto` INT, IN `p_fk_categoria` INT, IN `p_producto` VARCHAR(50), IN `p_descripcion` VARCHAR(255), IN `p_precio` DECIMAL(10,2), IN `p_imagen` VARCHAR(255), IN `p_stock` INT, IN `p_estado` VARCHAR(20), IN `p_estatus` CHAR(1))   BEGIN
    UPDATE productos
    SET fk_categoria = p_fk_categoria,
        producto = p_producto,
        descripcion = p_descripcion,
        precio = p_precio,
        imagen = p_imagen,
        stock = p_stock,
        estado = p_estado,
        estatus = p_estatus
    WHERE pk_producto = p_pk_producto;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `editar_usuario` (IN `p_pk_usuario` INT, IN `p_fk_rol` INT, IN `p_nombres` VARCHAR(50), IN `p_apellido_paterno` VARCHAR(40), IN `p_apellido_materno` VARCHAR(40), IN `p_correo` VARCHAR(100), IN `p_estatus` CHAR(1))   BEGIN
    UPDATE usuarios
    SET fk_rol = p_fk_rol,
        nombres = p_nombres,
        apellido_paterno = p_apellido_paterno,
        apellido_materno = p_apellido_materno,
        correo = p_correo,
        estatus = p_estatus
    WHERE pk_usuario = p_pk_usuario;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `insertar_categoria` (IN `p_categoria` VARCHAR(30))   BEGIN
    INSERT INTO categorias (categoria)
    VALUES (p_categoria);
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `insertar_mesa` (IN `p_cod_mesa` VARCHAR(10), IN `p_fk_usuario_encargado` INT, IN `p_estado` VARCHAR(20))   BEGIN
    INSERT INTO mesas (
        cod_mesa,
        fk_usuario_encargado,
        estado
    ) VALUES (
        p_cod_mesa,
        p_fk_usuario_encargado,
        p_estado
    );
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `insertar_metodo_pago` (IN `p_metodo` VARCHAR(30), IN `p_estatus` CHAR(1))   BEGIN
    INSERT INTO metodos_pago (metodo, estatus)
    VALUES (p_metodo, p_estatus);
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `insertar_pedido` (IN `p_cod_pedido` VARCHAR(10), IN `p_fk_mesa` INT, IN `p_fk_usuario` INT, IN `p_estado` VARCHAR(20), IN `p_motivo_cancelacion` VARCHAR(150))   BEGIN
    INSERT INTO pedidos (
        cod_pedido,
        fk_mesa,
        fk_usuario,
        estado,
        motivo_cancelacion
    ) VALUES (
        p_cod_pedido,
        p_fk_mesa,
        p_fk_usuario,
        p_estado,
        p_motivo_cancelacion
    );
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `insertar_producto` (IN `p_fk_categoria` INT, IN `p_producto` VARCHAR(50), IN `p_descripcion` VARCHAR(255), IN `p_precio` DECIMAL(10,2), IN `p_imagen` VARCHAR(255), IN `p_stock` INT, IN `p_estado` VARCHAR(20))   BEGIN
    INSERT INTO productos (
        fk_categoria,
        producto,
        descripcion,
        precio,
        imagen,
        stock,
        estado
    ) VALUES (
        p_fk_categoria,
        p_producto,
        p_descripcion,
        p_precio,
        p_imagen,
        p_stock,
        p_estado
    );
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `insertar_usuario` (IN `p_fk_rol` INT, IN `p_nombres` VARCHAR(50), IN `p_apellido_paterno` VARCHAR(40), IN `p_apellido_materno` VARCHAR(40), IN `p_correo` VARCHAR(100), IN `p_password_hash` VARCHAR(255), IN `p_google_id` VARCHAR(50))   BEGIN
    INSERT INTO usuarios (
        fk_rol,
        nombres,
        apellido_paterno,
        apellido_materno,
        correo,
        password_hash,
        google_id
    ) VALUES (
        p_fk_rol,
        p_nombres,
        p_apellido_paterno,
        p_apellido_materno,
        p_correo,
        p_password_hash,
        p_google_id
    );
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `bitacora`
--

CREATE TABLE `bitacora` (
  `pk_bitacora` int(11) NOT NULL,
  `fk_usuario` int(11) DEFAULT NULL COMMENT 'NULL si el intento fue con un correo inexistente',
  `accion` varchar(30) NOT NULL,
  `detalle` varchar(255) DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `fecha` date NOT NULL,
  `hora` time NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

--
-- Volcado de datos para la tabla `bitacora`
--

INSERT INTO `bitacora` (`pk_bitacora`, `fk_usuario`, `accion`, `detalle`, `ip`, `fecha`, `hora`) VALUES
(1, 2, 'LOGIN_GOOGLE', 'Inicio de sesion exitoso mediante Google OAuth', '192.168.1.15', '2026-12-01', '18:15:00'),
(2, 2, 'LOGIN_TRADICIONAL', 'Inicio de sesion exitoso con correo y contrasena', '192.168.1.15', '2026-12-01', '18:16:00'),
(3, NULL, 'LOGIN_FALLIDO', 'Intento de acceso con correo no registrado: desconocid@test.com', '192.168.1.22', '2026-12-01', '18:20:00'),
(4, 8, 'LOGIN_FALLIDO', 'Contrasena incorrecta en login tradicional', '192.168.1.30', '2026-12-01', '17:28:00'),
(5, 3, 'CREAR_PEDIDO', 'Registro de comanda PED-001 en mesa M-01', '192.168.1.18', '2026-12-01', '19:15:00'),
(6, 3, 'CANCELAR_PEDIDO', 'Cancelacion de pedido PED-005 en mesa M-05', '192.168.1.18', '2026-12-01', '18:05:00'),
(7, 7, 'REGISTRAR_VENTA', 'Cobro registrado para pedido PED-002', '192.168.1.25', '2026-12-01', '19:05:00'),
(8, 2, 'LOGIN_FALLIDO', 'Contraseña incorrecta (intento #1)', '::1', '2026-12-02', '00:12:44'),
(9, 2, 'LOGIN_FALLIDO', 'Contraseña incorrecta (intento #2)', '::1', '2026-12-02', '00:13:10'),
(10, 2, 'LOGIN_FALLIDO', 'Contraseña incorrecta (intento #1)', '::1', '2026-12-02', '00:19:08'),
(11, 2, 'LOGIN_TRADICIONAL', 'Inicio de sesión exitoso', '::1', '2026-12-02', '00:24:08'),
(12, 2, 'LOGOUT', 'Cierre de sesión manual', '::1', '2026-12-02', '00:28:42'),
(13, 2, 'LOGIN_GOOGLE', 'Inicio de sesión exitoso con Google', '::1', '2026-12-02', '00:42:56'),
(14, 2, 'LOGOUT', 'Cierre de sesión manual', '::1', '2026-12-02', '00:47:49'),
(15, 2, 'LOGIN_GOOGLE', 'Inicio de sesión exitoso con Google', '::1', '2026-12-02', '00:47:55'),
(16, 2, 'LOGOUT', 'Cierre de sesión manual', '::1', '2026-12-02', '00:54:39'),
(17, 2, 'LOGIN_GOOGLE', 'Inicio de sesión exitoso con Google', '::1', '2026-12-02', '00:54:47');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `categorias`
--

CREATE TABLE `categorias` (
  `pk_categoria` int(11) NOT NULL,
  `categoria` varchar(30) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

--
-- Volcado de datos para la tabla `categorias`
--

INSERT INTO `categorias` (`pk_categoria`, `categoria`) VALUES
(3, 'Bebidas'),
(6, 'Cafeteria'),
(1, 'Entradas'),
(2, 'Platos Fuertes'),
(4, 'Postres'),
(5, 'Snacks');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `detalles_pedido`
--

CREATE TABLE `detalles_pedido` (
  `pk_detalle_pedido` int(11) NOT NULL,
  `fk_pedido` int(11) NOT NULL,
  `fk_producto` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `precio_unitario` decimal(10,2) NOT NULL COMMENT 'Precio del producto al momento de pedir',
  `notas` varchar(150) DEFAULT NULL,
  `estatus` varchar(20) NOT NULL DEFAULT 'pendiente' COMMENT 'pendiente | preparando | listo | entregado | cancelado'
) ;

--
-- Volcado de datos para la tabla `detalles_pedido`
--

INSERT INTO `detalles_pedido` (`pk_detalle_pedido`, `fk_pedido`, `fk_producto`, `cantidad`, `precio_unitario`, `notas`, `estatus`) VALUES
(1, 1, 3, 2, 145.00, 'Sin cebolla en uno', 'preparando'),
(2, 1, 5, 2, 38.00, 'Poco hielo', 'entregado'),
(3, 2, 4, 1, 240.00, 'Termino medio', 'entregado'),
(4, 2, 7, 1, 78.00, NULL, 'entregado'),
(5, 3, 1, 1, 85.00, 'Extra picante', 'listo'),
(6, 3, 8, 2, 42.00, NULL, 'pendiente'),
(7, 4, 2, 2, 95.00, NULL, 'entregado'),
(8, 6, 3, 1, 145.00, NULL, 'entregado');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `mesas`
--

CREATE TABLE `mesas` (
  `pk_mesa` int(11) NOT NULL,
  `cod_mesa` varchar(10) NOT NULL,
  `fk_usuario_encargado` int(11) DEFAULT NULL COMMENT 'Mesero asignado; el backend valida que tenga rol mesero',
  `estado` varchar(20) NOT NULL DEFAULT 'libre' COMMENT 'libre | ocupada | esperando_cuenta',
  `estatus` char(1) NOT NULL DEFAULT '1' COMMENT '1 = disponible, 0 = fuera de servicio'
) ;

--
-- Volcado de datos para la tabla `mesas`
--

INSERT INTO `mesas` (`pk_mesa`, `cod_mesa`, `fk_usuario_encargado`, `estado`, `estatus`) VALUES
(1, 'M-01', 3, 'ocupada', '1'),
(2, 'M-02', 3, 'esperando_cuenta', '1'),
(3, 'M-03', 4, 'ocupada', '1'),
(4, 'M-04', 4, 'libre', '1'),
(5, 'M-05', 3, 'libre', '1'),
(6, 'M-06', NULL, 'libre', '0');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `metodos_pago`
--

CREATE TABLE `metodos_pago` (
  `pk_metodo_pago` int(11) NOT NULL,
  `metodo` varchar(30) NOT NULL,
  `estatus` char(1) NOT NULL DEFAULT '1' COMMENT '1 = activo, 0 = inactivo'
) ;

--
-- Volcado de datos para la tabla `metodos_pago`
--

INSERT INTO `metodos_pago` (`pk_metodo_pago`, `metodo`, `estatus`) VALUES
(1, 'Efectivo', '1'),
(2, 'Tarjeta Debito', '1'),
(3, 'Tarjeta Credito', '1'),
(4, 'Transferencia', '1'),
(5, 'Vales', '0');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `pedidos`
--

CREATE TABLE `pedidos` (
  `pk_pedido` int(11) NOT NULL,
  `cod_pedido` varchar(10) NOT NULL,
  `fk_mesa` int(11) NOT NULL,
  `fk_usuario` int(11) NOT NULL COMMENT 'Mesero que tomo el pedido',
  `estado` varchar(20) NOT NULL DEFAULT 'abierto' COMMENT 'abierto | pagado | cancelado',
  `motivo_cancelacion` varchar(150) DEFAULT NULL,
  `fecha_hora` datetime NOT NULL DEFAULT current_timestamp()
) ;

--
-- Volcado de datos para la tabla `pedidos`
--

INSERT INTO `pedidos` (`pk_pedido`, `cod_pedido`, `fk_mesa`, `fk_usuario`, `estado`, `motivo_cancelacion`, `fecha_hora`) VALUES
(1, 'PED-001', 1, 3, 'abierto', NULL, '2026-12-01 19:15:00'),
(2, 'PED-002', 2, 3, 'pagado', NULL, '2026-12-01 18:20:00'),
(3, 'PED-003', 3, 4, 'abierto', NULL, '2026-12-01 19:25:00'),
(4, 'PED-004', 4, 4, 'pagado', NULL, '2026-12-01 17:40:00'),
(5, 'PED-005', 5, 3, 'cancelado', 'Cliente cambio de opinion antes de cocinar', '2026-12-01 18:05:00'),
(6, 'PED-006', 1, 3, 'pagado', NULL, '2026-12-01 16:50:00');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `productos`
--

CREATE TABLE `productos` (
  `pk_producto` int(11) NOT NULL,
  `fk_categoria` int(11) NOT NULL,
  `producto` varchar(50) NOT NULL,
  `descripcion` varchar(255) DEFAULT NULL,
  `precio` decimal(10,2) NOT NULL,
  `imagen` varchar(255) DEFAULT NULL,
  `stock` int(11) NOT NULL DEFAULT 0,
  `estado` varchar(20) NOT NULL DEFAULT 'disponible' COMMENT 'disponible | agotado',
  `estatus` char(1) NOT NULL DEFAULT '1' COMMENT '1 = activo en el menu, 0 = dado de baja'
) ;

--
-- Volcado de datos para la tabla `productos`
--

INSERT INTO `productos` (`pk_producto`, `fk_categoria`, `producto`, `descripcion`, `precio`, `imagen`, `stock`, `estado`, `estatus`) VALUES
(1, 1, 'Guacamole con Totopos', 'Aguacate fresco, jitomate, cebolla, cilantro y totopos de maiz', 85.00, 'guacamole.jpg', 25, 'disponible', '1'),
(2, 1, 'Sopa de Tortilla', 'Caldo de jitomate con chile guajillo, queso, aguacate y crema', 95.00, 'sopa_tortilla.jpg', 20, 'disponible', '1'),
(3, 2, 'Enchiladas Verdes', 'Tres enchiladas rellenas de pollo con salsa verde y gratinado', 145.00, 'enchiladas_verdes.jpg', 18, 'disponible', '1'),
(4, 2, 'Arrachera a la Parrilla', 'Corte de res 250g con papas cambray y guacamole', 240.00, 'arrachera.jpg', 12, 'disponible', '1'),
(5, 3, 'Agua de Jamaica', 'Agua fresca natural de flor de jamaica', 38.00, 'agua_jamaica.jpg', 40, 'disponible', '1'),
(6, 3, 'Refresco Cola 355ml', 'Bebida carbonatada bien fria', 35.00, 'refresco_cola.jpg', 0, 'agotado', '1'),
(7, 4, 'Pastel de Chocolate', 'Rebanada de pastel oscuro con ganache de cacao', 78.00, 'pastel_chocolate.jpg', 10, 'disponible', '1'),
(8, 6, 'Cafe Americano', 'Cafe de grano filtrado caliente', 42.00, 'cafe_americano.jpg', 30, 'disponible', '1');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `roles`
--

CREATE TABLE `roles` (
  `pk_rol` int(11) NOT NULL,
  `rol` varchar(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

--
-- Volcado de datos para la tabla `roles`
--

INSERT INTO `roles` (`pk_rol`, `rol`) VALUES
(1, 'admin'),
(4, 'cajero'),
(3, 'cocina'),
(2, 'mesero');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `usuarios`
--

CREATE TABLE `usuarios` (
  `pk_usuario` int(11) NOT NULL,
  `fk_rol` int(11) NOT NULL,
  `nombres` varchar(50) NOT NULL,
  `apellido_paterno` varchar(40) NOT NULL,
  `apellido_materno` varchar(40) DEFAULT NULL,
  `correo` varchar(100) NOT NULL,
  `password_hash` varchar(255) DEFAULT NULL COMMENT 'password_hash() de PHP; NULL si solo entra con Google',
  `google_id` varchar(50) DEFAULT NULL,
  `intentos_fallidos` int(11) NOT NULL DEFAULT 0,
  `bloqueado_hasta` datetime DEFAULT NULL,
  `ultimo_acceso` datetime DEFAULT NULL,
  `estatus` char(1) NOT NULL DEFAULT '1' COMMENT '1 = activo, 0 = desactivado'
) ;

--
-- Volcado de datos para la tabla `usuarios`
--

INSERT INTO `usuarios` (`pk_usuario`, `fk_rol`, `nombres`, `apellido_paterno`, `apellido_materno`, `correo`, `password_hash`, `google_id`, `intentos_fallidos`, `bloqueado_hasta`, `ultimo_acceso`, `estatus`) VALUES
(1, 1, 'Admin', 'Prueba', NULL, 'osofia217@gmail.com', NULL, NULL, 0, NULL, NULL, '1'),
-- ! CAMBIAN EL REGISTRO CON ID 2 CON SU CORREO
(2, 1, 'Alumno', 'Prueba', 'Google', 'gemanoeliarivasds@gmail.com', '$2y$10$0erIF0pvu8FS1hr8yFFWa.UwEPYu5cYLpXBTLm9wvqIJ0RTPEgBYG', '117119017907966385796', 0, NULL, '2026-12-02 00:54:47', '1'),
(3, 2, 'Carlos', 'Mendoza', 'Ruiz', 'carlos.mendoza@comandas.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', NULL, 0, NULL, '2026-12-01 19:00:00', '1'),
(4, 2, 'Valeria', 'Torres', 'Lozano', 'valeria.torres@comandas.local', NULL, '109283746510293847561', 0, NULL, '2026-12-01 19:10:00', '1'),
(5, 3, 'Luis', 'Hernandez', 'Ortiz', 'luis.hernandez@comandas.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', NULL, 0, NULL, '2026-12-01 17:45:00', '1'),
(6, 3, 'Fernanda', 'Castillo', 'Vega', 'fernanda.castillo@comandas.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '112233445566778899001', 0, NULL, '2026-12-01 18:00:00', '1'),
(7, 4, 'Diego', 'Ramirez', 'Nava', 'diego.ramirez@comandas.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', NULL, 0, NULL, '2026-12-01 18:30:00', '1'),
(8, 4, 'Mariana', 'Flores', 'Cruz', 'mariana.flores@comandas.local', NULL, '105566778899001122334', 1, NULL, '2026-12-01 17:30:00', '1');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `ventas`
--

CREATE TABLE `ventas` (
  `pk_venta` int(11) NOT NULL,
  `fk_pedido` int(11) NOT NULL,
  `fk_cajero` int(11) NOT NULL,
  `fk_metodo_pago` int(11) NOT NULL,
  `fecha` date NOT NULL,
  `hora` time NOT NULL,
  `total` decimal(10,2) NOT NULL
) ;

--
-- Volcado de datos para la tabla `ventas`
--

INSERT INTO `ventas` (`pk_venta`, `fk_pedido`, `fk_cajero`, `fk_metodo_pago`, `fecha`, `hora`, `total`) VALUES
(1, 1, 7, 1, '2026-12-01', '19:45:00', 366.00),
(2, 2, 7, 2, '2026-12-01', '19:05:00', 318.00),
(3, 3, 8, 3, '2026-12-01', '19:50:00', 169.00),
(4, 4, 8, 1, '2026-12-01', '18:25:00', 190.00),
(5, 6, 7, 4, '2026-12-01', '17:35:00', 145.00);

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `bitacora`
--
ALTER TABLE `bitacora`
  ADD PRIMARY KEY (`pk_bitacora`),
  ADD KEY `fk_bitacora_usuario` (`fk_usuario`);

--
-- Indices de la tabla `categorias`
--
ALTER TABLE `categorias`
  ADD PRIMARY KEY (`pk_categoria`),
  ADD UNIQUE KEY `uq_categorias_categoria` (`categoria`);

--
-- Indices de la tabla `detalles_pedido`
--
ALTER TABLE `detalles_pedido`
  ADD PRIMARY KEY (`pk_detalle_pedido`),
  ADD KEY `fk_detalles_pedido_pedido` (`fk_pedido`),
  ADD KEY `fk_detalles_pedido_producto` (`fk_producto`);

--
-- Indices de la tabla `mesas`
--
ALTER TABLE `mesas`
  ADD PRIMARY KEY (`pk_mesa`),
  ADD UNIQUE KEY `uq_mesas_cod_mesa` (`cod_mesa`),
  ADD KEY `fk_mesas_usuario_encargado` (`fk_usuario_encargado`);

--
-- Indices de la tabla `metodos_pago`
--
ALTER TABLE `metodos_pago`
  ADD PRIMARY KEY (`pk_metodo_pago`),
  ADD UNIQUE KEY `uq_metodos_pago_metodo` (`metodo`);

--
-- Indices de la tabla `pedidos`
--
ALTER TABLE `pedidos`
  ADD PRIMARY KEY (`pk_pedido`),
  ADD UNIQUE KEY `uq_pedidos_cod_pedido` (`cod_pedido`),
  ADD KEY `fk_pedidos_mesa` (`fk_mesa`),
  ADD KEY `fk_pedidos_usuario` (`fk_usuario`);

--
-- Indices de la tabla `productos`
--
ALTER TABLE `productos`
  ADD PRIMARY KEY (`pk_producto`),
  ADD KEY `fk_productos_categoria` (`fk_categoria`);

--
-- Indices de la tabla `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`pk_rol`),
  ADD UNIQUE KEY `uq_roles_rol` (`rol`);

--
-- Indices de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  ADD PRIMARY KEY (`pk_usuario`),
  ADD UNIQUE KEY `uq_usuarios_correo` (`correo`),
  ADD UNIQUE KEY `uq_usuarios_google_id` (`google_id`),
  ADD KEY `fk_usuarios_rol` (`fk_rol`);

--
-- Indices de la tabla `ventas`
--
ALTER TABLE `ventas`
  ADD PRIMARY KEY (`pk_venta`),
  ADD UNIQUE KEY `uq_ventas_pedido` (`fk_pedido`),
  ADD KEY `fk_ventas_cajero` (`fk_cajero`),
  ADD KEY `fk_ventas_metodo_pago` (`fk_metodo_pago`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `bitacora`
--
ALTER TABLE `bitacora`
  MODIFY `pk_bitacora` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT de la tabla `categorias`
--
ALTER TABLE `categorias`
  MODIFY `pk_categoria` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT de la tabla `detalles_pedido`
--
ALTER TABLE `detalles_pedido`
  MODIFY `pk_detalle_pedido` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `mesas`
--
ALTER TABLE `mesas`
  MODIFY `pk_mesa` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `metodos_pago`
--
ALTER TABLE `metodos_pago`
  MODIFY `pk_metodo_pago` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `pedidos`
--
ALTER TABLE `pedidos`
  MODIFY `pk_pedido` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `productos`
--
ALTER TABLE `productos`
  MODIFY `pk_producto` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `roles`
--
ALTER TABLE `roles`
  MODIFY `pk_rol` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  MODIFY `pk_usuario` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `ventas`
--
ALTER TABLE `ventas`
  MODIFY `pk_venta` int(11) NOT NULL AUTO_INCREMENT;

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `bitacora`
--
ALTER TABLE `bitacora`
  ADD CONSTRAINT `fk_bitacora_usuario` FOREIGN KEY (`fk_usuario`) REFERENCES `usuarios` (`pk_usuario`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `detalles_pedido`
--
ALTER TABLE `detalles_pedido`
  ADD CONSTRAINT `fk_detalles_pedido_pedido` FOREIGN KEY (`fk_pedido`) REFERENCES `pedidos` (`pk_pedido`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_detalles_pedido_producto` FOREIGN KEY (`fk_producto`) REFERENCES `productos` (`pk_producto`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `mesas`
--
ALTER TABLE `mesas`
  ADD CONSTRAINT `fk_mesas_usuario_encargado` FOREIGN KEY (`fk_usuario_encargado`) REFERENCES `usuarios` (`pk_usuario`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `pedidos`
--
ALTER TABLE `pedidos`
  ADD CONSTRAINT `fk_pedidos_mesa` FOREIGN KEY (`fk_mesa`) REFERENCES `mesas` (`pk_mesa`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pedidos_usuario` FOREIGN KEY (`fk_usuario`) REFERENCES `usuarios` (`pk_usuario`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `productos`
--
ALTER TABLE `productos`
  ADD CONSTRAINT `fk_productos_categoria` FOREIGN KEY (`fk_categoria`) REFERENCES `categorias` (`pk_categoria`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `usuarios`
--
ALTER TABLE `usuarios`
  ADD CONSTRAINT `fk_usuarios_rol` FOREIGN KEY (`fk_rol`) REFERENCES `roles` (`pk_rol`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `ventas`
--
ALTER TABLE `ventas`
  ADD CONSTRAINT `fk_ventas_cajero` FOREIGN KEY (`fk_cajero`) REFERENCES `usuarios` (`pk_usuario`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_ventas_metodo_pago` FOREIGN KEY (`fk_metodo_pago`) REFERENCES `metodos_pago` (`pk_metodo_pago`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_ventas_pedido` FOREIGN KEY (`fk_pedido`) REFERENCES `pedidos` (`pk_pedido`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
