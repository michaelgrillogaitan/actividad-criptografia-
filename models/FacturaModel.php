<?php
require_once __DIR__ . '/BaseModel.php';

class FacturaModel extends BaseModel {

    private static array $paramCache = [];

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

    // Facturas de un apartamento, con el mismo formato que getByUsuario(). Lo usa el
    // «Estado de cartera por apartamento» de Cartera y Finanzas (PDF y Excel).
    public function getByApartamento(int $apartamentoId, bool $soloActivas = true): array {
        $sql = "SELECT f.*, cc.nombre AS concepto, cc.tipo,
                       t.nombre AS torre, a.numero AS apartamento,
                       u.nombre, u.apellido, u.documento_identidad,
                       CASE
                           WHEN f.estado = 'pagado'   THEN 'verde'
                           WHEN f.estado = 'mora'     THEN 'rojo'
                           ELSE 'amarillo'
                       END AS semaforo
                FROM facturas f
                JOIN conceptos_cobro cc ON cc.id = f.concepto_id
                JOIN apartamentos    a  ON a.id  = f.apartamento_id
                JOIN torres          t  ON t.id  = a.torre_id
                JOIN usuarios        u  ON u.id  = f.usuario_id
                WHERE f.apartamento_id = ?";
        if ($soloActivas) {
            $sql .= " AND f.status_archivado = 0";
        }
        $sql .= " ORDER BY f.periodo DESC";
        return $this->query($sql, [$apartamentoId])->fetchAll();
    }

