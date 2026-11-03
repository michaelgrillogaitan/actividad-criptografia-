-- =============================================================
--  HABBIT · Script de instalación completo
--  Motor: MySQL 5.7+ / MariaDB 10.3+
--  Versión: v15 · incluye todas las migraciones v3–v15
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
--  · parametros:          dias_recordatorio_pago, cargo_gestion_sistema
--  · categorias_ticket:   criticidad, destino_rol, exencion_admin, activo
--  · tickets:             destino_rol, visible_admin_exencion, escalado_admin
--                         (prioridad ahora es ENUM('baja','media','urgente'))
--  · roles:               ingeniero (rol interno oculto, ver nota más abajo)
--
--  NOTA: los procedimientos sp_archivar_antiguos() y sp_generar_facturas_mes()
--  documentados en CLAUDE.md NO están incluidos en este script (brecha
--  preexistente, no introducida por esta migración) — créalos aparte si los usas.
--
--  NOTA sobre el rol "ingeniero": la app NUNCA permite crear/editar un
--  usuario con este rol desde la interfaz (bloqueado en UsuarioController y
--  UsuarioModel) — solo por INSERT/UPDATE directo a la BD. Este script sí
--  siembra el único usuario con ese rol (sección 12, más abajo) porque es
--  una instalación personal, no una plantilla genérica para terceros. Ver
--  config/auth.php y CLAUDE.md ("Rol Interno: Ingeniero") para el detalle.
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
DROP TABLE IF EXISTS transacciones_wompi;
DROP TABLE IF EXISTS intentos_acceso;
DROP TABLE IF EXISTS vehiculos_usuario;
DROP TABLE IF EXISTS documentos_llamado;
DROP TABLE IF EXISTS llamados_atencion;
DROP TABLE IF EXISTS reservas;
DROP TABLE IF EXISTS espacios_reserva;
DROP TABLE IF EXISTS votos_encuesta;
DROP TABLE IF EXISTS opciones_encuesta;
DROP TABLE IF EXISTS encuestas;
DROP TABLE IF EXISTS logs_auditoria;
DROP TABLE IF EXISTS documentos_ticket;
DROP TABLE IF EXISTS permisos_trasteo;
DROP TABLE IF EXISTS permisos_vehiculo;
DROP TABLE IF EXISTS medidas_ticket;
DROP TABLE IF EXISTS comentarios_ticket;
DROP TABLE IF EXISTS tickets;
DROP TABLE IF EXISTS categorias_ticket;
DROP TABLE IF EXISTS adjuntos_noticia;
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
    -- Parámetros de texto (hoy solo 'nombre_conjunto'): `valor` queda en 0 y se ignora.
    valor_texto    TEXT          DEFAULT NULL,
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
('descuento_puntual',            0.0000, 'Porcentaje del cobro (monto base) a descontar por pago puntual; no aplica al cargo de gestión ni al costo de transacción (0-100)'),
('dias_recordatorio_pago',       5.0000, 'Días antes del vencimiento para enviar recordatorio de pago'),
('cargo_gestion_sistema',     1000.0000, 'Cargo de gestión del sistema por factura (solo editable por el rol interno ingeniero)');

-- Nombre del conjunto: parámetro de texto, editable por el administrador desde su panel.
INSERT INTO parametros (clave, valor, valor_texto, descripcion) VALUES
('nombre_conjunto', 0, 'Conjunto Residencial Habbit', 'Nombre del conjunto visible en la app y en los correos'),
('conjunto_nit',        0, NULL, 'NIT del conjunto (factura)'),
('conjunto_direccion',  0, NULL, 'Dirección del conjunto (factura)'),
('conjunto_telefono',   0, NULL, 'Teléfono del conjunto (factura)'),
('conjunto_email',      0, NULL, 'Email del conjunto (factura)'),
('conjunto_info_legal', 0, NULL, 'Información legal al pie de la factura');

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
('convivencia'),   -- 5
('ingeniero');     -- 6  · rol interno oculto (todos los poderes de administrador + control del
                   --    cargo_gestion_sistema). NO crear un usuario con este rol aquí: se crea
                   --    únicamente con un INSERT manual directo a la BD, nunca desde la app.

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

