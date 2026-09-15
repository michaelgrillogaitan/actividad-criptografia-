<?php
require_once __DIR__ . '/BaseModel.php';

class ReservaModel extends BaseModel {

    // ── Espacios ──────────────────────────────────────────────────────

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
            "SELECT r.*, e.nombre AS espacio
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

    public function cancelarReserva(int $id): void {
        $this->query("UPDATE reservas SET estado = 'cancelada' WHERE id = ?", [$id]);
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
