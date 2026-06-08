-- Migración 006: Tabla de residentes del hogar registrados por el titular
-- Los titulares pueden registrar las personas que viven en su apartamento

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
