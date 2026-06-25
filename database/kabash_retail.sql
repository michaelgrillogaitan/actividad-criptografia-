-- =============================================================
--  HABBIT · Script de instalación completo
--  Motor: MySQL 5.7+ / MariaDB 10.3+
--  Versión: v9 · incluye todas las migraciones v3–v9
--  Compatible con phpMyAdmin (sin DELIMITER)
-- =============================================================
--  INSTRUCCIONES:
--  1. Abre phpMyAdmin
--  2. Crea una BD vacía llamada "habbit" (o deja que el script la cree)
--  3. Ve a la pestaña "Importar" desde el nivel raíz (sin BD seleccionada)
--  4. Selecciona este archivo y haz clic en "Continuar"
--
--  COLUMNAS DE MIGRACIONES YA INCLUIDAS EN ESTE SCRIPT:
--  · usuarios:            dia_cobro, tipo_vehiculo, placa_vehiculo, notif_noticias
--  · historial_propiedad: tipo_parqueadero
--  · facturas:            notif_mora_enviada, notif_recordatorio_enviada
--  · parametros:          dias_recordatorio_pago
-- =============================================================

SET FOREIGN_KEY_CHECKS = 0;
SET NAMES utf8mb4;

-- -------------------------------------------------------------
--  BASE DE DATOS
-- -------------------------------------------------------------
CREATE DATABASE IF NOT EXISTS habbit
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE habbit;

-- -------------------------------------------------------------
--  LIMPIEZA (orden inverso de FK)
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
DROP VIEW IF EXISTS v_residentes_activos;

