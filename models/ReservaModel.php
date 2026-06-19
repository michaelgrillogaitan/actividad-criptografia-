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
             LEFT JOIN reservas r ON r.espacio_id = e.id AND r.estado = 'activa'
             GROUP BY e.id
             ORDER BY e.nombre"
        )->fetchAll();
    }

    public function crearEspacio(string $nombre, string $descripcion): void {
        $this->query(
            "INSERT INTO espacios_reserva (nombre, descripcion) VALUES (?, ?)",
            [trim($nombre), trim($descripcion)]
        );
    }

    public function actualizarEspacio(int $id, string $nombre, string $descripcion): void {
        $this->query(
            "UPDATE espacios_reserva SET nombre = ?, descripcion = ? WHERE id = ?",
            [trim($nombre), trim($descripcion), $id]
        );
    }

    public function toggleEspacio(int $id): void {
        $this->query("UPDATE espacios_reserva SET activo = NOT activo WHERE id = ?", [$id]);
    }

    public function eliminarEspacio(int $id): bool {
        $activas = (int) $this->query(
            "SELECT COUNT(*) FROM reservas WHERE espacio_id = ? AND estado = 'activa'", [$id]
        )->fetchColumn();
        if ($activas > 0) return false;
        $this->query("DELETE FROM espacios_reserva WHERE id = ?", [$id]);
        return true;
    }

    // ── Reservas ──────────────────────────────────────────────────────

    public function hayConflicto(int $espacioId, string $fecha, string $horaInicio, string $horaFin, int $excluirId = 0): bool {
        $count = (int) $this->query(
            "SELECT COUNT(*) FROM reservas
             WHERE espacio_id = ? AND fecha_reserva = ? AND estado = 'activa'
               AND hora_inicio < ? AND hora_fin > ? AND id != ?",
            [$espacioId, $fecha, $horaFin, $horaInicio, $excluirId]
        )->fetchColumn();
        return $count > 0;
    }

    public function crearReserva(int $espacioId, int $usuarioId, string $fecha, string $horaInicio, string $horaFin): void {
        $this->query(
            "INSERT INTO reservas (espacio_id, usuario_id, fecha_reserva, hora_inicio, hora_fin)
             VALUES (?, ?, ?, ?, ?)",
            [$espacioId, $usuarioId, $fecha, $horaInicio, $horaFin]
        );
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

    public function getReservasActivasProximas(): array {
        return $this->query(
            "SELECT r.fecha_reserva, r.hora_inicio, r.hora_fin, e.nombre AS espacio
             FROM reservas r
             JOIN espacios_reserva e ON e.id = r.espacio_id
             WHERE r.estado = 'activa' AND r.fecha_reserva >= CURDATE()
             ORDER BY r.fecha_reserva ASC, r.hora_inicio ASC"
        )->fetchAll();
    }
}
