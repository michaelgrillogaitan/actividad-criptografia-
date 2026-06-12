<?php
require_once __DIR__ . '/BaseModel.php';

class FacturaModel extends BaseModel {

    // Devuelve todas las facturas de un usuario con su estado semáforo
    public function getByUsuario(int $usuarioId, bool $soloActivas = true): array {
        $sql = "SELECT f.*, cc.nombre AS concepto, cc.tipo,
                       t.nombre AS torre, a.numero AS apartamento,
                       CASE
                           WHEN f.estado = 'pagado'   THEN 'verde'
                           WHEN f.estado = 'mora'     THEN 'rojo'
                           ELSE 'amarillo'
                       END AS semaforo
                FROM facturas f
                JOIN conceptos_cobro cc ON cc.id = f.concepto_id
                JOIN apartamentos    a  ON a.id  = f.apartamento_id
                JOIN torres          t  ON t.id  = a.torre_id
                WHERE f.usuario_id = ?";
        if ($soloActivas) {
            $sql .= " AND f.status_archivado = 0";
        }
        $sql .= " ORDER BY f.periodo DESC";
        return $this->query($sql, [$usuarioId])->fetchAll();
    }

    public function getMapaTorres(): array {
        $tieneParqueadero = $this->columnaExiste('historial_propiedad', 'tipo_parqueadero');
        $tieneDiaCobro    = $this->columnaExiste('usuarios', 'dia_cobro');

        $tieneVehiculo    = $this->columnaExiste('usuarios', 'tipo_vehiculo');
        $tienePlaca       = $this->columnaExiste('usuarios', 'placa_vehiculo');
        $parqSql   = $tieneParqueadero ? ', hp.tipo_parqueadero' : '';
        $diaSql    = $tieneDiaCobro    ? ', u.dia_cobro AS residente_dia_cobro' : '';
        $vehSql    = $tieneVehiculo    ? ', u.tipo_vehiculo AS residente_tipo_vehiculo' : '';
        $placaSql  = $tienePlaca       ? ', u.placa_vehiculo AS residente_placa_vehiculo' : '';
        $groupParq = $tieneParqueadero ? ', hp.tipo_parqueadero' : '';
        $groupDia  = $tieneDiaCobro    ? ', u.dia_cobro' : '';
        $groupVeh  = $tieneVehiculo    ? ', u.tipo_vehiculo' : '';
        $groupPla  = $tienePlaca       ? ', u.placa_vehiculo' : '';

        $rows = $this->query(
            "SELECT t.id AS torre_id, t.nombre AS torre,
                    a.id AS apartamento_id, a.numero,
                    u.id AS residente_id,
                    u.nombre AS residente_nombre, u.apellido AS residente_apellido,
                    u.email AS residente_email, u.telefono AS residente_telefono,
                    u.documento_identidad AS residente_documento
                    {$diaSql}{$vehSql}{$placaSql},
                    hp.tipo_relacion{$parqSql},
                    CASE
                        WHEN hp.usuario_id IS NULL THEN 'vacio'
                        WHEN MAX(CASE f.estado WHEN 'mora'      THEN 1 ELSE 0 END) = 1 THEN 'mora'
                        WHEN MAX(CASE f.estado WHEN 'pendiente' THEN 1 ELSE 0 END) = 1 THEN 'pendiente'
                        WHEN MAX(CASE f.estado WHEN 'pagado'    THEN 1 ELSE 0 END) = 1 THEN 'pagado'
                        ELSE 'sin_facturas'
                    END AS estado,
                    COALESCE(SUM(CASE WHEN f.estado != 'pagado' THEN f.total ELSE 0 END), 0) AS deuda_total
             FROM torres t
             JOIN apartamentos a  ON a.torre_id = t.id AND a.activo = 1
             LEFT JOIN historial_propiedad hp ON hp.apartamento_id = a.id AND hp.fecha_fin IS NULL
             LEFT JOIN usuarios u  ON u.id = hp.usuario_id AND u.activo = 1
             LEFT JOIN facturas f  ON f.usuario_id = hp.usuario_id AND f.status_archivado = 0
             GROUP BY t.id, t.nombre, a.id, a.numero,
                      u.id, u.nombre, u.apellido, u.email, u.telefono, u.documento_identidad
                      {$groupDia}{$groupVeh}{$groupPla}, hp.tipo_relacion{$groupParq}, hp.usuario_id
             ORDER BY t.nombre, CAST(a.numero AS UNSIGNED), a.numero"
        )->fetchAll();

        if (!$tieneParqueadero) {
            foreach (array_keys($rows) as $i) { $rows[$i]['tipo_parqueadero']         = 'ninguno'; }
        }
        if (!$tieneDiaCobro) {
            foreach (array_keys($rows) as $i) { $rows[$i]['residente_dia_cobro']      = null; }
        }
        if (!$tieneVehiculo) {
            foreach (array_keys($rows) as $i) { $rows[$i]['residente_tipo_vehiculo']  = 'ninguno'; }
        }
        if (!$tienePlaca) {
            foreach (array_keys($rows) as $i) { $rows[$i]['residente_placa_vehiculo'] = null; }
        }
        return $rows;
    }


