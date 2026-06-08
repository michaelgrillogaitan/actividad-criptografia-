-- Ejecutar en phpMyAdmin → selecciona kabash_retail → pestaña SQL
-- Añade todas las columnas y tablas nuevas de forma segura

USE kabash_retail;

-- 1. Día de cobro en usuarios
ALTER TABLE usuarios
    ADD COLUMN IF NOT EXISTS dia_cobro TINYINT UNSIGNED DEFAULT NULL;

-- 2. Tipo de parqueadero en historial de propiedad
ALTER TABLE historial_propiedad
    ADD COLUMN IF NOT EXISTS tipo_parqueadero
        ENUM('ninguno','carro','moto','ambos') NOT NULL DEFAULT 'ninguno';

-- 3. Tabla de residentes del hogar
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

-- 4. Renombrar rol 'residente' a 'titular'
UPDATE roles SET nombre = 'titular' WHERE nombre = 'residente';

-- 5. Actualizar enum de categorias_ticket
ALTER TABLE categorias_ticket
    MODIFY COLUMN rol ENUM('titular','celador') NOT NULL DEFAULT 'titular';
UPDATE categorias_ticket SET rol = 'titular' WHERE rol = 'residente';

-- 6. Agregar tipo parqueadero al enum de conceptos_cobro
ALTER TABLE conceptos_cobro
    MODIFY COLUMN tipo ENUM('administracion','arriendo','multa','cuota_extraordinaria','parqueadero') NOT NULL;

-- 7. Conceptos de parqueadero
INSERT IGNORE INTO conceptos_cobro (nombre, tipo, aplica_mora, activo) VALUES
    ('Parqueadero Carro',       'parqueadero', 0, 1),
    ('Parqueadero Moto',        'parqueadero', 0, 1),
    ('Parqueadero Carro + Moto','parqueadero', 0, 1);

-- 8. Parámetros de parqueadero
INSERT INTO parametros (clave, valor, descripcion) VALUES
    ('cargo_parqueadero_carro',  80000, 'Cobro mensual parqueadero carro'),
    ('cargo_parqueadero_moto',   50000, 'Cobro mensual parqueadero moto'),
    ('cargo_parqueadero_ambos', 130000, 'Cobro mensual parqueadero carro + moto')
ON DUPLICATE KEY UPDATE valor = VALUES(valor);
