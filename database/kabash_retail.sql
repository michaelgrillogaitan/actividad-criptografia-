-- =============================================================
-- KABASH RETAIL · Script de instalación completo
-- Importar en phpMyAdmin sobre base de datos vacía o existente
-- Motor: MySQL 5.7+ / MariaDB 10.3+
-- Versión: 8 · incluye módulo Reservas de Espacios Comunes
-- =============================================================

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = '';

-- -------------------------------------------------------------
-- BASE DE DATOS
-- -------------------------------------------------------------
CREATE DATABASE IF NOT EXISTS kabash_retail
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE kabash_retail;

-- -------------------------------------------------------------
-- LIMPIEZA (orden inverso por FK)
-- -------------------------------------------------------------
DROP TABLE IF EXISTS reservas;
DROP TABLE IF EXISTS espacios_reserva;
DROP TABLE IF EXISTS votos_encuesta;
DROP TABLE IF EXISTS opciones_encuesta;
DROP TABLE IF EXISTS encuestas;
DROP TABLE IF EXISTS logs_auditoria;
DROP TABLE IF EXISTS comentarios_ticket;
DROP TABLE IF EXISTS tickets;
DROP TABLE IF EXISTS categorias_ticket;
DROP TABLE IF EXISTS noticias;
DROP TABLE IF EXISTS pagos;
DROP TABLE IF EXISTS facturas;
DROP TABLE IF EXISTS conceptos_cobro;
DROP TABLE IF EXISTS asignaciones_parqueadero;
DROP TABLE IF EXISTS parqueaderos;
DROP TABLE IF EXISTS zonas_parqueadero;
DROP TABLE IF EXISTS residentes_hogar;
DROP TABLE IF EXISTS historial_propiedad;
DROP TABLE IF EXISTS usuarios;
DROP TABLE IF EXISTS roles;
DROP TABLE IF EXISTS apartamentos;
DROP TABLE IF EXISTS torres;
DROP TABLE IF EXISTS parametros;
DROP VIEW  IF EXISTS v_residentes_activos;
DROP PROCEDURE IF EXISTS sp_archivar_antiguos;
DROP PROCEDURE IF EXISTS sp_generar_facturas_mes;