-- Vehículos declarados por un titular: una fila por vehículo.
-- `usuarios.placa_vehiculo` se conserva con la PRIMERA placa porque la leen el
-- sorteo, el reporte de parqueaderos y varias consultas.
CREATE TABLE vehiculos_usuario (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    tipo       ENUM('carro','moto') NOT NULL,
    placa      VARCHAR(20)  NOT NULL,
    creado_en  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_vu_usuario (usuario_id, tipo),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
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
                       'cuota_extraordinaria','parqueadero','reserva') NOT NULL,
    aplica_mora   TINYINT(1)    NOT NULL DEFAULT 1,
    activo        TINYINT(1)    NOT NULL DEFAULT 1,
    valor_defecto DECIMAL(12,2) DEFAULT NULL,
    UNIQUE KEY uq_concepto_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO conceptos_cobro (nombre, tipo, aplica_mora) VALUES
('Cuota de Administración',  'administracion',       1),
('Multa por ruido',          'multa',                1),
('Cuota Extraordinaria',     'cuota_extraordinaria', 1),
('Parqueadero Carro',        'parqueadero',          0),
('Parqueadero Moto',         'parqueadero',          0),
('Parqueadero Carro + Moto', 'parqueadero',          0),
-- Usado por el módulo de Reservas: cada reserva genera una factura con este concepto
('Reserva de espacio común', 'reserva',              0);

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
    fecha_pago                TIMESTAMP     NULL DEFAULT NULL,
    status_archivado          TINYINT(1)    NOT NULL DEFAULT 0,
    notif_mora_enviada        TINYINT(1)    NOT NULL DEFAULT 0,
    notif_recordatorio_enviada TINYINT(1)   NOT NULL DEFAULT 0,
    -- NULL = no aplica · 0 = falta el correo de factura nueva · 1 = enviado (v29)
    notif_factura_enviada      TINYINT(1)   NULL DEFAULT NULL,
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
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre         VARCHAR(100) NOT NULL,
    rol            ENUM('titular','celador') NOT NULL DEFAULT 'titular',
    criticidad     ENUM('baja','media','urgente') NOT NULL DEFAULT 'media',
    destino_rol    ENUM('administrador','contador','convivencia') NOT NULL DEFAULT 'administrador',
    exencion_admin TINYINT(1) NOT NULL DEFAULT 0,
    activo         TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO categorias_ticket (nombre, rol, criticidad, destino_rol, exencion_admin) VALUES
