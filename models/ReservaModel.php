<?php
require_once __DIR__ . '/BaseModel.php';

class ReservaModel extends BaseModel {

    // ── Espacios ──────────────────────────────────────────────────────

    // Horas que tiene el titular para pagar una reserva antes de que se cancele sola.
    // Si algún día se quiere configurable, esto pasa a una fila de `parametros`.
    public const HORAS_LIMITE_PAGO = 24;

    // Momento límite de pago. Son 24 h desde que se creó, pero nunca más allá del
    // inicio de la reserva: reservar para mañana a las 8am no puede dar 24 h reales.
    // Espera que la tabla `reservas` venga aliaseada como `r`.
    private const SQL_LIMITE_PAGO =
        'LEAST(r.creado_en + INTERVAL ' . self::HORAS_LIMITE_PAGO . ' HOUR,
               TIMESTAMP(r.fecha_reserva, r.hora_inicio))';

    public function getEspaciosActivos(): array {
        return $this->query(
            "SELECT * FROM espacios_reserva WHERE activo = 1 ORDER BY nombre"
        )->fetchAll();
    }

    public function getTodosEspacios(): array {
        return $this->query(
            "SELECT e.*,
                    COUNT(r.id) AS reservas_activas
             FROM espacios_reserva e
             LEFT JOIN reservas r ON r.espacio_id = e.id AND r.estado IN ('pendiente_pago','confirmada')
             GROUP BY e.id
             ORDER BY e.nombre"
        )->fetchAll();
    }

    public function crearEspacio(string $nombre, string $descripcion, float $precioHora): void {
        $this->query(
            "INSERT INTO espacios_reserva (nombre, descripcion, precio_hora) VALUES (?, ?, ?)",
            [trim($nombre), trim($descripcion), $precioHora]
        );
    }

    public function actualizarEspacio(int $id, string $nombre, string $descripcion, float $precioHora): void {
        $this->query(
            "UPDATE espacios_reserva SET nombre = ?, descripcion = ?, precio_hora = ? WHERE id = ?",
            [trim($nombre), trim($descripcion), $precioHora, $id]
        );
    }

    public function getEspacioPorId(int $id): ?array {
        $row = $this->query("SELECT * FROM espacios_reserva WHERE id = ? AND activo = 1", [$id])->fetch();
        return $row ?: null;
    }

    public function toggleEspacio(int $id): void {
        $this->query("UPDATE espacios_reserva SET activo = NOT activo WHERE id = ?", [$id]);
    }

    public function eliminarEspacio(int $id): bool {
        $activas = (int) $this->query(
            "SELECT COUNT(*) FROM reservas WHERE espacio_id = ? AND estado IN ('pendiente_pago','confirmada')", [$id]
        )->fetchColumn();
        if ($activas > 0) return false;
        $this->query("DELETE FROM espacios_reserva WHERE id = ?", [$id]);
        return true;
    }

    // ── Reservas ──────────────────────────────────────────────────────

    // Una reserva ocupa el horario mientras no esté cancelada, incluso si aún está pendiente de pago.
    public function hayConflicto(int $espacioId, string $fecha, string $horaInicio, string $horaFin, int $excluirId = 0): bool {
        $count = (int) $this->query(
            "SELECT COUNT(*) FROM reservas
             WHERE espacio_id = ? AND fecha_reserva = ? AND estado IN ('pendiente_pago','confirmada')
               AND hora_inicio < ? AND hora_fin > ? AND id != ?",
            [$espacioId, $fecha, $horaFin, $horaInicio, $excluirId]
        )->fetchColumn();
        return $count > 0;
    }

    public function crearReserva(int $espacioId, int $usuarioId, string $fecha, string $horaInicio, string $horaFin, float $precioTotal, string $codigo): int {
        $this->query(
            "INSERT INTO reservas (espacio_id, usuario_id, fecha_reserva, hora_inicio, hora_fin, precio_total, codigo_confirmacion, estado)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'pendiente_pago')",
            [$espacioId, $usuarioId, $fecha, $horaInicio, $horaFin, $precioTotal, $codigo]
        );
        return (int) $this->db->lastInsertId();
    }

    public function existeCodigo(string $codigo): bool {
        return (bool) $this->query(
            "SELECT COUNT(*) FROM reservas WHERE codigo_confirmacion = ?", [$codigo]
        )->fetchColumn();
    }

    public function vincularFactura(int $reservaId, int $facturaId): void {
        $this->query("UPDATE reservas SET factura_id = ? WHERE id = ?", [$facturaId, $reservaId]);
    }

    // Se llama al registrarse el pago de la factura: la reserva queda confirmada.
    public function confirmarPorFactura(int $facturaId): void {
        $this->query(
            "UPDATE reservas SET estado = 'confirmada' WHERE factura_id = ? AND estado = 'pendiente_pago'",
            [$facturaId]
        );
    }

    public function getPorFactura(int $facturaId): ?array {
        $row = $this->query(
            "SELECT r.*, e.nombre AS espacio,
                    u.nombre AS residente_nombre, u.apellido AS residente_apellido, u.email AS residente_email
             FROM reservas r
             JOIN espacios_reserva e ON e.id = r.espacio_id
             JOIN usuarios u ON u.id = r.usuario_id
             WHERE r.factura_id = ?",
            [$facturaId]
        )->fetch();
        return $row ?: null;
    }

    // ── Verificación del código en portería (celador / administrador) ──

    public function buscarPorCodigo(string $codigo): ?array {
        $row = $this->query(
            "SELECT r.*, e.nombre AS espacio,
                    u.nombre AS residente_nombre, u.apellido AS residente_apellido,
                    t.nombre AS torre, a.numero AS apartamento
             FROM reservas r
             JOIN espacios_reserva e ON e.id = r.espacio_id
             JOIN usuarios u ON u.id = r.usuario_id
             LEFT JOIN historial_propiedad hp ON hp.usuario_id = r.usuario_id AND hp.fecha_fin IS NULL
             LEFT JOIN apartamentos a ON a.id = hp.apartamento_id
             LEFT JOIN torres t ON t.id = a.torre_id
             WHERE r.codigo_confirmacion = ?",
            [strtoupper(trim($codigo))]
        )->fetch();
        return $row ?: null;
    }

    public function marcarCodigoVerificado(int $reservaId, int $verificadorId): void {
        $this->query(
            "UPDATE reservas SET codigo_verificado_en = NOW(), verificado_por = ? WHERE id = ?",
            [$verificadorId, $reservaId]
        );
    }

    public function getReservasDelDia(string $fecha): array {
        return $this->query(
            "SELECT r.*, e.nombre AS espacio,
                    u.nombre AS residente_nombre, u.apellido AS residente_apellido,
                    t.nombre AS torre, a.numero AS apartamento
             FROM reservas r
             JOIN espacios_reserva e ON e.id = r.espacio_id
             JOIN usuarios u ON u.id = r.usuario_id
             LEFT JOIN historial_propiedad hp ON hp.usuario_id = r.usuario_id AND hp.fecha_fin IS NULL
             LEFT JOIN apartamentos a ON a.id = hp.apartamento_id
             LEFT JOIN torres t ON t.id = a.torre_id
             WHERE r.fecha_reserva = ? AND r.estado = 'confirmada'
             ORDER BY r.hora_inicio ASC",
            [$fecha]
        )->fetchAll();
    }

    public function getMisReservas(int $usuarioId): array {
        return $this->query(
            "SELECT r.*, e.nombre AS espacio, ' . self::SQL_LIMITE_PAGO . ' AS limite_pago
             FROM reservas r
             JOIN espacios_reserva e ON e.id = r.espacio_id
             WHERE r.usuario_id = ?
             ORDER BY r.fecha_reserva DESC, r.hora_inicio DESC",
            [$usuarioId]
        )->fetchAll();
    }

    public function getTodasReservas(): array {
        return $this->query(
            "SELECT r.*, e.nombre AS espacio,
                    u.nombre AS residente_nombre, u.apellido AS residente_apellido,
                    t.nombre AS torre, a.numero AS apartamento
             FROM reservas r
             JOIN espacios_reserva e ON e.id = r.espacio_id
             JOIN usuarios u ON u.id = r.usuario_id
             LEFT JOIN historial_propiedad hp ON hp.usuario_id = r.usuario_id AND hp.fecha_fin IS NULL
             LEFT JOIN apartamentos a ON a.id = hp.apartamento_id
             LEFT JOIN torres t ON t.id = a.torre_id
             ORDER BY r.fecha_reserva DESC, r.hora_inicio DESC"
        )->fetchAll();
    }

    public function getById(int $id): ?array {
        $row = $this->query(
            "SELECT r.*, e.nombre AS espacio,
                    u.nombre AS residente_nombre, u.apellido AS residente_apellido, u.email AS residente_email
             FROM reservas r
             JOIN espacios_reserva e ON e.id = r.espacio_id
             JOIN usuarios u ON u.id = r.usuario_id
             WHERE r.id = ?",
            [$id]
        )->fetch() ?: null;
        return $row ?: null;
    }

    // La cancelación manual también elimina la factura sin pagar. Antes la dejaba viva
    // y el titular acababa en mora por una reserva que ya no existe.
    public function cancelarReserva(int $id): void {
        $facturaId = (int) $this->query("SELECT factura_id FROM reservas WHERE id = ?", [$id])->fetchColumn();
        $propia = !$this->db->inTransaction();
        if ($propia) $this->db->beginTransaction();
        try {
            $this->query("UPDATE reservas SET estado = 'cancelada' WHERE id = ?", [$id]);
            $this->borrarFacturaNoPagada($facturaId);
            if ($propia) $this->db->commit();
        } catch (\Throwable $e) {
            if ($propia) $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Cancela las reservas que pasaron su límite de pago sin pagarse y borra la factura
     * que se les había generado. Devuelve cuántas canceló.
     *
     * No envía correos a propósito: también se llama al abrir las vistas de reservas, y
     * un lote de correos dentro de una petición web es justo lo que se sacó del sistema.
     * El aviso lo manda cron/diario.php leyendo getVencidasSinNotificar().
     */
    public function cancelarVencidas(): int {
        $vencidas = $this->query(
            "SELECT r.id, r.factura_id FROM reservas r
             WHERE r.estado = 'pendiente_pago' AND NOW() >= " . self::SQL_LIMITE_PAGO
             . $this->sqlSinPagoEnCurso()
        )->fetchAll();
        if (!$vencidas) return 0;

        $n = 0;
        foreach ($vencidas as $r) {
            $this->db->beginTransaction();
            try {
                // El AND del estado evita pisar una reserva que se pagó entre el SELECT y esto.
                $this->query(
                    "UPDATE reservas SET estado = 'cancelada', notif_vencimiento_enviada = 0
                     WHERE id = ? AND estado = 'pendiente_pago'",
                    [$r['id']]
                );
                $this->borrarFacturaNoPagada((int) $r['factura_id']);
                $this->db->commit();
                $n++;
            } catch (\Throwable $e) {
                $this->db->rollBack();
                error_log('[Reserva vencida] ' . $e->getMessage());
            }
        }
        return $n;
    }

    /**
     * Condición que deja fuera de la cancelación automática las reservas con un pago en
     * línea en curso (tabla transacciones_wompi). Quien paga por PSE a última hora tarda
     * unos minutos en quedar confirmado, y sin esto la reserva se cancelaba —y se borraba
     * su factura— mientras el banco aprobaba el pago: dinero cobrado y reserva perdida.
     *
     * Solo cuentan los intentos de la última hora y media, y nunca más allá de 2 horas
     * después del límite de pago: abrir pagos sin terminarlos no sirve para retener un horario.
     */
    private function sqlSinPagoEnCurso(): string {
        if (!$this->tablaExiste('transacciones_wompi')) return '';
        return " AND NOT (
                    NOW() < DATE_ADD(" . self::SQL_LIMITE_PAGO . ", INTERVAL 2 HOUR)
                    AND EXISTS (SELECT 1 FROM transacciones_wompi tw
                                WHERE tw.factura_id = r.factura_id
                                  AND tw.estado IN ('iniciada','pendiente')
                                  AND tw.creado_en > DATE_SUB(NOW(), INTERVAL 90 MINUTE)))";
    }

    /**
     * Borra la factura de una reserva cancelada, pero solo si nadie la pagó.
     *
     * `facturas.estado` no tiene un valor 'anulado', y decenas de consultas del sistema
     * tratan como deuda cualquier factura distinta de 'pagado', así que agregar un estado
     * nuevo las rompería en silencio. Eliminar la fila la saca de todas de una vez, y
     * `reservas.factura_id` es ON DELETE SET NULL, así que no deja huérfanos.
     */
    private function borrarFacturaNoPagada(int $facturaId): void {
        if ($facturaId <= 0) return;
        $intocable = (int) $this->query(
            "SELECT COUNT(*) FROM facturas f
             WHERE f.id = ?
               AND (f.estado = 'pagado'
                    OR EXISTS (SELECT 1 FROM pagos p WHERE p.factura_id = f.id))",
            [$facturaId]
        )->fetchColumn();
        if ($intocable > 0) return;
        $this->query("DELETE FROM facturas WHERE id = ?", [$facturaId]);
    }

    // Reservas que canceló el vencimiento y a cuyo titular todavía no se le avisó.
    public function getVencidasSinNotificar(): array {
        return $this->query(
            "SELECT r.*, e.nombre AS espacio,
                    u.nombre AS residente_nombre, u.apellido AS residente_apellido, u.email AS residente_email
             FROM reservas r
             JOIN espacios_reserva e ON e.id = r.espacio_id
             JOIN usuarios u ON u.id = r.usuario_id
             WHERE r.estado = 'cancelada' AND r.notif_vencimiento_enviada = 0"
        )->fetchAll();
    }

    public function marcarVencimientoNotificado(int $id): void {
        $this->query("UPDATE reservas SET notif_vencimiento_enviada = 1 WHERE id = ?", [$id]);
    }

    public function perteneceAUsuario(int $reservaId, int $usuarioId): bool {
        return (bool) $this->query(
            "SELECT COUNT(*) FROM reservas WHERE id = ? AND usuario_id = ?",
            [$reservaId, $usuarioId]
        )->fetchColumn();
    }

    // Solo las reservas ya pagadas se publican como próximas en el tablón de noticias.
    public function getReservasActivasProximas(): array {
        return $this->query(
            "SELECT r.fecha_reserva, r.hora_inicio, r.hora_fin, e.nombre AS espacio
             FROM reservas r
             JOIN espacios_reserva e ON e.id = r.espacio_id
             WHERE r.estado = 'confirmada' AND r.fecha_reserva >= CURDATE()
             ORDER BY r.fecha_reserva ASC, r.hora_inicio ASC"
        )->fetchAll();
    }
}
