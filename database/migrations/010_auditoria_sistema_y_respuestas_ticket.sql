-- Migración 010: Auditoría para sistema y respuestas de tickets

-- 1. Permitir registros de auditoría sin usuario (acciones automáticas del sistema)
ALTER TABLE logs_auditoria
    MODIFY COLUMN id_admin INT UNSIGNED NULL;