-- -------------------------------------------------------------
-- 1. PARÁMETROS GLOBALES
-- -------------------------------------------------------------
CREATE TABLE parametros (
    id             INT UNSIGNED   AUTO_INCREMENT PRIMARY KEY,
    clave          VARCHAR(80)    NOT NULL UNIQUE,
    valor          DECIMAL(15,4)  NOT NULL,
    descripcion    VARCHAR(255),
    actualizado_en TIMESTAMP      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO parametros (clave, valor, descripcion) VALUES
    ('cargo_administracion',    300000.0000, 'Cuota mensual de administración'),
    ('tasa_interes_mora',            0.0200, 'Tasa mensual de mora (2%)'),
    ('tope_legal_mora',              0.0150, 'Tope legal diario de mora'),
    ('dias_pago',                   30.0000, 'Días desde la generación para pagar la factura'),
    ('cargo_parqueadero_carro',  80000.0000, 'Cobro mensual parqueadero carro'),
    ('cargo_parqueadero_moto',   50000.0000, 'Cobro mensual parqueadero moto'),
    ('cargo_parqueadero_ambos', 130000.0000, 'Cobro mensual parqueadero carro + moto'),
    ('dias_descuento_puntual',       0.0000, 'Días desde generación en que aplica descuento por pago puntual (0 = desactivado)'),
    ('descuento_puntual',            0.0000, 'Monto fijo a descontar si el pago se realiza dentro del plazo puntual');

-- -------------------------------------------------------------
-- 2. TORRES Y APARTAMENTOS
-- -------------------------------------------------------------
CREATE TABLE torres (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre    VARCHAR(50)  NOT NULL,
    pisos     TINYINT      NOT NULL DEFAULT 1,
    creado_en TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE apartamentos (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    torre_id    INT UNSIGNED NOT NULL,
    numero      VARCHAR(10)  NOT NULL,
    area_m2     DECIMAL(8,2),
    coeficiente DECIMAL(8,6) DEFAULT 1.000000,
    activo      TINYINT(1)   DEFAULT 1,
    UNIQUE KEY uk_torre_apto (torre_id, numero),
    FOREIGN KEY (torre_id) REFERENCES torres(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------
-- 3. ROLES Y USUARIOS
-- -------------------------------------------------------------
CREATE TABLE roles (
    id     TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(30) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO roles (nombre) VALUES
    ('titular'),
    ('administrador'),
    ('contador'),
    ('celador'),
    ('convivencia');

CREATE TABLE usuarios (
    id                  INT UNSIGNED     AUTO_INCREMENT PRIMARY KEY,
    rol_id              TINYINT UNSIGNED NOT NULL,
    nombre              VARCHAR(80)      NOT NULL,
    apellido            VARCHAR(80)      NOT NULL,
    email               VARCHAR(120)     NOT NULL UNIQUE,
    telefono            VARCHAR(20)      DEFAULT NULL,
    documento_identidad VARCHAR(20)      NOT NULL DEFAULT '',
    password_hash       VARCHAR(255)     NOT NULL,
    activo              TINYINT(1)       DEFAULT 1,
    dia_cobro           TINYINT UNSIGNED DEFAULT NULL COMMENT 'Día del mes (1-28) en que se genera la factura automáticamente',
    tipo_vehiculo       ENUM('ninguno','carro','moto','ambos') NOT NULL DEFAULT 'ninguno',
    placa_vehiculo      VARCHAR(20)      DEFAULT NULL,
    creado_en           TIMESTAMP        DEFAULT CURRENT_TIMESTAMP,
    actualizado_en      TIMESTAMP        DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (rol_id) REFERENCES roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historial de propiedad — registro permanente, nunca se elimina
CREATE TABLE historial_propiedad (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id       INT UNSIGNED NOT NULL,
    apartamento_id   INT UNSIGNED NOT NULL,
    tipo_relacion    ENUM('propietario','arrendatario') NOT NULL,
    monto_arriendo   DECIMAL(12,2) DEFAULT NULL,
    tipo_parqueadero ENUM('ninguno','carro','moto','ambos') NOT NULL DEFAULT 'ninguno',
    fecha_inicio     DATE         NOT NULL,
    fecha_fin        DATE         DEFAULT NULL COMMENT 'NULL = relación activa',
    registrado_por   INT UNSIGNED DEFAULT NULL COMMENT 'id del admin que registró',
    creado_en        TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id)     REFERENCES usuarios(id),
    FOREIGN KEY (apartamento_id) REFERENCES apartamentos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE VIEW v_residentes_activos AS
    SELECT hp.*, u.nombre, u.apellido, u.email,
           t.nombre AS torre, a.numero AS apartamento
    FROM historial_propiedad hp
    JOIN usuarios     u ON u.id = hp.usuario_id
    JOIN apartamentos a ON a.id = hp.apartamento_id
    JOIN torres       t ON t.id = a.torre_id
    WHERE hp.fecha_fin IS NULL;

-- Residentes del hogar registrados por el titular
CREATE TABLE residentes_hogar (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titular_id          INT UNSIGNED NOT NULL,
    apartamento_id      INT UNSIGNED NOT NULL,
    nombre              VARCHAR(80)  NOT NULL,
    apellido            VARCHAR(80)  NOT NULL,
    documento_identidad VARCHAR(20)  NOT NULL,
    telefono            VARCHAR(20)  DEFAULT NULL,
    activo              TINYINT(1)   DEFAULT 1,
    creado_en           TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (titular_id)     REFERENCES usuarios(id),
    FOREIGN KEY (apartamento_id) REFERENCES apartamentos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------
-- 4. ZONAS Y PARQUEADEROS
-- -------------------------------------------------------------
CREATE TABLE zonas_parqueadero (
    id        INT UNSIGNED         AUTO_INCREMENT PRIMARY KEY,
    nombre    VARCHAR(80)          NOT NULL,
    tipo      ENUM('carro','moto') NOT NULL,
    activo    TINYINT(1)           DEFAULT 1,
    creado_en TIMESTAMP            DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE parqueaderos (
    id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    zona_id INT UNSIGNED NOT NULL,
    numero  VARCHAR(20)  NOT NULL,
    activo  TINYINT(1)   DEFAULT 1,
    FOREIGN KEY (zona_id) REFERENCES zonas_parqueadero(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE asignaciones_parqueadero (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parqueadero_id  INT UNSIGNED NOT NULL,
    usuario_id      INT UNSIGNED NOT NULL,
    fecha_inicio    DATE         NOT NULL,
    fecha_fin       DATE         DEFAULT NULL,
    asignado_por    INT UNSIGNED DEFAULT NULL,
    tipo_asignacion ENUM('manual','sorteo') NOT NULL DEFAULT 'manual',
    creado_en       TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parqueadero_id) REFERENCES parqueaderos(id),
    FOREIGN KEY (usuario_id)     REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------
-- 5. CONCEPTOS DE COBRO Y FACTURAS
-- -------------------------------------------------------------
CREATE TABLE conceptos_cobro (
    id            INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    nombre        VARCHAR(80)   NOT NULL,
    tipo          ENUM('administracion','arriendo','multa','cuota_extraordinaria','parqueadero') NOT NULL,
    aplica_mora   TINYINT(1)    DEFAULT 1,
    activo        TINYINT(1)    DEFAULT 1,
    valor_defecto DECIMAL(12,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO conceptos_cobro (nombre, tipo, aplica_mora) VALUES
    ('Cuota de Administración',  'administracion',       1),
    ('Multa por ruido',          'multa',                1),
    ('Cuota Extraordinaria',     'cuota_extraordinaria', 1),
    ('Parqueadero Carro',        'parqueadero',          0),
    ('Parqueadero Moto',         'parqueadero',          0),
    ('Parqueadero Carro + Moto', 'parqueadero',          0);

CREATE TABLE facturas (
    id               INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    usuario_id       INT UNSIGNED  NOT NULL,
    apartamento_id   INT UNSIGNED  NOT NULL,
    concepto_id      INT UNSIGNED  NOT NULL,
    periodo          DATE          NOT NULL COMMENT 'Primer día del período (ej: 2025-06-01)',
    monto_base       DECIMAL(12,2) NOT NULL,
    cargo_gestion    DECIMAL(12,2) NOT NULL DEFAULT 1000.00,
    mora_acumulada   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total            DECIMAL(12,2) GENERATED ALWAYS AS (monto_base + cargo_gestion + mora_acumulada) STORED,
    fecha_limite     DATE          NOT NULL,
    estado           ENUM('pagado','pendiente','mora') NOT NULL DEFAULT 'pendiente',
    status_archivado TINYINT(1)    DEFAULT 0,
    generada_auto    TINYINT(1)    DEFAULT 0,
    creado_en        TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
    actualizado_en   TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id)     REFERENCES usuarios(id),
    FOREIGN KEY (apartamento_id) REFERENCES apartamentos(id),
    FOREIGN KEY (concepto_id)    REFERENCES conceptos_cobro(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pagos (
    id              INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    factura_id      INT UNSIGNED  NOT NULL,
    usuario_id      INT UNSIGNED  NOT NULL,
    monto_pagado    DECIMAL(12,2) NOT NULL,
    metodo          ENUM('efectivo','transferencia','pasarela') NOT NULL DEFAULT 'transferencia',
    referencia      VARCHAR(100)  DEFAULT NULL,
    comprobante_url VARCHAR(255)  DEFAULT NULL,
    fecha_pago      TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
    registrado_por  INT UNSIGNED  DEFAULT NULL COMMENT 'admin que confirmó el pago',
    FOREIGN KEY (factura_id) REFERENCES facturas(id),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------
-- 6. TICKETS DE INCIDENCIAS
-- -------------------------------------------------------------
CREATE TABLE categorias_ticket (
    id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    rol    ENUM('titular','celador') NOT NULL DEFAULT 'titular'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO categorias_ticket (nombre, rol) VALUES
    ('Solicitud ingreso de trasteo', 'titular'),
    ('Solicitud salida de muebles, electrodomésticos u otros', 'titular'),
    ('Solicitud alquiler salón social', 'titular'),
    ('Reportar novedad en zonas comunes', 'titular'),
    ('Solicitud de mantenimiento interno del apartamento', 'titular'),
    ('Reporte de daños estructurales o filtraciones', 'titular'),
    ('Autorización ingreso de técnicos o proveedores', 'titular'),
    ('Solicitud de paz y salvo', 'titular'),
    ('Solicitud certificado de residencia', 'titular'),
    ('Solicitud copia de factura o estado de cuenta', 'titular'),
    ('Solicitud acuerdo de pago', 'titular'),
    ('Registro o actualización de vehículo', 'titular'),
    ('Reporte de vehículo desconocido', 'titular'),
    ('Solicitud cambio de parqueadero', 'titular'),
    ('Registro de mascota', 'titular'),
    ('Reporte de incidente con mascota', 'titular'),
    ('Queja relacionada con mascotas', 'titular'),
    ('Reporte de ruido excesivo', 'titular'),
    ('Reporte de comportamiento inadecuado', 'titular'),
    ('Conflictos entre vecinos', 'titular'),
    ('Reporte de paquete no entregado', 'titular'),
    ('Reportar queja o reclamo', 'titular'),
    ('Enviar sugerencia o propuesta de mejora', 'titular'),
    ('Otros', 'titular'),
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

CREATE TABLE tickets (
    id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    creado_por            INT UNSIGNED NOT NULL,
    categoria_id          INT UNSIGNED NOT NULL,
    apartamento_id        INT UNSIGNED DEFAULT NULL,
    titulo                VARCHAR(120) NOT NULL,
    descripcion           TEXT         NOT NULL,
    evidencia_url         VARCHAR(255) DEFAULT NULL,
    estado                ENUM('abierto','en_proceso','cerrado') NOT NULL DEFAULT 'abierto',
    prioridad             ENUM('baja','media','alta')            NOT NULL DEFAULT 'media',
    asignado_a            INT UNSIGNED DEFAULT NULL COMMENT 'admin o celador responsable',
    reenviado_convivencia TINYINT(1)   NOT NULL DEFAULT 0,
    status_archivado      TINYINT(1)   DEFAULT 0,
    cerrado_en            TIMESTAMP    NULL DEFAULT NULL,
    creado_en             TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    actualizado_en        TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (creado_por)     REFERENCES usuarios(id),
    FOREIGN KEY (categoria_id)   REFERENCES categorias_ticket(id),
    FOREIGN KEY (apartamento_id) REFERENCES apartamentos(id),
    FOREIGN KEY (asignado_a)     REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE comentarios_ticket (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id  INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    comentario TEXT         NOT NULL,
    creado_en  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id)  REFERENCES tickets(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------
-- 7. NOTICIAS / COMUNICADOS
-- -------------------------------------------------------------
CREATE TABLE noticias (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    autor_id   INT UNSIGNED NOT NULL,
    titulo     VARCHAR(150) NOT NULL,
    contenido  TEXT         NOT NULL,
    imagen_url VARCHAR(255) DEFAULT NULL,
    publicado  TINYINT(1)   DEFAULT 1,
    creado_en  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (autor_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------
-- 8. AUDITORÍA
-- -------------------------------------------------------------
CREATE TABLE logs_auditoria (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_admin       INT UNSIGNED    DEFAULT NULL COMMENT 'NULL = acción automática del sistema',
    accion         VARCHAR(120)    NOT NULL,
    tabla_afectada VARCHAR(60)     DEFAULT NULL,
    registro_id    INT UNSIGNED    DEFAULT NULL,
    monto_anterior DECIMAL(12,2)   DEFAULT NULL,
    monto_nuevo    DECIMAL(12,2)   DEFAULT NULL,
    datos_json     JSON            DEFAULT NULL,
    ip_origen      VARCHAR(45)     DEFAULT NULL,
    fecha          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_admin) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------
-- 9. ENCUESTAS MASIVAS
-- -------------------------------------------------------------
CREATE TABLE encuestas (
    id           INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    codigo       VARCHAR(20)   UNIQUE,
    titulo       VARCHAR(255)  NOT NULL,
    pregunta     TEXT          NOT NULL,
    tipo         ENUM('opcion_multiple','si_no','calificacion') NOT NULL DEFAULT 'opcion_multiple',
    estado       ENUM('activa','cerrada','programada')           NOT NULL DEFAULT 'activa',
    destinatario ENUM('todo','torre')                            NOT NULL DEFAULT 'todo',
    torre_id     INT UNSIGNED  NULL COMMENT 'NULL = todo el conjunto',
    fecha_inicio DATE          NULL,
    fecha_cierre DATE          NOT NULL,
    creado_en    TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (torre_id) REFERENCES torres(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE opciones_encuesta (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    encuesta_id INT UNSIGNED NOT NULL,
    texto       VARCHAR(255) NOT NULL,
    FOREIGN KEY (encuesta_id) REFERENCES encuestas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE votos_encuesta (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    encuesta_id INT UNSIGNED NOT NULL,
    opcion_id   INT UNSIGNED NULL COMMENT 'NULL = texto libre o calificación',
    usuario_id  INT UNSIGNED NOT NULL,
    votado_en   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY voto_unico (encuesta_id, usuario_id),
    FOREIGN KEY (encuesta_id) REFERENCES encuestas(id) ON DELETE CASCADE,
    FOREIGN KEY (opcion_id)   REFERENCES opciones_encuesta(id) ON DELETE SET NULL,
    FOREIGN KEY (usuario_id)  REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------
-- 10. RESERVAS DE ESPACIOS COMUNES
-- -------------------------------------------------------------
CREATE TABLE espacios_reserva (
    id          INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    nombre      VARCHAR(100)  NOT NULL,
    descripcion TEXT          DEFAULT NULL,
    activo      TINYINT(1)    NOT NULL DEFAULT 1,
    creado_en   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO espacios_reserva (nombre, descripcion) VALUES
    ('Salón Social',  'Salón disponible para eventos y reuniones'),
    ('Zona BBQ',      'Zona de parrilla y asados'),
    ('Cancha Deportiva', 'Cancha múltiple (fútbol, microfútbol, voleibol)'),
    ('Piscina',       'Piscina del conjunto residencial');

CREATE TABLE reservas (
    id            INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    espacio_id    INT UNSIGNED  NOT NULL,
    usuario_id    INT UNSIGNED  NOT NULL,
    fecha_reserva DATE          NOT NULL,
    hora_inicio   TIME          NOT NULL,
    hora_fin      TIME          NOT NULL,
    estado        ENUM('activa','cancelada') NOT NULL DEFAULT 'activa',
    creado_en     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (espacio_id) REFERENCES espacios_reserva(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------
-- 11. PROCEDIMIENTOS ALMACENADOS
-- -------------------------------------------------------------
DELIMITER $$

CREATE PROCEDURE sp_archivar_antiguos()
BEGIN
    UPDATE facturas SET status_archivado = 1
    WHERE status_archivado = 0
      AND creado_en < DATE_SUB(NOW(), INTERVAL 4 MONTH);

    UPDATE tickets SET status_archivado = 1
    WHERE status_archivado = 0
      AND creado_en < DATE_SUB(NOW(), INTERVAL 4 MONTH);
END$$

CREATE PROCEDURE sp_generar_facturas_mes(IN p_periodo DATE)
BEGIN
    DECLARE v_cargo DECIMAL(12,2);
    SELECT valor INTO v_cargo FROM parametros WHERE clave = 'cargo_administracion';

    INSERT INTO facturas
        (usuario_id, apartamento_id, concepto_id, periodo, monto_base, cargo_gestion, fecha_limite, generada_auto)
    SELECT ra.usuario_id, ra.apartamento_id, 1, p_periodo, v_cargo, 1000, LAST_DAY(p_periodo), 1
    FROM v_residentes_activos ra
    WHERE NOT EXISTS (
        SELECT 1 FROM facturas f
        WHERE f.usuario_id     = ra.usuario_id
          AND f.apartamento_id = ra.apartamento_id
          AND f.periodo        = p_periodo
          AND f.concepto_id    = 1
    );
END$$

DELIMITER ;

-- -------------------------------------------------------------
-- 12. USUARIO ADMINISTRADOR INICIAL
-- Correo:   admin@kabash.com
-- Password: Admin@2025
-- -------------------------------------------------------------
INSERT INTO usuarios (rol_id, nombre, apellido, email, documento_identidad, password_hash) VALUES
    (2, 'Super', 'Admin', 'admin@kabash.com', '000000000',
     '$2y$12$ILFJrJ3.ft62AmLjlUeKHujMTYLJTqQS/Zu6FtVuDzLFSviEo2BZ2');

SET FOREIGN_KEY_CHECKS = 1;