-- Titular → Administrador / Contador
('Solicitud ingreso de trasteo',                                         'titular', 'baja',    'administrador', 0),
('Solicitud salida de muebles, electrodomésticos u otros',               'titular', 'baja',    'administrador', 0),
('Solicitud alquiler salón social',                                      'titular', 'baja',    'administrador', 0),
('Reportar novedad en zonas comunes',                                    'titular', 'media',   'administrador', 0),
('Solicitud de mantenimiento interno del apartamento',                   'titular', 'media',   'administrador', 0),
('Reporte de daños estructurales o filtraciones',                        'titular', 'urgente', 'administrador', 0),
('Autorización ingreso de técnicos o proveedores',                       'titular', 'baja',    'administrador', 0),
('Solicitud de paz y salvo',                                             'titular', 'baja',    'contador',      0),
('Solicitud certificado de residencia',                                  'titular', 'baja',    'administrador', 0),
('Solicitud copia de factura o estado de cuenta',                        'titular', 'baja',    'contador',      0),
('Otro tipo de solicitud contable',                                      'titular', 'baja',    'contador',      0),
('Solicitud acuerdo de pago',                                            'titular', 'media',   'contador',      0),
('Registro o actualización de vehículo',                                 'titular', 'baja',    'administrador', 0),
('Reporte de vehículo desconocido',                                      'titular', 'media',   'administrador', 0),
('Solicitud relacionada con parqueadero',                                'titular', 'media',   'administrador', 0),
('Registro de mascota',                                                  'titular', 'baja',    'administrador', 0),
('Reporte de paquete no entregado',                                      'titular', 'media',   'administrador', 0),
('Enviar sugerencia o propuesta de mejora',                              'titular', 'media',   'administrador', 0),
('Reportar queja o reclamo',                                             'titular', 'media',   'administrador', 0),
('Otro trámite administrativo o legal',                                  'titular', 'media',   'administrador', 0),
('Reporte de riesgo de seguridad',                                       'titular', 'urgente', 'administrador', 0),
('Reporte de contaminación, derrames, plagas o salubridad',              'titular', 'urgente', 'administrador', 0),
('Reportar robo o daño mayor',                                           'titular', 'urgente', 'administrador', 0),
('Fallas en servicios básicos del conjunto',                             'titular', 'urgente', 'administrador', 0),
-- Titular → Comité de Convivencia
('Reporte de incidente LEVE con mascota',                                'titular', 'baja',    'convivencia', 0),
('Reporte de incidente GRAVE con mascota',                               'titular', 'urgente', 'convivencia', 1),
('Reporte de desechos o excrementos de mascotas',                        'titular', 'media',   'convivencia', 0),
('Ruido excesivo o situaciones que perturban la tranquilidad',           'titular', 'media',   'convivencia', 0),
('Conflictos entre vecinos o comportamientos inadecuados',               'titular', 'media',   'convivencia', 0),
('Agresiones o situaciones de riesgo personal',                          'titular', 'urgente', 'convivencia', 1),
('Consumo o expendio de sustancias ilícitas',                            'titular', 'urgente', 'convivencia', 1),
('Robos, Daños o riesgos sobre bienes e infraestructura',                'titular', 'urgente', 'convivencia', 1),
('Invasión de propiedad privada',                                        'titular', 'media',   'convivencia', 0),
('Situaciones que ponen en peligro la salud pública',                    'titular', 'urgente', 'convivencia', 1),
('Situaciones que ponen en peligro la vida o integridad',                'titular', 'urgente', 'convivencia', 1),
('Manejo inadecuado de basuras o desechos',                              'titular', 'media',   'convivencia', 0),
('Reporte de uso inadecuado de zonas comunes',                           'titular', 'urgente', 'convivencia', 1),
('Actividades ilegales realizadas dentro del conjunto',                  'titular', 'media',   'convivencia', 0),
('Solicitud de mesa conciliadora con otro vecino',                       'titular', 'baja',    'convivencia', 0),
('Alteración del orden público',                                        'titular', 'media',   'convivencia', 0),
('Abandono o maltrato intrafamiliar',                                    'titular', 'urgente', 'convivencia', 1),
('Enviar sugerencia o propuesta de mejora sobre convivencia entre vecinos','titular','baja',    'convivencia', 0),
('Reportar queja o reclamo sobre un vecino o su comportamiento',         'titular', 'media',   'convivencia', 0),
-- Celador → Administrador
('Reportar novedad o daño en zonas comunes',                             'celador', 'media',   'administrador', 0),
('Reporte de daños o mal funcionamiento de infraestructura',             'celador', 'urgente', 'administrador', 0),
('Reporte relacionado con un vehículo',                                  'celador', 'media',   'administrador', 0),
('Novedad relacionada con parqueadero',                                  'celador', 'media',   'administrador', 0),
('Novedad relacionada con mascotas',                                     'celador', 'baja',    'administrador', 0),
('Reporte relacionado con correspondencia o paquetes',                   'celador', 'media',   'administrador', 0),
('Otro trámite administrativo o legal',                                  'celador', 'media',   'administrador', 0),
('Reporte de riesgo de seguridad',                                       'celador', 'urgente', 'administrador', 0),
('Ingreso/salida de trasteo o elementos no autorizados',                 'celador', 'media',   'administrador', 0),
('Agresiones o amenazas a personal operativo',                          'celador', 'urgente', 'administrador', 0),
('Situaciones que ponen en peligro la seguridad o integridad del conjunto','celador','urgente','administrador', 0),
('Reporte de contaminación, derrames, plagas o salubridad',              'celador', 'urgente', 'administrador', 0),
('Reportar pérdida, robo o daño mayor',                                  'celador', 'urgente', 'administrador', 0),
('Fallas en servicios básicos del conjunto',                             'celador', 'urgente', 'administrador', 0),
-- Celador → Comité de Convivencia
('Reporte de incidente LEVE con mascota',                                'celador', 'baja',    'convivencia', 0),
('Reporte de incidente GRAVE con mascota',                               'celador', 'urgente', 'convivencia', 1),
('Reporte de desechos o excrementos de mascotas',                        'celador', 'media',   'convivencia', 0),
('Ruido excesivo o situaciones que perturban la tranquilidad',           'celador', 'media',   'convivencia', 0),
('Conflictos entre vecinos o comportamientos inadecuados',               'celador', 'media',   'convivencia', 0),
('Agresiones o situaciones de riesgo personal',                          'celador', 'urgente', 'convivencia', 1),
('Consumo o expendio de sustancias ilícitas',                            'celador', 'urgente', 'convivencia', 1),
('Robos, Daños o riesgos sobre bienes e infraestructura',                'celador', 'urgente', 'convivencia', 1),
('Invasión de propiedad privada',                                        'celador', 'media',   'convivencia', 0),
('Situaciones que ponen en peligro la salud pública',                    'celador', 'urgente', 'convivencia', 1),
('Situaciones que ponen en peligro la vida o integridad',                'celador', 'urgente', 'convivencia', 1),
('Manejo inadecuado de basuras o desechos',                              'celador', 'media',   'convivencia', 0),
('Reporte de uso inadecuado de zonas comunes',                           'celador', 'urgente', 'convivencia', 1),
('Actividades ilegales realizadas dentro del conjunto',                  'celador', 'media',   'convivencia', 0),
('Solicitud de mesa conciliadora con otro vecino',                       'celador', 'baja',    'convivencia', 0),
('Objetos no autorizados en el balcón - Recurrencia',                    'celador', 'baja',    'convivencia', 0),
('Alteración del orden público',                                        'celador', 'media',   'convivencia', 0),
('Abandono o maltrato intrafamiliar',                                    'celador', 'urgente', 'convivencia', 1);