    public function getMonitorMorosidad(): array {
        return $this->query(
            "SELECT u.id, u.nombre, u.apellido,
                    t.nombre AS torre, a.numero AS apartamento,
                    hp.tipo_relacion,
                    COALESCE(SUM(CASE WHEN f.estado != 'pagado' THEN f.total ELSE 0 END), 0) AS total_deuda,
                    COUNT(CASE WHEN f.estado = 'mora'      THEN 1 END) AS facturas_mora,
                    COUNT(CASE WHEN f.estado = 'pendiente' THEN 1 END) AS facturas_pendiente,
                    COUNT(CASE WHEN f.estado = 'pagado'    THEN 1 END) AS facturas_pagadas,
                    CASE
                        WHEN COUNT(CASE WHEN f.estado = 'mora'      THEN 1 END) > 0 THEN 'mora'
                        WHEN COUNT(CASE WHEN f.estado = 'pendiente' THEN 1 END) > 0 THEN 'pendiente'
                        WHEN COUNT(CASE WHEN f.estado = 'pagado'    THEN 1 END) > 0 THEN 'pagado'
                        ELSE 'sin_facturas'
                    END AS estado_peor
             FROM usuarios u
             JOIN roles r ON r.id = u.rol_id AND r.nombre IN ('titular','residente')
             LEFT JOIN historial_propiedad hp ON hp.usuario_id = u.id AND hp.fecha_fin IS NULL
             LEFT JOIN apartamentos a ON a.id = hp.apartamento_id
             LEFT JOIN torres t       ON t.id = a.torre_id
             LEFT JOIN facturas f     ON f.usuario_id = u.id AND f.status_archivado = 0
             WHERE u.activo = 1
             GROUP BY u.id, u.nombre, u.apellido, t.nombre, a.numero, hp.tipo_relacion
             ORDER BY
                 COUNT(CASE WHEN f.estado = 'mora'      THEN 1 END) DESC,
                 COUNT(CASE WHEN f.estado = 'pendiente' THEN 1 END) DESC,
                 total_deuda DESC,
                 u.apellido ASC"
        )->fetchAll();
    }

    public function getResumenGlobal(): array {
        $sql = "SELECT estado,
                       COUNT(*) AS total,
                       SUM(total) AS monto_total
                FROM facturas
                WHERE status_archivado = 0
                GROUP BY estado";
        return $this->query($sql)->fetchAll();
    }

