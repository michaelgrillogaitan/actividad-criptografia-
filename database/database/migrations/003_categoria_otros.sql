-- Migración: Agrega categoría "Otros" para residente y celador
INSERT INTO categorias_ticket (nombre, rol) VALUES
    ('Otros', 'residente'),
    ('Otros', 'celador');
