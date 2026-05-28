-- Migración: Agrega rol convivencia y columna reenviado_convivencia en tickets
-- Ejecutar en phpMyAdmin o consola MySQL sobre la BD kabash_retail

INSERT IGNORE INTO roles (nombre) VALUES ('convivencia');

ALTER TABLE tickets
    ADD COLUMN reenviado_convivencia TINYINT(1) NOT NULL DEFAULT 0
    AFTER asignado_a;
