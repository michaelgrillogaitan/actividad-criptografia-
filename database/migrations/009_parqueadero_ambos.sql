-- Migración 009: Tarifa combinada para titular con carro y moto

INSERT INTO parametros (clave, valor, descripcion) VALUES
    ('cargo_parqueadero_ambos', 130000.0000, 'Cobro mensual parqueadero carro + moto (valor combinado)');

INSERT INTO conceptos_cobro (nombre, tipo, aplica_mora, activo) VALUES
    ('Parqueadero Carro + Moto', 'parqueadero', 0, 1);
