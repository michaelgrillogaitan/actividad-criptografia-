-- Migración 011: Sistema completo de parqueaderos

-- 1. Tipo de vehículo declarado por el titular
ALTER TABLE usuarios
    ADD COLUMN IF NOT EXISTS tipo_vehiculo
        ENUM('ninguno','carro','moto','ambos') NOT NULL DEFAULT 'ninguno';

-- 2. Zonas de parqueadero (carro o moto)
CREATE TABLE IF NOT EXISTS zonas_parqueadero (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre     VARCHAR(80)  NOT NULL,
    tipo       ENUM('carro','moto') NOT NULL,
    activo     TINYINT(1)   DEFAULT 1,
    creado_en  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 3. Parqueaderos individuales dentro de cada zona
CREATE TABLE IF NOT EXISTS parqueaderos (
    id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    zona_id  INT UNSIGNED NOT NULL,
    numero   VARCHAR(20)  NOT NULL,
    activo   TINYINT(1)   DEFAULT 1,
    FOREIGN KEY (zona_id) REFERENCES zonas_parqueadero(id)
) ENGINE=InnoDB;

-- 4. Asignaciones de parqueadero a titular
CREATE TABLE IF NOT EXISTS asignaciones_parqueadero (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parqueadero_id  INT UNSIGNED NOT NULL,
    usuario_id      INT UNSIGNED NOT NULL,
    fecha_inicio    DATE         NOT NULL,
    fecha_fin       DATE         NULL,
    asignado_por    INT UNSIGNED NULL,
    tipo_asignacion ENUM('manual','sorteo') NOT NULL DEFAULT 'manual',
    creado_en       TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parqueadero_id) REFERENCES parqueaderos(id),
    FOREIGN KEY (usuario_id)     REFERENCES usuarios(id)
) ENGINE=InnoDB;
