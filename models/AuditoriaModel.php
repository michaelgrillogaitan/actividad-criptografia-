<?php
require_once __DIR__ . '/BaseModel.php';

class AuditoriaModel extends BaseModel {

    public function registrar(
        ?int   $adminId,
        string $accion,
        string $tabla        = '',
        ?int   $registroId   = null,
        ?float $montoAntes   = null,
        ?float $montoDespues = null,
        array  $datosExtra   = []
    ): void {
        $this->query(
            "INSERT INTO logs_auditoria
             (id_admin, accion, tabla_afectada, registro_id, monto_anterior, monto_nuevo, datos_json, ip_origen)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $adminId,
                $accion,
                $tabla,
                $registroId,
                $montoAntes,
                $montoDespues,
                empty($datosExtra) ? null : json_encode($datosExtra),
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            ]
        );
    }

    public function getLogs(int $limit = 100): array {
        return $this->query(
            "SELECT l.*, u.nombre, u.apellido FROM logs_auditoria l
             LEFT JOIN usuarios u ON u.id = l.id_admin
             ORDER BY l.fecha DESC LIMIT ?",
            [$limit]
        )->fetchAll();
    }
}
