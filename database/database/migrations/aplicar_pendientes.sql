-- ============================================================
-- Script consolidado de migraciones pendientes
-- Ejecutar en phpMyAdmin sobre la base de datos kabash_retail
-- Es seguro ejecutarlo aunque algunas partes ya estén aplicadas
-- ============================================================

USE kabash_retail;

-- ────────────────────────────────────────────────────────────
-- MIGRACIÓN 005: Renombrar rol 'residente' a 'titular'
-- ────────────────────────────────────────────────────────────
UPDATE roles SET nombre = 'titular' WHERE nombre = 'residente';

-- Actualizar el ENUM de categorias_ticket si aún tiene 'residente'
SET @col_type = (
    SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'categorias_ticket'
      AND COLUMN_NAME  = 'rol'
);
SET @sql = IF(
    @col_type LIKE '%residente%',
    "ALTER TABLE categorias_ticket MODIFY COLUMN rol ENUM('titular','celador') NOT NULL DEFAULT 'titular'",
    "SELECT 'categorias_ticket.rol ya actualizado' AS info"
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE categorias_ticket SET rol = 'titular' WHERE rol = 'residente';

-- ────────────────────────────────────────────────────────────
-- MIGRACIÓN 006: Tabla residentes_hogar
-- ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS residentes_hogar (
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
) ENGINE=InnoDB;

-- ────────────────────────────────────────────────────────────
-- MIGRACIÓN 007: Parqueadero en historial_propiedad
-- ────────────────────────────────────────────────────────────
ALTER TABLE historial_propiedad
    ADD COLUMN IF NOT EXISTS tipo_parqueadero
        ENUM('ninguno','carro','moto','ambos') NOT NULL DEFAULT 'ninguno';

INSERT IGNORE INTO parametros (clave, valor, descripcion) VALUES
    ('cargo_parqueadero_carro', 80000.0000, 'Cobro mensual parqueadero carro'),
    ('cargo_parqueadero_moto',  50000.0000, 'Cobro mensual parqueadero moto');

-- Extender ENUM de conceptos_cobro si no tiene 'parqueadero'
SET @col_type2 = (
    SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'conceptos_cobro'
      AND COLUMN_NAME  = 'tipo'
);
SET @sql2 = IF(
    @col_type2 NOT LIKE '%parqueadero%',
    "ALTER TABLE conceptos_cobro MODIFY COLUMN tipo ENUM('administracion','arriendo','multa','cuota_extraordinaria','parqueadero') NOT NULL",
    "SELECT 'conceptos_cobro.tipo ya actualizado' AS info"
);
PREPARE stmt FROM @sql2; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO conceptos_cobro (nombre, tipo, aplica_mora, activo) VALUES
    ('Parqueadero Carro', 'parqueadero', 0, 1),
    ('Parqueadero Moto',  'parqueadero', 0, 1);

-- ────────────────────────────────────────────────────────────
-- MIGRACIÓN 008: Día de cobro en usuarios + conceptos de parqueo separados
-- ────────────────────────────────────────────────────────────
ALTER TABLE usuarios
    ADD COLUMN IF NOT EXISTS dia_cobro TINYINT UNSIGNED DEFAULT NULL
    COMMENT 'Día del mes (1-28) para generar factura automáticamente';

-- Renombrar 'Parqueadero' a 'Parqueadero Carro' si existe el nombre antiguo
UPDATE conceptos_cobro
    SET nombre = 'Parqueadero Carro'
    WHERE tipo = 'parqueadero' AND nombre = 'Parqueadero';

-- ────────────────────────────────────────────────────────────
-- MIGRACIÓN 009: Tarifa combinada carro + moto
-- ────────────────────────────────────────────────────────────
INSERT IGNORE INTO parametros (clave, valor, descripcion) VALUES
    ('cargo_parqueadero_ambos', 130000.0000, 'Cobro mensual parqueadero carro + moto');

INSERT IGNORE INTO conceptos_cobro (nombre, tipo, aplica_mora, activo) VALUES
    ('Parqueadero Carro + Moto', 'parqueadero', 0, 1);