-- Categoría que crea el sistema para el permiso de cambio de vehículo.
-- activo = 0 a propósito: no debe aparecer en el selector del titular.
INSERT INTO categorias_ticket (nombre, rol, criticidad, destino_rol, exencion_admin, activo) VALUES
('Autorización de cambio de información de vehículo', 'titular', 'media', 'administrador', 0, 0);

CREATE TABLE tickets (
    id                     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    creado_por             INT UNSIGNED NOT NULL,
    categoria_id           INT UNSIGNED NOT NULL,
    apartamento_id         INT UNSIGNED DEFAULT NULL,
    titulo                 VARCHAR(120) NOT NULL,
    descripcion            TEXT         NOT NULL,
    evidencia_url          VARCHAR(255) DEFAULT NULL,
    estado                 ENUM('abierto','en_proceso','cerrado',
                                 'en_revision','en_tramite','tramitado',
                                 'en_revision_convivencia','llamado_atencion_pedagogico','citacion_conciliacion',
                                 'reincidente_requiere_atencion','acuerdo_compromisos','asignado_administracion',
                                 'cierre_preventivo','archivado') NOT NULL DEFAULT 'abierto',
    -- Ciclo propio del Administrador sobre un caso escalado desde Convivencia.
    -- NULL = la solicitud nunca se designó al Admin. `estado` conserva el de Convivencia.
    estado_admin           ENUM('en_revision','en_tramite','tramitado') DEFAULT NULL,
    prioridad              ENUM('baja','media','urgente')         NOT NULL DEFAULT 'media',
    destino_rol            ENUM('administrador','contador','convivencia') NOT NULL DEFAULT 'administrador',
    visible_admin_exencion TINYINT(1)   NOT NULL DEFAULT 0,
    escalado_admin         TINYINT(1)   NOT NULL DEFAULT 0,
    asignado_a             INT UNSIGNED DEFAULT NULL,
    reenviado_convivencia  TINYINT(1)   NOT NULL DEFAULT 0,
    status_archivado       TINYINT(1)   NOT NULL DEFAULT 0,
    cerrado_en             TIMESTAMP    NULL DEFAULT NULL,
    creado_en              TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en         TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
                                        ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (creado_por)     REFERENCES usuarios(id),
    FOREIGN KEY (categoria_id)   REFERENCES categorias_ticket(id),
    FOREIGN KEY (apartamento_id) REFERENCES apartamentos(id),
    FOREIGN KEY (asignado_a)     REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Medidas (sanciones) marcadas por el Administrador sobre una solicitud.
-- `medida` es VARCHAR y no ENUM: el catálogo vive en habbit_medidas_solicitud().
-- Permisos para cambiar la información de vehículo tras el primer registro.
-- Guarda las dos fotos y el código de un solo uso que desbloquea el formulario.
CREATE TABLE permisos_vehiculo (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id    INT UNSIGNED NOT NULL,
    ticket_id     INT UNSIGNED DEFAULT NULL,
    tarjeta_url   VARCHAR(255) NOT NULL,
    soat_url      VARCHAR(255) NOT NULL,
    estado        ENUM('pendiente','aprobado','denegado') NOT NULL DEFAULT 'pendiente',
    codigo        VARCHAR(12)  DEFAULT NULL,
    usado         TINYINT(1)   NOT NULL DEFAULT 0,
    respuesta     TEXT         DEFAULT NULL,
    resuelto_por  INT UNSIGNED DEFAULT NULL,
    resuelto_en   TIMESTAMP    NULL DEFAULT NULL,
    creado_en     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_pv_usuario (usuario_id, estado, usado),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    FOREIGN KEY (ticket_id)  REFERENCES tickets(id)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Autorización de ingreso de trasteo: código de un solo uso que valida el celador.
CREATE TABLE permisos_trasteo (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id      INT UNSIGNED NOT NULL,
    usuario_id     INT UNSIGNED NOT NULL,
    estado         ENUM('pendiente','aprobado','denegado') NOT NULL DEFAULT 'pendiente',
    codigo         VARCHAR(12)  DEFAULT NULL,
    usado          TINYINT(1)   NOT NULL DEFAULT 0,
    respuesta      TEXT         DEFAULT NULL,
    resuelto_por   INT UNSIGNED DEFAULT NULL,
    resuelto_en    TIMESTAMP    NULL DEFAULT NULL,
    verificado_por INT UNSIGNED DEFAULT NULL,
    verificado_en  TIMESTAMP    NULL DEFAULT NULL,
    creado_en      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pt_ticket (ticket_id),
    INDEX idx_pt_codigo (codigo),
    INDEX idx_pt_usuario (usuario_id, estado),
    FOREIGN KEY (ticket_id)      REFERENCES tickets(id)  ON DELETE CASCADE,
    FOREIGN KEY (usuario_id)     REFERENCES usuarios(id) ON DELETE CASCADE,
    FOREIGN KEY (resuelto_por)   REFERENCES usuarios(id) ON DELETE SET NULL,
    FOREIGN KEY (verificado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE medidas_ticket (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id   INT UNSIGNED NOT NULL,
    medida      VARCHAR(50)  NOT NULL,
    marcado_por INT UNSIGNED NOT NULL,
    creado_en   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_medida_ticket (ticket_id, medida),
    FOREIGN KEY (ticket_id)   REFERENCES tickets(id) ON DELETE CASCADE,
    FOREIGN KEY (marcado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE comentarios_ticket (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id  INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    comentario TEXT         NOT NULL,
    -- 0 = conversación con quien radicó la solicitud · 1 = nota interna del staff
    interno    TINYINT(1)   NOT NULL DEFAULT 0,
    creado_en  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id)  REFERENCES tickets(id)  ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE documentos_ticket (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id       INT UNSIGNED NOT NULL,
    subido_por      INT UNSIGNED NOT NULL,
    nombre_original VARCHAR(255) NOT NULL,
    archivo         VARCHAR(255) NOT NULL,
    extension       VARCHAR(10)  NOT NULL,
    visibilidad     ENUM('interno','titular') NOT NULL DEFAULT 'interno',
    tamano          INT UNSIGNED NOT NULL DEFAULT 0,
    creado_en       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_doc_ticket (ticket_id),
    FOREIGN KEY (ticket_id)  REFERENCES tickets(id) ON DELETE CASCADE,
    FOREIGN KEY (subido_por) REFERENCES usuarios(id)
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

-- Fotos y documentos adjuntos a una noticia (varios por noticia)
CREATE TABLE adjuntos_noticia (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    noticia_id      INT UNSIGNED NOT NULL,
    tipo            ENUM('imagen','documento') NOT NULL,
    nombre_original VARCHAR(255) NOT NULL,
    archivo         VARCHAR(255) NOT NULL,
    extension       VARCHAR(10)  NOT NULL,
    tamano          INT UNSIGNED NOT NULL DEFAULT 0,
    creado_en       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_an_noticia (noticia_id),
    FOREIGN KEY (noticia_id) REFERENCES noticias(id) ON DELETE CASCADE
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

-- Llamados de atención a titulares: los emiten celador, convivencia o administrador
-- y quedan asociados al usuario hasta que uno de esos roles los retire (activo = 0).
CREATE TABLE llamados_atencion (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id   INT UNSIGNED NOT NULL,
    creado_por   INT UNSIGNED NOT NULL,
    motivo       VARCHAR(150) NOT NULL,
    descripcion  TEXT         NOT NULL,
    activo       TINYINT(1)   NOT NULL DEFAULT 1,
    retirado_por INT UNSIGNED DEFAULT NULL,
    retirado_en  TIMESTAMP    NULL DEFAULT NULL,
    creado_en    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_la_usuario_activo (usuario_id, activo),
    FOREIGN KEY (usuario_id)   REFERENCES usuarios(id) ON DELETE CASCADE,
    FOREIGN KEY (creado_por)   REFERENCES usuarios(id),
    FOREIGN KEY (retirado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Soportes adjuntos a un llamado de atención (PDF, Word o fotos). Los ven el staff
-- del módulo y el titular al que va dirigido.
CREATE TABLE documentos_llamado (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    llamado_id      INT UNSIGNED NOT NULL,
    subido_por      INT UNSIGNED NOT NULL,
    nombre_original VARCHAR(255) NOT NULL,
    archivo         VARCHAR(255) NOT NULL,
    extension       VARCHAR(10)  NOT NULL,
    tamano          INT UNSIGNED NOT NULL DEFAULT 0,
    creado_en       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_dl_llamado (llamado_id),
    FOREIGN KEY (llamado_id) REFERENCES llamados_atencion(id) ON DELETE CASCADE,
    FOREIGN KEY (subido_por) REFERENCES usuarios(id)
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
-- No se siembran espacios por defecto: el administrador los crea indicando su valor por hora.
CREATE TABLE espacios_reserva (
    id          INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    nombre      VARCHAR(100)  NOT NULL,
    descripcion TEXT          DEFAULT NULL,
    precio_hora DECIMAL(12,2) NOT NULL DEFAULT 0,
    activo      TINYINT(1)    NOT NULL DEFAULT 1,
    creado_en   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reservas (
    id                   INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    espacio_id           INT UNSIGNED  NOT NULL,
    usuario_id           INT UNSIGNED  NOT NULL,
    fecha_reserva        DATE          NOT NULL,
    hora_inicio          TIME          NOT NULL,
    hora_fin             TIME          NOT NULL,
    precio_total         DECIMAL(12,2) NOT NULL DEFAULT 0,
    codigo_confirmacion  VARCHAR(10)   NOT NULL DEFAULT '',
    factura_id           INT UNSIGNED  DEFAULT NULL,
    codigo_verificado_en TIMESTAMP     NULL DEFAULT NULL,
    verificado_por       INT UNSIGNED  DEFAULT NULL,
    estado               ENUM('pendiente_pago','confirmada','cancelada') NOT NULL DEFAULT 'pendiente_pago',
    -- NULL = no la canceló el vencimiento · 0 = la canceló y falta avisar · 1 = ya se avisó
    notif_vencimiento_enviada TINYINT(1) DEFAULT NULL,
    creado_en            TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_r_codigo (codigo_confirmacion),
    FOREIGN KEY (espacio_id) REFERENCES espacios_reserva(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
    CONSTRAINT fk_reservas_factura FOREIGN KEY (factura_id) REFERENCES facturas(id) ON DELETE SET NULL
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
--  FRENO DE INTENTOS (migración v31): inicio de sesión y recuperación de contraseña.
--  Una fila por intento; `clave` es el SHA-256 del correo o de la IP.
-- =============================================================
CREATE TABLE intentos_acceso (
    id        BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo      VARCHAR(20) NOT NULL,
    clave     CHAR(64)    NOT NULL,
    creado_en TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ia_buscar (tipo, clave, creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pagos en línea por Wompi (v32-v33): una fila por intento de pago. Ver services/WompiService.php.
-- estado: iniciada · pendiente · aprobada · rechazada · anulada · error · vencida
CREATE TABLE transacciones_wompi (
    id             INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    factura_id     INT UNSIGNED    NULL,
    usuario_id     INT UNSIGNED    NULL,
    referencia     VARCHAR(60)     NOT NULL,
    monto_centavos BIGINT UNSIGNED NOT NULL,
    -- parte de monto_centavos que es el costo de transacción de Wompi (v33)
    costo_centavos BIGINT UNSIGNED NOT NULL DEFAULT 0,
    estado         VARCHAR(20)     NOT NULL DEFAULT 'iniciada',
    wompi_id       VARCHAR(60)     NULL,
    metodo         VARCHAR(40)     NULL,
    aplicada       TINYINT(1)      NOT NULL DEFAULT 0,
    detalle        VARCHAR(255)    NULL,
    revisado_en    TIMESTAMP       NULL DEFAULT NULL,
    creado_en      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tw_referencia (referencia),
    INDEX idx_tw_factura (factura_id),
    INDEX idx_tw_usuario (usuario_id),
    INDEX idx_tw_estado  (estado, creado_en),
    INDEX idx_tw_wompi   (wompi_id),
    CONSTRAINT fk_tw_factura FOREIGN KEY (factura_id) REFERENCES facturas(id) ON DELETE SET NULL,
    CONSTRAINT fk_tw_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================
--  12. USUARIO INICIAL (rol interno "ingeniero", NO administrador)
--  Correo: michaelgrillito.apg12@gmail.com
--  El usuario se crea SIN contraseña utilizable: '!' no es un hash válido, así que nadie
--  puede iniciar sesión con él hasta que se le ponga una. Este script no trae ninguna
--  contraseña ni ningún hash (antes traía una temporal conocida, visible en el repositorio).
--  Para ponerle contraseña después de importar, cualquiera de las dos:
--    a) En el login → «¿Olvidaste tu contraseña?» con este correo: llega una clave temporal
--       (necesita el envío de correo ya configurado).
--    b) Generar un hash en tu equipo y guardarlo a mano, sin dejarlo en ningún archivo:
--         php -r "echo password_hash('TuContraseña', PASSWORD_DEFAULT);"
--         UPDATE usuarios SET password_hash = '<el hash>' WHERE email = 'michaelgrillito.apg12@gmail.com';
-- =============================================================
INSERT INTO usuarios (rol_id, nombre, apellido, email, documento_identidad, password_hash)
VALUES (6, 'Super', 'Admin', 'michaelgrillito.apg12@gmail.com', '000000000', '!');
-- rol_id = 6 → "ingeniero" (ver INSERT INTO roles más arriba). Este es el único
-- usuario que este script crea con ese rol — es intencional y exclusivo de
-- esta instalación personal, no una plantilla para terceros.

SET FOREIGN_KEY_CHECKS = 1;
