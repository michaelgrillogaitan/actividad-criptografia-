-- Migración 008: Día de cobro por titular y conceptos de parqueadero separados

-- 1. Día del mes en que se genera la factura de administración del titular
ALTER TABLE usuarios
    ADD COLUMN dia_cobro TINYINT UNSIGNED DEFAULT NULL
    COMMENT 'Día del mes (1-28) para generar factura de administración automáticamente';

-- 2. Separar el concepto "Parqueadero" en carro y moto
UPDATE conceptos_cobro SET nombre = 'Parqueadero Carro' WHERE tipo = 'parqueadero' AND nombre = 'Parqueadero';
INSERT INTO conceptos_cobro (nombre, tipo, aplica_mora, activo) VALUES ('Parqueadero Moto', 'parqueadero', 0, 1);
