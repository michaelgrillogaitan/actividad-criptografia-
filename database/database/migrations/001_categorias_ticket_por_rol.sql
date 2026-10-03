-- Migración: Agrega columna rol y reemplaza categorías de tickets
-- Ejecutar en phpMyAdmin o consola MySQL sobre la BD kabash_retail

SET FOREIGN_KEY_CHECKS = 0;

ALTER TABLE categorias_ticket
    MODIFY nombre VARCHAR(100) NOT NULL,
    ADD COLUMN rol ENUM('residente','celador') NOT NULL DEFAULT 'residente' AFTER nombre;

TRUNCATE TABLE categorias_ticket;

SET FOREIGN_KEY_CHECKS = 1;

INSERT INTO categorias_ticket (nombre, rol) VALUES
    ('Solicitud ingreso de trasteo', 'residente'),
    ('Solicitud salida de muebles, electrodomésticos u otros', 'residente'),
    ('Solicitud alquiler salón social', 'residente'),
    ('Reportar novedad en zonas comunes', 'residente'),
    ('Solicitud de mantenimiento interno del apartamento', 'residente'),
    ('Reporte de daños estructurales o filtraciones', 'residente'),
    ('Autorización ingreso de técnicos o proveedores', 'residente'),
    ('Solicitud de paz y salvo', 'residente'),
    ('Solicitud certificado de residencia', 'residente'),
    ('Solicitud copia de factura o estado de cuenta', 'residente'),
    ('Solicitud acuerdo de pago', 'residente'),
    ('Registro o actualización de vehículo', 'residente'),
    ('Reporte de vehículo desconocido', 'residente'),
    ('Solicitud cambio de parqueadero', 'residente'),
    ('Registro de mascota', 'residente'),
    ('Reporte de incidente con mascota', 'residente'),
    ('Queja relacionada con mascotas', 'residente'),
    ('Reporte de ruido excesivo', 'residente'),
    ('Reporte de comportamiento inadecuado', 'residente'),
    ('Conflictos entre vecinos', 'residente'),
    ('Reporte de paquete no entregado', 'residente'),
    ('Reportar queja o reclamo', 'residente'),
    ('Enviar sugerencia o propuesta de mejora', 'residente'),
    ('Llamado de atención por ruido excesivo', 'celador'),
    ('Pelea o conflicto entre vecinos', 'celador'),
    ('Daño a zonas comunes', 'celador'),
    ('Comportamiento inadecuado de residentes o visitantes', 'celador'),
    ('Consumo de alcohol en zonas no permitidas', 'celador'),
    ('Uso indebido de zonas comunes', 'celador'),
    ('Mascota sin correa o sin control', 'celador'),
    ('Incidente con mascota', 'celador'),
    ('Vehículo mal parqueado', 'celador'),
    ('Vehículo no autorizado', 'celador'),
    ('Obstrucción de parqueadero o zona de circulación', 'celador'),
    ('Persona sospechosa dentro del conjunto', 'celador'),
    ('Visitante no autorizado', 'celador'),
    ('Domiciliario o proveedor no autorizado', 'celador'),
    ('Puerta, reja o acceso abierto indebidamente', 'celador'),
    ('Falla en cámaras de seguridad', 'celador'),
    ('Falla en iluminación de zonas comunes', 'celador'),
    ('Falla en ascensor', 'celador'),
    ('Fuga de agua o filtración visible', 'celador'),
    ('Emergencia médica', 'celador'),
    ('Incidente de seguridad', 'celador'),
    ('Hurto o intento de hurto', 'celador'),
    ('Daño en cerraduras, puertas o accesos', 'celador'),
    ('Basura o escombros en zonas comunes', 'celador'),
    ('Mal manejo de residuos', 'celador'),
    ('Reporte de trasteo no autorizado', 'celador'),
    ('Reporte de mudanza fuera de horario', 'celador'),
    ('Alteración del orden público', 'celador'),
    ('Reporte de objeto abandonado', 'celador'),
    ('Novedad general de turno', 'celador');