    // Calcula mora en función de parámetros configurados y actualiza la factura
    // Recalcula mora de una factura individual (para auditoría manual del admin)
    public function calcularYAplicarMora(int $facturaId): float {
        $this->query(
            "UPDATE facturas f
             JOIN parametros p_tasa ON p_tasa.clave = 'tasa_interes_mora'
             JOIN parametros p_tope ON p_tope.clave = 'tope_legal_mora'
             SET f.estado = 'mora',
                 f.mora_acumulada = ROUND(
                     f.monto_base * LEAST(p_tasa.valor / 30, p_tope.valor) * DATEDIFF(CURDATE(), f.fecha_limite),
                     2
                 )
             WHERE f.id = ?
               AND f.estado != 'pagado'
               AND f.fecha_limite < CURDATE()",
            [$facturaId]
        );
        $row = $this->query("SELECT mora_acumulada FROM facturas WHERE id = ?", [$facturaId])->fetch();
        return $row ? (float) $row['mora_acumulada'] : 0.0;
    }

    // Aplica mora automática a todas las facturas vencidas (se llama en cada carga de página)
    public function actualizarMora(): int {
        $stmt = $this->query(
            "UPDATE facturas f
             JOIN parametros p_tasa ON p_tasa.clave = 'tasa_interes_mora'
             JOIN parametros p_tope ON p_tope.clave = 'tope_legal_mora'
             SET f.estado = 'mora',
                 f.mora_acumulada = ROUND(
                     f.monto_base * LEAST(p_tasa.valor / 30, p_tope.valor) * DATEDIFF(CURDATE(), f.fecha_limite),
                     2
                 )
             WHERE f.estado IN ('pendiente', 'mora')
               AND f.fecha_limite < CURDATE()
               AND f.status_archivado = 0"
        );
        return $stmt->rowCount();
    }

    public function archivarAntiguas(): int {
        $stmt = $this->query(
            "UPDATE facturas SET status_archivado = 1
             WHERE status_archivado = 0 AND creado_en < DATE_SUB(NOW(), INTERVAL 4 MONTH)"
        );
        return $stmt->rowCount();
    }

    public function getById(int $id): array|false {
        return $this->query("SELECT * FROM facturas WHERE id = ?", [$id])->fetch();
    }

    public function actualizar(int $id, array $data): void {
        $this->query(
            "UPDATE facturas
             SET concepto_id  = ?,
                 monto_base   = ?,
                 periodo      = ?,
                 fecha_limite = ?,
                 estado       = ?
             WHERE id = ?",
            [
                $data['concepto_id'],
                $data['monto_base'],
                $data['periodo'],
                $data['fecha_limite'],
                $data['estado'],
                $id,
            ]
        );
    }

