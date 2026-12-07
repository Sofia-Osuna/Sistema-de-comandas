DROP PROCEDURE IF EXISTS listar_usuarios;
DELIMITER $$
CREATE PROCEDURE listar_usuarios ()
BEGIN
    SELECT u.pk_usuario, u.nombres, u.apellido_paterno, u.apellido_materno,
           u.correo, u.estatus, u.bloqueado_hasta, u.ultimo_acceso, r.rol
    FROM usuarios u
    INNER JOIN roles r ON u.fk_rol = r.pk_rol
    ORDER BY u.pk_usuario ASC;
END $$
DELIMITER ;

DROP PROCEDURE IF EXISTS obtener_usuario_por_id;
DELIMITER $$
CREATE PROCEDURE obtener_usuario_por_id (IN p_pk_usuario INT)
BEGIN
    SELECT u.pk_usuario, u.fk_rol, u.nombres, u.apellido_paterno,
           u.apellido_materno, u.correo, u.password_hash, u.google_id,
           u.estatus, u.intentos_fallidos, u.bloqueado_hasta,
           u.ultimo_acceso, r.rol
    FROM usuarios u
    INNER JOIN roles r ON u.fk_rol = r.pk_rol
    WHERE u.pk_usuario = p_pk_usuario
    LIMIT 1;
END $$
DELIMITER ;

DROP PROCEDURE IF EXISTS listar_roles;
DELIMITER $$
CREATE PROCEDURE listar_roles ()
BEGIN
    SELECT pk_rol, rol
    FROM roles
    ORDER BY pk_rol ASC;
END $$
DELIMITER ;

DROP PROCEDURE IF EXISTS existe_usuario_correo;
DELIMITER $$
CREATE PROCEDURE existe_usuario_correo (
    IN p_correo VARCHAR(100),
    IN p_excluir_id INT
)
BEGIN
    SELECT COUNT(*) AS existe
    FROM usuarios
    WHERE correo = p_correo
      AND pk_usuario <> p_excluir_id;
END $$
DELIMITER ;

DROP PROCEDURE IF EXISTS actualizar_perfil_usuario;
DELIMITER $$
CREATE PROCEDURE actualizar_perfil_usuario (
    IN p_pk_usuario INT,
    IN p_nombres VARCHAR(50),
    IN p_apellido_paterno VARCHAR(40),
    IN p_apellido_materno VARCHAR(40),
    IN p_correo VARCHAR(100)
)
BEGIN
    UPDATE usuarios
    SET nombres = p_nombres,
        apellido_paterno = p_apellido_paterno,
        apellido_materno = p_apellido_materno,
        correo = p_correo
    WHERE pk_usuario = p_pk_usuario;
END $$
DELIMITER ;

DROP PROCEDURE IF EXISTS actualizar_password_usuario;
DELIMITER $$
CREATE PROCEDURE actualizar_password_usuario (
    IN p_pk_usuario INT,
    IN p_password_hash VARCHAR(255)
)
BEGIN
    UPDATE usuarios
    SET password_hash = p_password_hash,
        intentos_fallidos = 0,
        bloqueado_hasta = NULL
    WHERE pk_usuario = p_pk_usuario;
END $$
DELIMITER ;

DROP PROCEDURE IF EXISTS cambiar_estatus_usuario;
DELIMITER $$
CREATE PROCEDURE cambiar_estatus_usuario (
    IN p_pk_usuario INT,
    IN p_estatus CHAR(1)
)
BEGIN
    UPDATE usuarios
    SET estatus = p_estatus
    WHERE pk_usuario = p_pk_usuario;
END $$
DELIMITER ;

DROP PROCEDURE IF EXISTS desbloquear_usuario;
DELIMITER $$
CREATE PROCEDURE desbloquear_usuario (IN p_pk_usuario INT)
BEGIN
    UPDATE usuarios
    SET intentos_fallidos = 0,
        bloqueado_hasta = NULL
    WHERE pk_usuario = p_pk_usuario;
END $$
DELIMITER ;