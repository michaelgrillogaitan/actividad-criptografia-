-- =============================================================
-- KABASH RETAIL - Script SQL Inicial
-- MySQL / MariaDB
-- =============================================================

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

CREATE DATABASE IF NOT EXISTS kabash_retail CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE kabash_retail;

-- -------------------------------------------------------------
-- 1. PARÁMETROS GLOBALES (evita hard-coding)
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS parametros (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clave         VARCHAR(80)    NOT NULL UNIQUE,
    valor         DECIMAL(15,4)  NOT NULL,
    descripcion   VARCHAR(255),
    actualizado_en TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO parametros (clave, valor, descripcion) VALUES
    ('cargo_administracion', 1000.0000, 'Cargo fijo mensual de gestión'),
    ('tasa_interes_mora',       0.0200, 'Tasa mensual de mora (2%)'),
    ('tope_legal_mora',         0.0150, 'Tope legal diario de mora');

-- -------------------------------------------------------------
-- 2. TORRES Y APARTAMENTOS
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS torres (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre      VARCHAR(50)  NOT NULL,
    pisos       TINYINT      NOT NULL DEFAULT 1,
    creado_en   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS apartamentos (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    torre_id    INT UNSIGNED NOT NULL,
    numero      VARCHAR(10)  NOT NULL,
    area_m2     DECIMAL(8,2),
    coeficiente DECIMAL(8,6) DEFAULT 1.000000 COMMENT 'Coeficiente de copropiedad',
    activo      TINYINT(1)   DEFAULT 1,
    UNIQUE KEY uk_torre_apto (torre_id, numero),
    FOREIGN KEY (torre_id) REFERENCES torres(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- 3. USUARIOS
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS roles (
    id     TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(30) NOT NULL UNIQUE
) ENGINE=InnoDB;

INSERT INTO roles (nombre) VALUES ('residente'), ('administrador'), ('contador'), ('celador'), ('convivencia');

CREATE TABLE IF NOT EXISTS usuarios (
    id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    rol_id               TINYINT UNSIGNED NOT NULL,
    nombre               VARCHAR(80)  NOT NULL,
    apellido             VARCHAR(80)  NOT NULL,
    email                VARCHAR(120) NOT NULL UNIQUE,
    telefono             VARCHAR(20),
    documento_identidad  VARCHAR(20)  NOT NULL DEFAULT '',
    password_hash        VARCHAR(255) NOT NULL,
    activo               TINYINT(1)   DEFAULT 1,
    creado_en            TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    actualizado_en       TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (rol_id) REFERENCES roles(id)
) ENGINE=InnoDB;

-- Migración para bases de datos existentes:
-- ALTER TABLE usuarios ADD COLUMN documento_identidad VARCHAR(20) NOT NULL DEFAULT '' AFTER telefono;

-- Historial de propiedad — nunca se elimina (persistencia permanente)
CREATE TABLE IF NOT EXISTS historial_propiedad (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id      INT UNSIGNED NOT NULL,
    apartamento_id  INT UNSIGNED NOT NULL,
    tipo_relacion   ENUM('propietario','arrendatario') NOT NULL,
    monto_arriendo  DECIMAL(12,2) DEFAULT NULL COMMENT 'Valor mensual del arriendo (solo arrendatarios)',
    fecha_inicio    DATE NOT NULL,
    fecha_fin       DATE DEFAULT NULL COMMENT 'NULL = relación activa',
    registrado_por  INT UNSIGNED COMMENT 'id del admin que registró',
    creado_en       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id)     REFERENCES usuarios(id),
    FOREIGN KEY (apartamento_id) REFERENCES apartamentos(id)
) ENGINE=InnoDB;

-- Vista de residentes activos (alias rápido)
CREATE OR REPLACE VIEW v_residentes_activos AS
    SELECT hp.*, u.nombre, u.apellido, u.email,
           t.nombre AS torre, a.numero AS apartamento
    FROM historial_propiedad hp
    JOIN usuarios     u ON u.id = hp.usuario_id
    JOIN apartamentos a ON a.id = hp.apartamento_id
    JOIN torres       t ON t.id = a.torre_id
    WHERE hp.fecha_fin IS NULL;

-- -------------------------------------------------------------
-- 4. CATEGORÍAS Y CONCEPTOS DE COBRO
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS conceptos_cobro (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre         VARCHAR(80) NOT NULL,
    tipo           ENUM('administracion','arriendo','multa','cuota_extraordinaria') NOT NULL,
    aplica_mora    TINYINT(1)  DEFAULT 1,
    activo         TINYINT(1)  DEFAULT 1,
    valor_defecto  DECIMAL(12,2) DEFAULT NULL
) ENGINE=InnoDB;

INSERT INTO conceptos_cobro (nombre, tipo, aplica_mora) VALUES
    ('Cuota de Administración', 'administracion', 1),
    ('Arriendo',                'arriendo',       1),
    ('Multa por ruido',         'multa',          1),
    ('Cuota Extraordinaria',    'cuota_extraordinaria', 1);

-- -------------------------------------------------------------
-- 5. FACTURAS Y PAGOS
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS facturas (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id      INT UNSIGNED NOT NULL,
    apartamento_id  INT UNSIGNED NOT NULL,
    concepto_id     INT UNSIGNED NOT NULL,
    periodo         DATE         NOT NULL COMMENT 'Primer día del período (ej: 2025-05-01)',
    monto_base      DECIMAL(12,2) NOT NULL,
    cargo_gestion   DECIMAL(12,2) NOT NULL DEFAULT 1000.00,
    mora_acumulada  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total           DECIMAL(12,2) GENERATED ALWAYS AS (monto_base + cargo_gestion + mora_acumulada) STORED,
    fecha_limite    DATE NOT NULL,
    estado          ENUM('pagado','pendiente','mora') NOT NULL DEFAULT 'pendiente',
    status_archivado TINYINT(1)   DEFAULT 0 COMMENT '1 si supera 4 meses',
    generada_auto   TINYINT(1)   DEFAULT 0,
    creado_en       TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    actualizado_en  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id)     REFERENCES usuarios(id),
    FOREIGN KEY (apartamento_id) REFERENCES apartamentos(id),
    FOREIGN KEY (concepto_id)    REFERENCES conceptos_cobro(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pagos (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    factura_id      INT UNSIGNED NOT NULL,
    usuario_id      INT UNSIGNED NOT NULL,
    monto_pagado    DECIMAL(12,2) NOT NULL,
    metodo          ENUM('efectivo','transferencia','pasarela') NOT NULL DEFAULT 'transferencia',
    referencia      VARCHAR(100),
    comprobante_url VARCHAR(255),
    fecha_pago      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    registrado_por  INT UNSIGNED COMMENT 'admin que confirmó el pago manual',
    FOREIGN KEY (factura_id)  REFERENCES facturas(id),
    FOREIGN KEY (usuario_id)  REFERENCES usuarios(id)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- 6. TICKETS DE INCIDENCIAS
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS categorias_ticket (
    id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    rol    ENUM('residente','celador') NOT NULL DEFAULT 'residente'
) ENGINE=InnoDB;

INSERT INTO categorias_ticket (nombre, rol) VALUES
    ('Solicitud ingreso de trasteo', 'residente'),
    ('Solicitud salida de muebles, electrodomésticos u otros', 'residente'),
    ('Solicitud alquiler salón social', 'residente'),
    ('Reportar novedad en zonas comunes', 'residente'),
    ('Solicitud de mantenimiento interno del apartamento', 'residente'),
    ('Reporte de daños estructurales o filtraciones', 'residente'),
    ('Autorización ingreso de técnicos o proveedores', 'residente'),
    ('Solicitud de paz y salvo', 'residente'),
    ('Solicitud certificado de residencia', 'residente'),
    ('Solicitud copia de factura o estado de cuenta', 'residente'),
    ('Solicitud acuerdo de pago', 'residente'),
    ('Registro o actualización de vehículo', 'residente'),
    ('Reporte de vehículo desconocido', 'residente'),
    ('Solicitud cambio de parqueadero', 'residente'),
    ('Registro de mascota', 'residente'),
    ('Reporte de incidente con mascota', 'residente'),
    ('Queja relacionada con mascotas', 'residente'),
    ('Reporte de ruido excesivo', 'residente'),
    ('Reporte de comportamiento inadecuado', 'residente'),
    ('Conflictos entre vecinos', 'residente'),
    ('Reporte de paquete no entregado', 'residente'),
    ('Reportar queja o reclamo', 'residente'),
    ('Enviar sugerencia o propuesta de mejora', 'residente'),
    ('Otros', 'residente'),
    ('Llamado de atención por ruido excesivo', 'celador'),
    ('Pelea o conflicto entre vecinos', 'celador'),
    ('Daño a zonas comunes', 'celador'),
    ('Comportamiento inadecuado de residentes o visitantes', 'celador'),
    ('Consumo de alcohol en zonas no permitidas', 'celador'),
    ('Uso indebido de zonas comunes', 'celador'),
    ('Mascota sin correa o sin control', 'celador'),
    ('Incidente con mascota', 'celador'),
    ('Vehículo mal parqueado', 'celador'),
    ('Vehículo no autorizado', 'celador'),
    ('Obstrucción de parqueadero o zona de circulación', 'celador'),
    ('Persona sospechosa dentro del conjunto', 'celador'),
    ('Visitante no autorizado', 'celador'),
    ('Domiciliario o proveedor no autorizado', 'celador'),
    ('Puerta, reja o acceso abierto indebidamente', 'celador'),
    ('Falla en cámaras de seguridad', 'celador'),
    ('Falla en iluminación de zonas comunes', 'celador'),
    ('Falla en ascensor', 'celador'),
    ('Fuga de agua o filtración visible', 'celador'),
    ('Emergencia médica', 'celador'),
    ('Incidente de seguridad', 'celador'),
    ('Hurto o intento de hurto', 'celador'),
    ('Daño en cerraduras, puertas o accesos', 'celador'),
    ('Basura o escombros en zonas comunes', 'celador'),
    ('Mal manejo de residuos', 'celador'),
    ('Reporte de trasteo no autorizado', 'celador'),
    ('Reporte de mudanza fuera de horario', 'celador'),
    ('Alteración del orden público', 'celador'),
    ('Reporte de objeto abandonado', 'celador'),
    ('Novedad general de turno', 'celador'),
    ('Otros', 'celador');

CREATE TABLE IF NOT EXISTS tickets (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    creado_por      INT UNSIGNED NOT NULL,
    categoria_id    INT UNSIGNED NOT NULL,
    apartamento_id  INT UNSIGNED,
    titulo          VARCHAR(120) NOT NULL,
    descripcion     TEXT         NOT NULL,
    evidencia_url   VARCHAR(255),
    estado          ENUM('abierto','en_proceso','cerrado') NOT NULL DEFAULT 'abierto',
    prioridad       ENUM('baja','media','alta') NOT NULL DEFAULT 'media',
    asignado_a           INT UNSIGNED COMMENT 'admin o celador responsable',
    reenviado_convivencia TINYINT(1) NOT NULL DEFAULT 0,
    status_archivado TINYINT(1)  DEFAULT 0,
    cerrado_en      TIMESTAMP    NULL,
    creado_en       TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    actualizado_en  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (creado_por)     REFERENCES usuarios(id),
    FOREIGN KEY (categoria_id)   REFERENCES categorias_ticket(id),
    FOREIGN KEY (apartamento_id) REFERENCES apartamentos(id),
    FOREIGN KEY (asignado_a)     REFERENCES usuarios(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS comentarios_ticket (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id   INT UNSIGNED NOT NULL,
    usuario_id  INT UNSIGNED NOT NULL,
    comentario  TEXT         NOT NULL,
    creado_en   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id)  REFERENCES tickets(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- 7. NOTICIAS / COMUNICADOS
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS noticias (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    autor_id    INT UNSIGNED NOT NULL,
    titulo      VARCHAR(150) NOT NULL,
    contenido   TEXT         NOT NULL,
    imagen_url  VARCHAR(255) DEFAULT NULL,
    publicado   TINYINT(1)   DEFAULT 1,
    creado_en   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (autor_id) REFERENCES usuarios(id)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- 8. AUDITORÍA
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS logs_auditoria (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_admin        INT UNSIGNED     NOT NULL,
    accion          VARCHAR(120)     NOT NULL,
    tabla_afectada  VARCHAR(60),
    registro_id     INT UNSIGNED,
    monto_anterior  DECIMAL(12,2)    DEFAULT NULL,
    monto_nuevo     DECIMAL(12,2)    DEFAULT NULL,
    datos_json      JSON             DEFAULT NULL COMMENT 'Snapshot adicional del cambio',
    ip_origen       VARCHAR(45),
    fecha           TIMESTAMP        DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_admin) REFERENCES usuarios(id)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- 9. PROCEDIMIENTOS ALMACENADOS
-- -------------------------------------------------------------
DELIMITER $$

-- Archiva facturas y tickets con más de 4 meses
CREATE PROCEDURE IF NOT EXISTS sp_archivar_antiguos()
BEGIN
    UPDATE facturas
       SET status_archivado = 1
     WHERE status_archivado = 0
       AND creado_en < DATE_SUB(NOW(), INTERVAL 4 MONTH);

    UPDATE tickets
       SET status_archivado = 1
     WHERE status_archivado = 0
       AND creado_en < DATE_SUB(NOW(), INTERVAL 4 MONTH);
END$$

-- Genera facturas mensuales de administración solo para arrendatarios activos
CREATE PROCEDURE IF NOT EXISTS sp_generar_facturas_mes(IN p_periodo DATE)
BEGIN
    DECLARE v_cargo DECIMAL(12,2);
    SELECT valor INTO v_cargo FROM parametros WHERE clave = 'cargo_administracion';

    INSERT INTO facturas (usuario_id, apartamento_id, concepto_id, periodo, monto_base, cargo_gestion, fecha_limite, generada_auto)
    SELECT
        ra.usuario_id,
        ra.apartamento_id,
        1 AS concepto_id,
        p_periodo,
        v_cargo,
        v_cargo,
        LAST_DAY(p_periodo),
        1
    FROM v_residentes_activos ra
    WHERE ra.tipo_relacion = 'arrendatario'
      AND NOT EXISTS (
        SELECT 1 FROM facturas f
         WHERE f.usuario_id     = ra.usuario_id
           AND f.apartamento_id = ra.apartamento_id
           AND f.periodo        = p_periodo
           AND f.concepto_id    = 1
    );
END$$

DELIMITER ;

-- -------------------------------------------------------------
-- 10. USUARIO ADMINISTRADOR INICIAL (password: Admin@2025)
-- -------------------------------------------------------------
INSERT INTO usuarios (rol_id, nombre, apellido, email, documento_identidad, password_hash) VALUES
    (2, 'Super', 'Admin', 'admin@kabash.com', '000000000',
     '$2y$12$vbaYBDK436RUlNH5Xqind.jPgIDd3C0TyWNRXwHLA/prNyV7k5CxS');

SET FOREIGN_KEY_CHECKS = 1;