-- =============================================================
--  1. PARÁMETROS GLOBALES
-- =============================================================
CREATE TABLE parametros (
    id             INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    clave          VARCHAR(80)   NOT NULL UNIQUE,
    valor          DECIMAL(15,4) NOT NULL,
    descripcion    VARCHAR(255)  DEFAULT NULL,
    actualizado_en TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                 ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO parametros (clave, valor, descripcion) VALUES
('cargo_administracion',    300000.0000, 'Cuota mensual de administración'),
('tasa_interes_mora',            0.0200, 'Tasa mensual de mora (2%)'),
('tope_legal_mora',              0.0150, 'Tope legal diario de mora'),
('dias_pago',                   30.0000, 'Días desde la generación para pagar'),
('cargo_parqueadero_carro',  80000.0000, 'Cobro mensual parqueadero carro'),
('cargo_parqueadero_moto',   50000.0000, 'Cobro mensual parqueadero moto'),
('cargo_parqueadero_ambos', 130000.0000, 'Cobro mensual parqueadero carro + moto'),
('dias_descuento_puntual',       0.0000, 'Días para descuento puntual (0 = desactivado)'),
('descuento_puntual',            0.0000, 'Monto fijo a descontar por pago puntual'),
('dias_recordatorio_pago',       5.0000, 'Días antes del vencimiento para enviar recordatorio de pago');

-- =============================================================
--  2. TORRES Y APARTAMENTOS
-- =============================================================
CREATE TABLE torres (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre    VARCHAR(50)  NOT NULL,
    pisos     TINYINT      NOT NULL DEFAULT 1,
    creado_en TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE apartamentos (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    torre_id    INT UNSIGNED NOT NULL,
    numero      VARCHAR(10)  NOT NULL,
    area_m2     DECIMAL(8,2) DEFAULT NULL,
    coeficiente DECIMAL(8,6) NOT NULL DEFAULT 1.000000,
    activo      TINYINT(1)   NOT NULL DEFAULT 1,
    UNIQUE KEY uk_torre_apto (torre_id, numero),
    FOREIGN KEY (torre_id) REFERENCES torres(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================
--  3. ROLES Y USUARIOS
-- =============================================================
CREATE TABLE roles (
    id     TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(30) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO roles (nombre) VALUES
('titular'),       -- 1
('administrador'), -- 2
('contador'),      -- 3
('celador'),       -- 4
('convivencia');   -- 5

CREATE TABLE usuarios (
    id                  INT UNSIGNED     AUTO_INCREMENT PRIMARY KEY,
    rol_id              TINYINT UNSIGNED NOT NULL,
    nombre              VARCHAR(80)      NOT NULL,
    apellido            VARCHAR(80)      NOT NULL,
    email               VARCHAR(120)     NOT NULL UNIQUE,
    telefono            VARCHAR(20)      DEFAULT NULL,
    documento_identidad VARCHAR(20)      NOT NULL DEFAULT '',
    password_hash       VARCHAR(255)     NOT NULL,
    activo              TINYINT(1)       NOT NULL DEFAULT 1,
    dia_cobro           TINYINT UNSIGNED DEFAULT NULL,
    tipo_vehiculo       ENUM('ninguno','carro','moto','ambos') NOT NULL DEFAULT 'ninguno',
    placa_vehiculo      VARCHAR(20)      DEFAULT NULL,
    notif_noticias      TINYINT(1)       NOT NULL DEFAULT 1,
    creado_en           TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en      TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP
                                         ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (rol_id) REFERENCES roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE historial_propiedad (
    id               INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    usuario_id       INT UNSIGNED  NOT NULL,
    apartamento_id   INT UNSIGNED  NOT NULL,
    tipo_relacion    ENUM('propietario','arrendatario') NOT NULL,
    monto_arriendo   DECIMAL(12,2) DEFAULT NULL,
    tipo_parqueadero ENUM('ninguno','carro','moto','ambos') NOT NULL DEFAULT 'ninguno',
    fecha_inicio     DATE          NOT NULL,
    fecha_fin        DATE          DEFAULT NULL,
    registrado_por   INT UNSIGNED  DEFAULT NULL,
    creado_en        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id)     REFERENCES usuarios(id),
    FOREIGN KEY (apartamento_id) REFERENCES apartamentos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE VIEW v_residentes_activos AS
SELECT
    hp.id,
    hp.usuario_id,
    hp.apartamento_id,
    hp.tipo_relacion,
    hp.monto_arriendo,
    hp.tipo_parqueadero,
    hp.fecha_inicio,
    hp.fecha_fin,
    hp.registrado_por,
    hp.creado_en,
    u.nombre,
    u.apellido,
    u.email,
    t.nombre  AS torre,
    a.numero  AS apartamento
FROM historial_propiedad hp
JOIN usuarios     u ON u.id = hp.usuario_id
JOIN apartamentos a ON a.id = hp.apartamento_id
JOIN torres       t ON t.id = a.torre_id
WHERE hp.fecha_fin IS NULL;

CREATE TABLE residentes_hogar (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titular_id          INT UNSIGNED NOT NULL,
    apartamento_id      INT UNSIGNED NOT NULL,
    nombre              VARCHAR(80)  NOT NULL,
    apellido            VARCHAR(80)  NOT NULL,
    documento_identidad VARCHAR(20)  NOT NULL,
    telefono            VARCHAR(20)  DEFAULT NULL,
    activo              TINYINT(1)   NOT NULL DEFAULT 1,
    creado_en           TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (titular_id)     REFERENCES usuarios(id),
    FOREIGN KEY (apartamento_id) REFERENCES apartamentos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================
--  4. PARQUEADEROS
-- =============================================================
CREATE TABLE zonas_parqueadero (
    id        INT UNSIGNED         AUTO_INCREMENT PRIMARY KEY,
    nombre    VARCHAR(80)          NOT NULL,
    tipo      ENUM('carro','moto') NOT NULL,
    activo    TINYINT(1)           NOT NULL DEFAULT 1,
    creado_en TIMESTAMP            NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE parqueaderos (
    id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    zona_id INT UNSIGNED NOT NULL,
    numero  VARCHAR(20)  NOT NULL,
    activo  TINYINT(1)   NOT NULL DEFAULT 1,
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
    creado_en       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parqueadero_id) REFERENCES parqueaderos(id),
    FOREIGN KEY (usuario_id)     REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================
--  5. FACTURACIÓN
-- =============================================================
CREATE TABLE conceptos_cobro (
    id            INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    nombre        VARCHAR(80)   NOT NULL,
    tipo          ENUM('administracion','arriendo','multa',
                       'cuota_extraordinaria','parqueadero') NOT NULL,
    aplica_mora   TINYINT(1)    NOT NULL DEFAULT 1,
    activo        TINYINT(1)    NOT NULL DEFAULT 1,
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
    periodo          DATE          NOT NULL,
    monto_base       DECIMAL(12,2) NOT NULL,
    cargo_gestion    DECIMAL(12,2) NOT NULL DEFAULT 1000.00,
    mora_acumulada   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total            DECIMAL(12,2) AS (monto_base + cargo_gestion + mora_acumulada) STORED,
    fecha_limite     DATE          NOT NULL,
    estado                    ENUM('pagado','pendiente','mora') NOT NULL DEFAULT 'pendiente',
    status_archivado          TINYINT(1)    NOT NULL DEFAULT 0,
    notif_mora_enviada        TINYINT(1)    NOT NULL DEFAULT 0,
    notif_recordatorio_enviada TINYINT(1)   NOT NULL DEFAULT 0,
    generada_auto             TINYINT(1)    NOT NULL DEFAULT 0,
    creado_en        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                   ON UPDATE CURRENT_TIMESTAMP,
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
    fecha_pago      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    registrado_por  INT UNSIGNED  DEFAULT NULL,
    FOREIGN KEY (factura_id) REFERENCES facturas(id),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================
--  6. TICKETS
-- =============================================================
CREATE TABLE categorias_ticket (
    id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    rol    ENUM('titular','celador') NOT NULL DEFAULT 'titular'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO categorias_ticket (nombre, rol) VALUES
('Solicitud ingreso de trasteo',                           'titular'),
('Solicitud salida de muebles, electrodomésticos u otros', 'titular'),
('Solicitud alquiler salón social',                        'titular'),
('Reportar novedad en zonas comunes',                      'titular'),
('Solicitud de mantenimiento interno del apartamento',     'titular'),
('Reporte de daños estructurales o filtraciones',          'titular'),
('Autorización ingreso de técnicos o proveedores',         'titular'),
('Solicitud de paz y salvo',                               'titular'),
('Solicitud certificado de residencia',                    'titular'),
('Solicitud copia de factura o estado de cuenta',          'titular'),
('Solicitud acuerdo de pago',                              'titular'),
('Registro o actualización de vehículo',                   'titular'),
('Reporte de vehículo desconocido',                        'titular'),
('Solicitud cambio de parqueadero',                        'titular'),
('Registro de mascota',                                    'titular'),
('Reporte de incidente con mascota',                       'titular'),
('Queja relacionada con mascotas',                         'titular'),
('Reporte de ruido excesivo',                              'titular'),
('Reporte de comportamiento inadecuado',                   'titular'),
('Conflictos entre vecinos',                               'titular'),
('Reporte de paquete no entregado',                        'titular'),
('Reportar queja o reclamo',                               'titular'),
('Enviar sugerencia o propuesta de mejora',                'titular'),
('Otros',                                                  'titular'),
('Llamado de atención por ruido excesivo',                 'celador'),
('Pelea o conflicto entre vecinos',                        'celador'),
('Daño a zonas comunes',                                   'celador'),
('Comportamiento inadecuado de residentes o visitantes',   'celador'),
('Consumo de alcohol en zonas no permitidas',              'celador'),
('Uso indebido de zonas comunes',                          'celador'),
('Mascota sin correa o sin control',                       'celador'),
('Incidente con mascota',                                  'celador'),
('Vehículo mal parqueado',                                 'celador'),
('Vehículo no autorizado',                                 'celador'),
('Obstrucción de parqueadero o zona de circulación',       'celador'),
('Persona sospechosa dentro del conjunto',                 'celador'),
('Visitante no autorizado',                                'celador'),
('Domiciliario o proveedor no autorizado',                 'celador'),
('Puerta, reja o acceso abierto indebidamente',            'celador'),
('Falla en cámaras de seguridad',                          'celador'),
('Falla en iluminación de zonas comunes',                  'celador'),
('Falla en ascensor',                                      'celador'),
('Fuga de agua o filtración visible',                      'celador'),
('Emergencia médica',                                      'celador'),
('Incidente de seguridad',                                 'celador'),
('Hurto o intento de hurto',                               'celador'),
('Daño en cerraduras, puertas o accesos',                  'celador'),
('Basura o escombros en zonas comunes',                    'celador'),
('Mal manejo de residuos',                                 'celador'),
('Reporte de trasteo no autorizado',                       'celador'),
('Reporte de mudanza fuera de horario',                    'celador'),
('Alteración del orden público',                           'celador'),
('Reporte de objeto abandonado',                           'celador'),
('Novedad general de turno',                               'celador'),
('Otros',                                                  'celador');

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
    asignado_a            INT UNSIGNED DEFAULT NULL,
    reenviado_convivencia TINYINT(1)   NOT NULL DEFAULT 0,
    status_archivado      TINYINT(1)   NOT NULL DEFAULT 0,
    cerrado_en            TIMESTAMP    NULL DEFAULT NULL,
    creado_en             TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
                                       ON UPDATE CURRENT_TIMESTAMP,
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
    creado_en  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id)  REFERENCES tickets(id)  ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================
--  7. NOTICIAS
-- =============================================================
CREATE TABLE noticias (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    autor_id   INT UNSIGNED NOT NULL,
    titulo     VARCHAR(150) NOT NULL,
    contenido  TEXT         NOT NULL,
    imagen_url VARCHAR(255) DEFAULT NULL,
    publicado  TINYINT(1)   NOT NULL DEFAULT 1,
    creado_en  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (autor_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================
--  8. AUDITORÍA
-- =============================================================
CREATE TABLE logs_auditoria (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_admin       INT UNSIGNED    DEFAULT NULL,
    accion         VARCHAR(120)    NOT NULL,
    tabla_afectada VARCHAR(60)     DEFAULT NULL,
    registro_id    INT UNSIGNED    DEFAULT NULL,
    monto_anterior DECIMAL(12,2)   DEFAULT NULL,
    monto_nuevo    DECIMAL(12,2)   DEFAULT NULL,
    datos_json     TEXT            DEFAULT NULL,
    ip_origen      VARCHAR(45)     DEFAULT NULL,
    fecha          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_admin) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================
--  9. ENCUESTAS
-- =============================================================
CREATE TABLE encuestas (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo       VARCHAR(20)  DEFAULT NULL UNIQUE,
    titulo       VARCHAR(255) NOT NULL,
    pregunta     TEXT         NOT NULL,
    tipo         ENUM('opcion_multiple','si_no','calificacion') NOT NULL DEFAULT 'opcion_multiple',
    estado       ENUM('activa','cerrada','programada')           NOT NULL DEFAULT 'activa',
    destinatario ENUM('todo','torre')                            NOT NULL DEFAULT 'todo',
    torre_id     INT UNSIGNED DEFAULT NULL,
    fecha_inicio DATE         DEFAULT NULL,
    fecha_cierre DATE         NOT NULL,
    creado_en    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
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
    opcion_id   INT UNSIGNED DEFAULT NULL,
    usuario_id  INT UNSIGNED NOT NULL,
    votado_en   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY voto_unico (encuesta_id, usuario_id),
    FOREIGN KEY (encuesta_id) REFERENCES encuestas(id)        ON DELETE CASCADE,
    FOREIGN KEY (opcion_id)   REFERENCES opciones_encuesta(id) ON DELETE SET NULL,
    FOREIGN KEY (usuario_id)  REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================
--  10. RESERVAS DE ESPACIOS COMUNES
-- =============================================================
CREATE TABLE espacios_reserva (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre      VARCHAR(100) NOT NULL,
    descripcion TEXT         DEFAULT NULL,
    activo      TINYINT(1)   NOT NULL DEFAULT 1,
    creado_en   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO espacios_reserva (nombre, descripcion) VALUES
('Salón Social',     'Salón disponible para eventos y reuniones'),
('Zona BBQ',         'Zona de parrilla y asados'),
('Cancha Deportiva', 'Cancha múltiple (fútbol, microfútbol, voleibol)'),
('Piscina',          'Piscina del conjunto residencial');

CREATE TABLE reservas (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    espacio_id    INT UNSIGNED NOT NULL,
    usuario_id    INT UNSIGNED NOT NULL,
    fecha_reserva DATE         NOT NULL,
    hora_inicio   TIME         NOT NULL,
    hora_fin      TIME         NOT NULL,
    estado        ENUM('activa','cancelada') NOT NULL DEFAULT 'activa',
    creado_en     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (espacio_id) REFERENCES espacios_reserva(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================
--  11. ÍNDICES DE RENDIMIENTO (v10)
-- =============================================================
-- facturas
ALTER TABLE facturas ADD INDEX idx_f_usuario_arch_estado (usuario_id, status_archivado, estado);
ALTER TABLE facturas ADD INDEX idx_f_estado_arch         (estado, status_archivado);
ALTER TABLE facturas ADD INDEX idx_f_periodo             (periodo);
ALTER TABLE facturas ADD INDEX idx_f_fecha_limite        (fecha_limite);
ALTER TABLE facturas ADD INDEX idx_f_mora_notif          (notif_mora_enviada, estado, status_archivado);

-- tickets
ALTER TABLE tickets ADD INDEX idx_t_creado_arch (creado_por, status_archivado);
ALTER TABLE tickets ADD INDEX idx_t_estado_arch (estado, status_archivado);

-- historial_propiedad
ALTER TABLE historial_propiedad ADD INDEX idx_hp_fin_usuario (fecha_fin, usuario_id);
ALTER TABLE historial_propiedad ADD INDEX idx_hp_fin_apto    (fecha_fin, apartamento_id);

-- asignaciones_parqueadero
ALTER TABLE asignaciones_parqueadero ADD INDEX idx_ap_usuario_fin (usuario_id, fecha_fin);
ALTER TABLE asignaciones_parqueadero ADD INDEX idx_ap_parq_fin    (parqueadero_id, fecha_fin);

-- reservas
ALTER TABLE reservas ADD INDEX idx_r_espacio_fecha_estado (espacio_id, fecha_reserva, estado);
ALTER TABLE reservas ADD INDEX idx_r_usuario_estado       (usuario_id, estado);

-- pagos
ALTER TABLE pagos ADD INDEX idx_p_factura (factura_id);
ALTER TABLE pagos ADD INDEX idx_p_fecha   (fecha_pago);

-- =============================================================
--  12. USUARIO ADMINISTRADOR INICIAL
--  Correo: admin@habbit.com
--  IMPORTANTE: reemplaza el hash antes de importar en producción.
--  Genera uno nuevo con PHP: echo password_hash('TuContraseña', PASSWORD_BCRYPT);
-- =============================================================
INSERT INTO usuarios (rol_id, nombre, apellido, email, documento_identidad, password_hash)
VALUES (2, 'Super', 'Admin', 'michaelgrillito.apg12@gmail.com', '000000000',
        '$2y$12$REEMPLAZAR_CON_HASH_GENERADO_LOCALMENTE_password_hash');

SET FOREIGN_KEY_CHECKS = 1;