    public function crear(array $data): int {
        $this->query(
            "INSERT INTO facturas (usuario_id, apartamento_id, concepto_id, periodo, monto_base, cargo_gestion, fecha_limite)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $data['usuario_id'],
                $data['apartamento_id'],
                $data['concepto_id'],
                $data['periodo'],
                $data['monto_base'],
                $data['cargo_gestion'],
                $data['fecha_limite'],
            ]
        );
        return (int) $this->db->lastInsertId();
    }

    public function getConceptosFacturables(): array {
        return $this->query(
            "SELECT id, nombre, tipo, valor_defecto FROM conceptos_cobro
             WHERE tipo IN ('administracion','multa','parqueadero') AND activo = 1
             ORDER BY tipo, nombre"
        )->fetchAll();
    }

    public function generarParqueaderoAutomatico(): int {
        $rowCarro = $this->query(
            "SELECT id FROM conceptos_cobro WHERE tipo = 'parqueadero' AND nombre LIKE '%Carro%' AND nombre NOT LIKE '%Moto%' AND activo = 1 LIMIT 1"
        )->fetch();
        $idCarro = is_array($rowCarro) ? $rowCarro['id'] : null;

        $rowMoto = $this->query(
            "SELECT id FROM conceptos_cobro WHERE tipo = 'parqueadero' AND nombre LIKE '%Moto%' AND nombre NOT LIKE '%Carro%' AND activo = 1 LIMIT 1"
        )->fetch();
        $idMoto = is_array($rowMoto) ? $rowMoto['id'] : null;

        $rowAmbos = $this->query(
            "SELECT id FROM conceptos_cobro WHERE tipo = 'parqueadero' AND nombre LIKE '%Carro%' AND nombre LIKE '%Moto%' AND activo = 1 LIMIT 1"
        )->fetch();
        $idAmbos = is_array($rowAmbos) ? $rowAmbos['id'] : null;

        if (!$idCarro || !$idMoto) return 0;

        $periodo = date('Y-m-01');

        $precioCarro = $this->getParametro('cargo_parqueadero_carro');
        $precioMoto  = $this->getParametro('cargo_parqueadero_moto');
        $precioAmbos = $this->getParametro('cargo_parqueadero_ambos');
        $diasPago    = max(1, (int) ($this->getParametro('dias_pago') ?: 30));
        $ts          = strtotime("+{$diasPago} days");
        $limite      = $ts !== false ? date('Y-m-d', $ts) : date('Y-m-d', strtotime('+30 days'));

        $titulares = $this->query(
            "SELECT hp.usuario_id, hp.apartamento_id, hp.tipo_parqueadero
             FROM historial_propiedad hp
             JOIN usuarios u ON u.id = hp.usuario_id AND u.activo = 1
             WHERE hp.fecha_fin IS NULL
               AND hp.tipo_parqueadero != 'ninguno'
               AND u.dia_cobro IS NOT NULL
               AND u.dia_cobro <= DAY(CURDATE())
               AND DATE(u.creado_en) <= DATE(CONCAT(DATE_FORMAT(CURDATE(), '%Y-%m-'), LPAD(u.dia_cobro, 2, '0')))"
        )->fetchAll();

        $count = 0;
        foreach ($titulares as $t) {
            $cobros = match($t['tipo_parqueadero']) {
                'carro' => [[$idCarro,  $precioCarro]],
                'moto'  => [[$idMoto,   $precioMoto]],
                'ambos' => $idAmbos && $precioAmbos > 0
                           ? [[$idAmbos, $precioAmbos]]
                           : [[$idCarro, $precioCarro], [$idMoto, $precioMoto]],
                default => [],
            };
            foreach ($cobros as [$conceptoId, $monto]) {
                if ($monto <= 0) continue;
                $existe = $this->query(
                    "SELECT 1 FROM facturas WHERE usuario_id=? AND apartamento_id=? AND periodo=? AND concepto_id=?",
                    [$t['usuario_id'], $t['apartamento_id'], $periodo, $conceptoId]
                )->fetch();
                if (!$existe) {
                    $this->query(
                        "INSERT INTO facturas (usuario_id, apartamento_id, concepto_id, periodo, monto_base, cargo_gestion, fecha_limite, generada_auto)
                         VALUES (?, ?, ?, ?, ?, 0, ?, 1)",
                        [$t['usuario_id'], $t['apartamento_id'], $conceptoId, $periodo, $monto, $limite]
                    );
                    $count++;
                }
            }
        }
        return $count;
    }

    public function getParametro(string $clave): float {
        $row = $this->query("SELECT valor FROM parametros WHERE clave = ?", [$clave])->fetch();
        return $row ? (float) $row['valor'] : 0.0;
    }

    // Descuento por pago puntual: devuelve el monto a descontar si la factura aún está dentro del plazo.
    public function calcularDescuentoPuntual(array $factura): float {
        if ($factura['estado'] !== 'pendiente') return 0.0;
        $dias  = (int) $this->getParametro('dias_descuento_puntual');
        $monto = $this->getParametro('descuento_puntual');
        if ($dias <= 0 || $monto <= 0) return 0.0;
        $limite = strtotime("+{$dias} days", strtotime($factura['creado_en']));
        if (time() <= $limite) {
            return min($monto, (float) $factura['total']);
        }
        return 0.0;
    }

    public function actualizarParametro(string $clave, float $valor): void {
        $this->query(
            "INSERT INTO parametros (clave, valor)
             VALUES (?, ?)
             ON DUPLICATE KEY UPDATE valor = VALUES(valor)",
            [$clave, $valor]
        );
    }

    public function agregarConceptoMulta(string $nombre, ?float $valorDefecto = null): int {
        $this->query(
            "INSERT INTO conceptos_cobro (nombre, tipo, aplica_mora, activo, valor_defecto) VALUES (?, 'multa', 1, 1, ?)",
            [trim($nombre), $valorDefecto]
        );
        return (int) $this->db->lastInsertId();
    }

    public function editarConceptoMulta(int $id, string $nombre, ?float $valorDefecto): void {
        $this->query(
            "UPDATE conceptos_cobro SET nombre = ?, valor_defecto = ? WHERE id = ? AND tipo = 'multa'",
            [trim($nombre), $valorDefecto, $id]
        );
    }

    public function generarMesAutomatico(): int {
        $stmt = $this->query(
            "INSERT INTO facturas
                 (usuario_id, apartamento_id, concepto_id, periodo, monto_base, cargo_gestion, fecha_limite, generada_auto)
             SELECT hp.usuario_id, hp.apartamento_id,
                    (SELECT id FROM conceptos_cobro WHERE tipo = 'administracion' AND activo = 1 LIMIT 1),
                    DATE_FORMAT(CURDATE(), '%Y-%m-01'),
                    (SELECT valor FROM parametros WHERE clave = 'cargo_administracion'),
                    1000,
                    DATE_ADD(CURDATE(), INTERVAL (SELECT COALESCE(valor, 30) FROM parametros WHERE clave = 'dias_pago') DAY),
                    1
             FROM historial_propiedad hp
             JOIN usuarios u ON u.id = hp.usuario_id AND u.activo = 1
             WHERE hp.fecha_fin IS NULL
               AND u.dia_cobro IS NOT NULL
               AND u.dia_cobro <= DAY(CURDATE())
               AND DATE(u.creado_en) <= DATE(CONCAT(DATE_FORMAT(CURDATE(), '%Y-%m-'), LPAD(u.dia_cobro, 2, '0')))
               AND NOT EXISTS (
                   SELECT 1 FROM facturas f
                   WHERE f.usuario_id     = hp.usuario_id
                     AND f.apartamento_id = hp.apartamento_id
                     AND f.periodo        = DATE_FORMAT(CURDATE(), '%Y-%m-01')
                     AND f.concepto_id    = (SELECT id FROM conceptos_cobro WHERE tipo = 'administracion' AND activo = 1 LIMIT 1)
               )"
        );
        return $stmt->rowCount();
    }

    public function eliminar(int $id): bool {
        $pagos = $this->query(
            "SELECT COUNT(*) AS total FROM pagos WHERE factura_id = ?", [$id]
        )->fetch();
        if ((int)$pagos['total'] > 0) {
            return false;
        }
        $this->query("DELETE FROM facturas WHERE id = ?", [$id]);
        return true;
    }

    public function marcarPagado(int $facturaId): void {
        $this->query(
            "UPDATE facturas SET estado = 'pagado', mora_acumulada = 0 WHERE id = ?",
            [$facturaId]
        );
    }

    // Estadísticas para el contador
    public function getReporteFinanciero(string $desde, string $hasta): array {
        $sql = "SELECT cc.tipo, cc.nombre AS concepto,
                       COUNT(*) AS cantidad,
                       SUM(f.monto_base) AS base,
                       SUM(f.mora_acumulada) AS mora,
                       SUM(f.total) AS total_general
                FROM facturas f
                JOIN conceptos_cobro cc ON cc.id = f.concepto_id
                WHERE f.periodo BETWEEN ? AND ?
                GROUP BY cc.id
                ORDER BY total_general DESC";
        return $this->query($sql, [$desde, $hasta])->fetchAll();
    }
}
