-- Migración 007: Sistema de parqueadero por titular

-- 1. Agregar tipo de parqueadero al historial de propiedad
ALTER TABLE historial_propiedad
    ADD COLUMN tipo_parqueadero ENUM('ninguno','carro','moto','ambos') NOT NULL DEFAULT 'ninguno';

-- 2. Parámetros de tarifa (ajustar los valores según las tarifas del conjunto)
INSERT INTO parametros (clave, valor, descripcion) VALUES
    ('cargo_parqueadero_carro', 80000.0000, 'Cobro mensual parqueadero carro'),
    ('cargo_parqueadero_moto',  50000.0000, 'Cobro mensual parqueadero moto');

-- 3. Tipo de concepto para parqueadero
ALTER TABLE conceptos_cobro
    MODIFY COLUMN tipo ENUM('administracion','arriendo','multa','cuota_extraordinaria','parqueadero') NOT NULL;

INSERT INTO conceptos_cobro (nombre, tipo, aplica_mora, activo) VALUES
    ('Parqueadero', 'parqueadero', 0, 1);