    // Datos de la unidad y de su titular vigente, para encabezar el estado de cartera.
    public function getApartamentoConTitular(int $apartamentoId): array|false {
        return $this->query(
            "SELECT a.id, a.numero AS apartamento, t.nombre AS torre,
                    u.nombre, u.apellido, u.documento_identidad
             FROM apartamentos a
             JOIN torres t ON t.id = a.torre_id
             LEFT JOIN historial_propiedad hp ON hp.apartamento_id = a.id AND hp.fecha_fin IS NULL
             LEFT JOIN usuarios u ON u.id = hp.usuario_id AND u.activo = 1
             WHERE a.id = ?
             ORDER BY hp.id DESC
             LIMIT 1",
            [$apartamentoId]
        )->fetch();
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

    public function getUsuariosConFacturasMora(): array {
        return $this->query(
            "SELECT u.id, u.email, u.nombre,
                    COUNT(f.id)   AS cantidad_mora,
                    SUM(f.total)  AS total_mora
             FROM facturas f
             JOIN usuarios u ON u.id = f.usuario_id
             WHERE f.estado = 'mora'
               AND f.status_archivado = 0
               AND u.activo = 1
               AND u.email IS NOT NULL
               AND u.email != ''
             GROUP BY u.id, u.email, u.nombre"
        )->fetchAll();
    }

    // Residentes con facturas recién entradas en mora aún sin notificar
    public function getUsuariosNuevaMora(): array {
        return $this->query(
            "SELECT u.id, u.email, u.nombre,
                    COUNT(f.id)   AS cantidad_mora,
                    SUM(f.total)  AS total_mora
             FROM facturas f
             JOIN usuarios u ON u.id = f.usuario_id
             WHERE f.estado = 'mora'
               AND f.notif_mora_enviada = 0
               AND f.status_archivado = 0
               AND u.activo = 1
               AND u.email IS NOT NULL
               AND u.email != ''
             GROUP BY u.id, u.email, u.nombre"
        )->fetchAll();
    }

    // Marca como notificadas las facturas en mora de UN solo usuario.
    // Se llama justo después de enviarle su correo: así, si el lote se corta a
    // mitad, lo ya enviado queda registrado y no se le reenvía en la próxima corrida.
    public function marcarMoraNotificadaUsuario(int $usuarioId): void {
        $this->query(
            "UPDATE facturas SET notif_mora_enviada = 1
             WHERE usuario_id = ? AND estado = 'mora'
               AND notif_mora_enviada = 0 AND status_archivado = 0",
            [$usuarioId]
        );
    }

    // Marca como notificadas todas las facturas en mora pendientes de aviso.
    // OJO: ya no lo usa habbit_notif_mora(), que marca usuario por usuario con
    // marcarMoraNotificadaUsuario(). Marcar el lote entero de golpe daba por
    // avisados a titulares a los que el correo nunca les salió.
    public function marcarMoraNotificada(): void {
        $this->query(
            "UPDATE facturas SET notif_mora_enviada = 1
             WHERE estado = 'mora' AND notif_mora_enviada = 0 AND status_archivado = 0"
        );
    }

    // Facturas pendientes que vencen en exactamente $dias días y aún no tienen recordatorio enviado
    public function getFacturasARecordar(int $dias = 5): array {
        return $this->query(
            "SELECT f.id, f.periodo, f.fecha_limite, f.total,
                    c.nombre AS concepto,
                    u.id AS usuario_id, u.email, u.nombre, u.apellido
             FROM facturas f
             JOIN usuarios u ON u.id = f.usuario_id
             JOIN conceptos_cobro c ON c.id = f.concepto_id
             WHERE f.estado = 'pendiente'
               AND f.status_archivado = 0
               AND f.notif_recordatorio_enviada = 0
               AND f.fecha_limite = DATE_ADD(CURDATE(), INTERVAL ? DAY)
               AND u.activo = 1
               AND u.email IS NOT NULL
               AND u.email != ''",
            [$dias]
        )->fetchAll();
    }

    public function marcarRecordatorioEnviado(array $ids): void {
        if (empty($ids)) return;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $this->query(
            "UPDATE facturas SET notif_recordatorio_enviada = 1 WHERE id IN ($placeholders)",
            $ids
        );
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

    // Igual que getById(), pero deja la fila bloqueada hasta que termine la transacción en
    // curso. La usa el pago en línea (WompiService) para que dos pagos de la misma factura
    // que llegan a la vez no la den por pagada los dos.
    public function getByIdBloqueando(int $id): array|false {
        return $this->query("SELECT * FROM facturas WHERE id = ? FOR UPDATE", [$id])->fetch();
    }

    public function actualizar(int $id, array $data): void {
        $this->query(
            "UPDATE facturas
             SET concepto_id  = ?,
                 monto_base   = ?,
                 periodo      = ?,
                 fecha_limite = ?,
                 estado       = ?,
                 -- Pasarla a pagada a mano fija la fecha (si no tenía); sacarla de pagada la borra
                 fecha_pago   = CASE WHEN ? = 'pagado' THEN COALESCE(fecha_pago, NOW()) ELSE NULL END
             WHERE id = ?",
            [
                $data['concepto_id'],
                $data['monto_base'],
                $data['periodo'],
                $data['fecha_limite'],
                $data['estado'],
                $data['estado'],
                $id,
            ]
        );
    }

    // 'notificar' => true deja la factura con su correo pendiente (notif_factura_enviada = 0):
    // lo envía habbit_notif_facturas_nuevas(). Sin esa clave queda en NULL (no aplica).
    public function crear(array $data): int {
        $this->query(
            "INSERT INTO facturas (usuario_id, apartamento_id, concepto_id, periodo, monto_base, cargo_gestion, fecha_limite, notif_factura_enviada)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $data['usuario_id'],
                $data['apartamento_id'],
                $data['concepto_id'],
                $data['periodo'],
                $data['monto_base'],
                $data['cargo_gestion'],
                $data['fecha_limite'],
                !empty($data['notificar']) ? 0 : null,
            ]
        );
        return (int) $this->db->lastInsertId();
    }

    /**
     * Facturas cuyo correo de «factura nueva» sigue pendiente, con lo que la plantilla necesita.
     * $ids las limita a las recién creadas (envío inmediato tras el cobro); sin $ids las trae
     * todas las que lleven más de $minutos esperando, que es lo que usa el cron: ese margen
     * evita que el cron y el envío inmediato de un cobro en curso manden la misma dos veces.
     */
    public function getFacturasSinNotificar(?array $ids = null, int $minutos = 0): array {
        $sql = "SELECT f.*, cc.nombre AS concepto, cc.tipo AS concepto_tipo,
                       u.email, u.nombre AS residente_nombre,
                       a.numero AS apto_num, t.nombre AS torre_nombre
                FROM facturas f
                JOIN usuarios u         ON u.id  = f.usuario_id
                JOIN conceptos_cobro cc ON cc.id = f.concepto_id
                JOIN apartamentos a     ON a.id  = f.apartamento_id
                JOIN torres t           ON t.id  = a.torre_id
                WHERE f.notif_factura_enviada = 0";
        $params = [];
        if ($ids !== null) {
            $ids = array_values(array_filter(array_map('intval', $ids)));
            if (!$ids) return [];
            $sql   .= ' AND f.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $params = $ids;
        } else {
            $sql     .= ' AND f.creado_en <= DATE_SUB(NOW(), INTERVAL ? MINUTE)';
            $params[] = $minutos;
        }
        return $this->query($sql, $params)->fetchAll();
    }

    public function marcarFacturaNotificada(int $facturaId): void {
        $this->query("UPDATE facturas SET notif_factura_enviada = 1 WHERE id = ?", [$facturaId]);
    }

    public function getConceptoNombreById(int $id): string {
        $row = $this->query("SELECT nombre FROM conceptos_cobro WHERE id = ?", [$id])->fetch();
        return $row ? (string) $row['nombre'] : '';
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
        if (isset(self::$paramCache[$clave])) return self::$paramCache[$clave];
        $apcKey = 'habbit_param_' . $clave;
        if (function_exists('apcu_fetch')) {
            $found = false;
            $val   = apcu_fetch($apcKey, $found);
            if ($found) { self::$paramCache[$clave] = $val; return $val; }
        }
        $row = $this->query("SELECT valor FROM parametros WHERE clave = ?", [$clave])->fetch();
        $val = $row ? (float) $row['valor'] : 0.0;
        self::$paramCache[$clave] = $val;
        if (function_exists('apcu_store')) apcu_store($apcKey, $val, 300);
        return $val;
    }

    // Descuento por pago puntual: devuelve el monto a descontar si la factura aún está dentro del plazo.
    public function calcularDescuentoPuntual(array $factura): float {
        $info = $this->getDescuentoPuntual($factura);
        return ($info && time() <= $info['hasta']) ? $info['monto'] : 0.0;
    }

    /**
     * Monto y vigencia del descuento por pago puntual de una factura, o null si no aplica
     * (factura no pendiente o descuento desactivado en parámetros). 'hasta' es un timestamp:
     * creado_en + dias_descuento_puntual; 'monto' es el descuento_puntual (%) aplicado solo al
     * cobro (monto_base), sin incluir el cargo de gestión, la mora ni el costo de transacción.
     * Lo usan el pago (calcularDescuentoPuntual) y el correo de la factura, para que la cifra
     * anunciada sea la misma que se descuenta.
     */
    public function getDescuentoPuntual(array $factura): ?array {
        if ($factura['estado'] !== 'pendiente') return null;
        $dias = (int) $this->getParametro('dias_descuento_puntual');
        $pct  = $this->getParametro('descuento_puntual');
        if ($dias <= 0 || $pct <= 0) return null;
        $pct   = min($pct, 100); // tope: el porcentaje no puede pasar del 100 %
        $monto = round((float) $factura['monto_base'] * $pct / 100, 2);
        return [
            'porcentaje' => $pct,
            'monto'      => min($monto, (float) $factura['monto_base']), // nunca descontar más que el cobro
            'hasta'      => strtotime("+{$dias} days", strtotime($factura['creado_en'])),
        ];
    }

    public function actualizarParametro(string $clave, float $valor): void {
        $this->query(
            "INSERT INTO parametros (clave, valor)
             VALUES (?, ?)
             ON DUPLICATE KEY UPDATE valor = VALUES(valor)",
            [$clave, $valor]
        );
        unset(self::$paramCache[$clave]);
        if (function_exists('apcu_delete')) apcu_delete('habbit_param_' . $clave);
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
                    (SELECT valor FROM parametros WHERE clave = 'cargo_gestion_sistema'),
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
        if ((int)($pagos['total'] ?? 0) > 0) {
            return false;
        }
        $this->query("DELETE FROM facturas WHERE id = ?", [$id]);
        return true;
    }

    /**
     * Último pago registrado de cada factura: [factura_id => monto_pagado]. Lo usa la
     * factura «Pagado» del titular, porque marcarPagado() pone la mora en 0 y el total
     * de la factura ya no dice cuánto se pagó. Las marcadas a mano por el admin no
     * tienen fila en pagos y no aparecen aquí.
     */
    public function getMontosPagados(array $ids): array {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) return [];
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        return $this->query(
            "SELECT p.factura_id, p.monto_pagado FROM pagos p
             JOIN (SELECT factura_id, MAX(id) AS id FROM pagos
                   WHERE factura_id IN ($marcas) GROUP BY factura_id) u ON u.id = p.id",
            $ids
        )->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function marcarPagado(int $facturaId): void {
        $this->query(
            "UPDATE facturas SET estado = 'pagado', mora_acumulada = 0, fecha_pago = NOW() WHERE id = ?",
            [$facturaId]
        );
    }

    public function getEstadisticasCartera(): array {
        // El JOIN a torres deja fuera apartamentos huérfanos (de torres ya eliminadas),
        // que inflaban el total y por lo tanto «Apartamentos al día»
        $total = (int)$this->query(
            "SELECT COUNT(*) FROM apartamentos a
             JOIN torres t ON t.id = a.torre_id
             WHERE a.activo = 1"
        )->fetchColumn();

        // Apartamentos con al menos una factura en mora real
        $enMora = (int)$this->query(
            "SELECT COUNT(DISTINCT apartamento_id) FROM facturas
             WHERE estado = 'mora' AND status_archivado = 0"
        )->fetchColumn();

        // Apartamentos con pendiente pero sin mora
        $pendiente = (int)$this->query(
            "SELECT COUNT(DISTINCT apartamento_id) FROM facturas f
             WHERE estado = 'pendiente' AND status_archivado = 0
               AND apartamento_id NOT IN (
                   SELECT DISTINCT apartamento_id FROM facturas
                   WHERE estado = 'mora' AND status_archivado = 0
               )"
        )->fetchColumn();

        $conDeuda = min($enMora + $pendiente, $total);
        return [
            'total'      => $total,
            'al_dia'     => max(0, $total - $conDeuda),
            'en_mora'    => $enMora,
            'pendiente'  => $pendiente,
        ];
    }

    public function getRecaudadoMes(): float {
        try {
            return (float)$this->query(
                "SELECT COALESCE(SUM(monto_pagado), 0) FROM pagos
                 WHERE DATE_FORMAT(fecha_pago, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')"
            )->fetchColumn();
        } catch (PDOException) { return 0.0; }
    }

    public function getMoraTotal(): float {
        return (float)$this->query(
            "SELECT COALESCE(SUM(mora_acumulada), 0) FROM facturas
             WHERE estado = 'mora' AND status_archivado = 0"
        )->fetchColumn();
    }

    // Deuda vencida promedio por apartamento en mora (la fila «Deuda promedio en mora» del
    // resumen de morosidad). Antes promediaba también las facturas pendientes sin vencer, y
    // mostraba un valor aunque no hubiera nadie en mora.
    public function getMoraPromedio(): float {
        return (float)$this->query(
            "SELECT COALESCE(AVG(deuda), 0) FROM (
                SELECT SUM(f.total) AS deuda FROM facturas f
                JOIN apartamentos a ON a.id = f.apartamento_id
                JOIN torres t       ON t.id = a.torre_id
                WHERE f.estado = 'mora' AND f.status_archivado = 0
                GROUP BY f.apartamento_id
             ) t"
        )->fetchColumn();
    }

    public function getMayorDeuda(): ?array {
        $r = $this->query(
            "SELECT t.nombre AS torre, a.numero AS apto, SUM(f.total) AS deuda_total
             FROM facturas f
             JOIN apartamentos a ON a.id = f.apartamento_id
             JOIN torres t ON t.id = a.torre_id
             WHERE f.estado IN ('pendiente','mora') AND f.status_archivado = 0
             GROUP BY f.apartamento_id, t.nombre, a.numero
             ORDER BY deuda_total DESC LIMIT 1"
        )->fetch();
        return $r ?: null;
    }

    public function getTorreConMayorMora(): ?array {
        $r = $this->query(
            "SELECT t.nombre AS torre, COUNT(DISTINCT f.apartamento_id) AS cant_aptos
             FROM facturas f
             JOIN apartamentos a ON a.id = f.apartamento_id
             JOIN torres t ON t.id = a.torre_id
             WHERE f.estado = 'mora' AND f.status_archivado = 0
             GROUP BY t.id, t.nombre
             ORDER BY cant_aptos DESC LIMIT 1"
        )->fetch();
        return $r ?: null;
    }

    public function getUltimoPago(): ?array {
        try {
            $r = $this->query(
                "SELECT p.fecha_pago, t.nombre AS torre, a.numero AS apto
                 FROM pagos p
                 JOIN facturas f ON f.id = p.factura_id
                 JOIN apartamentos a ON a.id = f.apartamento_id
                 JOIN torres t ON t.id = a.torre_id
                 ORDER BY p.fecha_pago DESC LIMIT 1"
            )->fetch();
            return $r ?: null;
        } catch (PDOException) { return null; }
    }



    public function getApartamentosPorTorre(int $torreId): array {
        return $this->query(
            "SELECT a.id, a.numero FROM apartamentos a
             WHERE a.torre_id = ? AND a.activo = 1
             ORDER BY CAST(a.numero AS UNSIGNED), a.numero",
            [$torreId]
        )->fetchAll();
    }

    public function getResidentesPorAlcance(string $alcance, int $torreId = 0, int $aptoId = 0): array {
        if ($alcance === 'todos') {
            return $this->query(
                "SELECT hp.usuario_id, hp.apartamento_id
                 FROM historial_propiedad hp
                 JOIN usuarios u ON u.id = hp.usuario_id AND u.activo = 1
                 WHERE hp.fecha_fin IS NULL"
            )->fetchAll();
        }
        if ($alcance === 'torre' && $torreId > 0) {
            return $this->query(
                "SELECT hp.usuario_id, hp.apartamento_id
                 FROM historial_propiedad hp
                 JOIN apartamentos a ON a.id = hp.apartamento_id AND a.torre_id = ?
                 JOIN usuarios u ON u.id = hp.usuario_id AND u.activo = 1
                 WHERE hp.fecha_fin IS NULL",
                [$torreId]
            )->fetchAll();
        }
        if ($alcance === 'apto' && $aptoId > 0) {
            return $this->query(
                "SELECT hp.usuario_id, hp.apartamento_id
                 FROM historial_propiedad hp
                 JOIN usuarios u ON u.id = hp.usuario_id AND u.activo = 1
                 WHERE hp.fecha_fin IS NULL AND hp.apartamento_id = ?",
                [$aptoId]
            )->fetchAll();
        }
        return [];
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

    public function getReporteResumenPeriodo(string $desde, string $hasta): array {
        $r = $this->query(
            "SELECT
                 COUNT(*)                                     AS total_facturas,
                 SUM(f.total)                                 AS total_facturado,
                 SUM(CASE WHEN f.estado='pagado'   THEN f.total ELSE 0 END) AS total_cobrado,
                 SUM(CASE WHEN f.estado!='pagado'  THEN f.total ELSE 0 END) AS por_cobrar,
                 SUM(f.mora_acumulada)                        AS mora_total,
                 COUNT(CASE WHEN f.estado='pagado'   THEN 1 END) AS cant_pagadas,
                 COUNT(CASE WHEN f.estado='pendiente'THEN 1 END) AS cant_pendientes,
                 COUNT(CASE WHEN f.estado='mora'     THEN 1 END) AS cant_mora
             FROM facturas f
             WHERE f.periodo BETWEEN ? AND ? AND f.status_archivado = 0",
            [$desde, $hasta]
        )->fetch();
        return $r ?: [];
    }

    public function getReportePorTorre(string $desde, string $hasta): array {
        return $this->query(
            "SELECT t.nombre AS torre,
                    COUNT(DISTINCT a.id)                                      AS aptos,
                    COUNT(f.id)                                                AS facturas,
                    SUM(f.total)                                               AS total_facturado,
                    SUM(CASE WHEN f.estado='pagado'   THEN f.total ELSE 0 END) AS cobrado,
                    SUM(CASE WHEN f.estado!='pagado'  THEN f.total ELSE 0 END) AS por_cobrar,
                    SUM(f.mora_acumulada)                                       AS mora
             FROM torres t
             JOIN apartamentos a  ON a.torre_id = t.id AND a.activo = 1
             LEFT JOIN facturas f ON f.apartamento_id = a.id
                                  AND f.periodo BETWEEN ? AND ?
                                  AND f.status_archivado = 0
             GROUP BY t.id
             ORDER BY t.nombre",
            [$desde, $hasta]
        )->fetchAll();
    }

    public function getReporteMensual(int $anio): array {
        return $this->query(
            "SELECT DATE_FORMAT(f.periodo, '%Y-%m') AS mes,
                    SUM(f.total)                     AS total,
                    SUM(CASE WHEN f.estado='pagado'  THEN f.total ELSE 0 END) AS cobrado,
                    SUM(f.mora_acumulada)             AS mora
             FROM facturas f
             WHERE YEAR(f.periodo) = ? AND f.status_archivado = 0
             GROUP BY mes
             ORDER BY mes",
            [$anio]
        )->fetchAll();
    }

    public function getFacturasDetallePeriodo(string $desde, string $hasta, string $estado = ''): array {
        $sql = "SELECT f.id, f.periodo, f.fecha_limite, f.estado, f.fecha_pago,
                       f.monto_base, f.cargo_gestion, f.mora_acumulada, f.total,
                       cc.nombre AS concepto, cc.tipo,
                       u.nombre, u.apellido,
                       t.nombre AS torre, a.numero AS apartamento
                FROM facturas f
                JOIN conceptos_cobro cc ON cc.id = f.concepto_id
                JOIN usuarios u         ON u.id  = f.usuario_id
                JOIN apartamentos a     ON a.id  = f.apartamento_id
                JOIN torres t           ON t.id  = a.torre_id
                WHERE f.periodo BETWEEN ? AND ? AND f.status_archivado = 0";
        $params = [$desde, $hasta];
        if ($estado && in_array($estado, ['pagado','pendiente','mora'], true)) {
            $sql    .= " AND f.estado = ?";
            $params[] = $estado;
        }
        $sql .= " ORDER BY f.periodo DESC, t.nombre, a.numero LIMIT 200";
        return $this->query($sql, $params)->fetchAll();
    }
}
