-- =============================================================
-- MIGRACIÓN 004: Eliminar funcionalidad de Arriendo
-- El sistema pasa a gestionar exclusivamente cobros de Administración,
-- multas e intereses asociados.
-- Ejecutar en kabash_retail
-- =============================================================

USE kabash_retail;

-- -------------------------------------------------------------
-- 1. Desactivar el concepto de cobro "Arriendo"
--    (no se elimina para preservar histórico de facturas)
-- -------------------------------------------------------------
UPDATE conceptos_cobro
   SET activo = 0
 WHERE tipo = 'arriendo';

-- -------------------------------------------------------------
-- 2. Actualizar tipo_relacion por defecto en historial_propiedad
--    Los arrendatarios existentes se convierten en propietarios
--    para mantener coherencia con el nuevo modelo.
--    EJECUTAR SOLO si no necesitas conservar la distinción histórica.
-- -------------------------------------------------------------
-- UPDATE historial_propiedad SET tipo_relacion = 'propietario' WHERE tipo_relacion = 'arrendatario';

-- -------------------------------------------------------------
-- 3. Cambiar el ENUM de tipo_relacion a solo 'propietario'
--    EJECUTAR SOLO después del UPDATE anterior (paso 2).
--    Si hay registros 'arrendatario' activos, este ALTER fallará.
-- -------------------------------------------------------------
-- ALTER TABLE historial_propiedad
--     MODIFY COLUMN tipo_relacion ENUM('propietario') NOT NULL DEFAULT 'propietario';

-- -------------------------------------------------------------
-- 4. Marcar monto_arriendo como obsoleto (columna se deja NULL)
--    La columna se conserva para no romper datos históricos.
--    Puedes eliminarla cuando confirmes que no hay referencias.
-- -------------------------------------------------------------
UPDATE historial_propiedad
   SET monto_arriendo = NULL
 WHERE fecha_fin IS NULL;

-- Para eliminarla completamente en el futuro (acción irreversible):
-- ALTER TABLE historial_propiedad DROP COLUMN monto_arriendo;

-- -------------------------------------------------------------
-- 5. Actualizar el procedimiento almacenado sp_generar_facturas_mes
--    Elimina el filtro por tipo_relacion = 'arrendatario':
--    ahora genera para TODOS los residentes activos.
-- -------------------------------------------------------------
DROP PROCEDURE IF EXISTS sp_generar_facturas_mes;

DELIMITER $$

CREATE PROCEDURE sp_generar_facturas_mes(IN p_periodo DATE)
BEGIN
    DECLARE v_cargo DECIMAL(12,2);
    SELECT valor INTO v_cargo FROM parametros WHERE clave = 'cargo_administracion';

    INSERT INTO facturas
        (usuario_id, apartamento_id, concepto_id, periodo, monto_base, cargo_gestion, fecha_limite, generada_auto)
    SELECT
        ra.usuario_id,
        ra.apartamento_id,
        1 AS concepto_id,
        p_periodo,
        v_cargo,
        v_cargo,
        LAST_DAY(p_periodo),
        1
    FROM v_residentes_activos ra
    WHERE NOT EXISTS (
        SELECT 1 FROM facturas f
         WHERE f.usuario_id     = ra.usuario_id
           AND f.apartamento_id = ra.apartamento_id
           AND f.periodo        = p_periodo
           AND f.concepto_id    = 1
    );
END$$

DELIMITER ;

-- -------------------------------------------------------------
-- 6. Verificación: confirma que no quedan conceptos de arriendo activos
-- -------------------------------------------------------------
SELECT id, nombre, tipo, activo
  FROM conceptos_cobro
 WHERE tipo = 'arriendo';
-- Debe retornar 0 filas activas (activo = 0 o sin resultados).
