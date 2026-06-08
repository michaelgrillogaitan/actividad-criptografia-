-- Migración 005: Renombrar rol 'residente' a 'titular'
-- Ejecutar en la base de datos kabash_retail

-- 1. Renombrar el rol
UPDATE roles SET nombre = 'titular' WHERE nombre = 'residente';

-- 2. Actualizar el enum de categorias_ticket
ALTER TABLE categorias_ticket
    MODIFY COLUMN rol ENUM('titular','celador') NOT NULL DEFAULT 'titular';

UPDATE categorias_ticket SET rol = 'titular' WHERE rol = 'residente';
