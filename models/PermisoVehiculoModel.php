<?php
require_once __DIR__ . '/BaseModel.php';

/**
 * Permisos para cambiar la información de vehículo de un titular.
 *
 * Flujo: tras el primer registro el formulario de vehículo queda bloqueado. El
 * titular pide permiso adjuntando tarjeta de propiedad + SOAT, eso crea una
 * solicitud para el Admin, y al aprobarse se genera un **código de un solo uso**
 * que el titular pega en su perfil para desbloquear el formulario. Al guardar el
 * cambio el código se consume (`usado = 1`) y el formulario vuelve a bloquearse.
 */
class PermisoVehiculoModel extends BaseModel
{
    public function crear(int $usuarioId, string $tarjetaUrl, string $soatUrl, ?int $ticketId = null): int
    {
        $this->query(
            "INSERT INTO permisos_vehiculo (usuario_id, ticket_id, tarjeta_url, soat_url)
             VALUES (?, ?, ?, ?)",
            [$usuarioId, $ticketId, $tarjetaUrl, $soatUrl]
        );
        return (int) $this->db->lastInsertId();
    }

    public function vincularTicket(int $permisoId, int $ticketId): void
    {
        $this->query("UPDATE permisos_vehiculo SET ticket_id = ? WHERE id = ?", [$ticketId, $permisoId]);
    }

    // Solicitud en curso: evita que el titular mande varias a la vez.
    public function getPendiente(int $usuarioId): ?array
    {
        return $this->query(
            "SELECT * FROM permisos_vehiculo
             WHERE usuario_id = ? AND estado = 'pendiente'
             ORDER BY id DESC LIMIT 1",
            [$usuarioId]
        )->fetch() ?: null;
    }

    // Permiso aprobado y todavía sin consumir: es el que habilita el formulario.
    public function getAprobadoSinUsar(int $usuarioId): ?array
    {
        return $this->query(
            "SELECT * FROM permisos_vehiculo
             WHERE usuario_id = ? AND estado = 'aprobado' AND usado = 0
             ORDER BY id DESC LIMIT 1",
            [$usuarioId]
        )->fetch() ?: null;
    }

    public function getPorId(int $id): ?array
    {
        return $this->query("SELECT * FROM permisos_vehiculo WHERE id = ?", [$id])->fetch() ?: null;
    }

    public function getPorTicket(int $ticketId): ?array
    {
        return $this->query(
            "SELECT * FROM permisos_vehiculo WHERE ticket_id = ? LIMIT 1",
            [$ticketId]
        )->fetch() ?: null;
    }

    /**
     * Aprueba y genera el código. Se reintenta si el azar repite uno ya vigente:
     * el titular lo escribe a mano, así que conviene que sea corto y sin ambigüedad.
     */
    public function aprobar(int $id, int $adminId, string $respuesta): string
    {
        $codigo = '';
        for ($i = 0; $i < 5; $i++) {
            $codigo = strtoupper(bin2hex(random_bytes(3)));
            $existe = $this->query(
                "SELECT COUNT(*) FROM permisos_vehiculo WHERE codigo = ? AND usado = 0",
                [$codigo]
            )->fetchColumn();
            if (!$existe) break;
        }

        $this->query(
            "UPDATE permisos_vehiculo
             SET estado = 'aprobado', codigo = ?, respuesta = ?, resuelto_por = ?, resuelto_en = NOW()
             WHERE id = ? AND estado = 'pendiente'",
            [$codigo, $respuesta, $adminId, $id]
        );
        return $codigo;
    }

    public function denegar(int $id, int $adminId, string $respuesta): void
    {
        $this->query(
            "UPDATE permisos_vehiculo
             SET estado = 'denegado', respuesta = ?, resuelto_por = ?, resuelto_en = NOW()
             WHERE id = ? AND estado = 'pendiente'",
            [$respuesta, $adminId, $id]
        );
    }

    /**
     * Busca un permiso aprobado y sin usar de ese titular cuyo código coincida.
     * La comparación va en SQL con el código completo; no se acepta parcial.
     */
    public function validarCodigo(int $usuarioId, string $codigo): ?array
    {
        $codigo = strtoupper(trim($codigo));
        if ($codigo === '') return null;
        return $this->query(
            "SELECT * FROM permisos_vehiculo
             WHERE usuario_id = ? AND codigo = ? AND estado = 'aprobado' AND usado = 0
             LIMIT 1",
            [$usuarioId, $codigo]
        )->fetch() ?: null;
    }

    // Consume el permiso: el formulario vuelve a quedar bloqueado.
    public function marcarUsado(int $id): void
    {
        $this->query("UPDATE permisos_vehiculo SET usado = 1 WHERE id = ?", [$id]);
    }
}
