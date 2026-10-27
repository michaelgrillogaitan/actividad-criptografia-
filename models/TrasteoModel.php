<?php
require_once __DIR__ . '/BaseModel.php';

/**
 * Autorización de ingreso de trasteo.
 *
 * Flujo: el titular radica la solicitud «Solicitud ingreso de trasteo». En el
 * detalle, el Administrador solo tiene dos opciones: autorizar o no autorizar.
 * Al autorizar se genera un código de un solo uso que llega al titular como
 * respuesta de la solicitud y por correo; el celador lo escribe en «Reservas y
 * Autorizaciones» para dar acceso en portería. Si no se autoriza, el motivo que
 * escribe el Administrador le llega al titular y el código nunca se genera.
 */
class TrasteoModel extends BaseModel
{
    /** Crea (o recupera) la autorización asociada a un ticket de trasteo. */
    public function crear(int $ticketId, int $usuarioId): int
    {
        if (!$this->tablaExiste('permisos_trasteo')) return 0;

        $this->query(
            "INSERT IGNORE INTO permisos_trasteo (ticket_id, usuario_id) VALUES (?, ?)",
            [$ticketId, $usuarioId]
        );
        return (int) $this->query(
            "SELECT id FROM permisos_trasteo WHERE ticket_id = ? LIMIT 1",
            [$ticketId]
        )->fetchColumn();
    }

    public function getPorTicket(int $ticketId): ?array
    {
        if (!$this->tablaExiste('permisos_trasteo')) return null;
        return $this->query(
            "SELECT * FROM permisos_trasteo WHERE ticket_id = ? LIMIT 1",
            [$ticketId]
        )->fetch() ?: null;
    }

    /** Autorizaciones de una lista de tickets, como mapa ticket_id => fila. */
    public function getPorTickets(array $ticketIds): array
    {
        if (empty($ticketIds) || !$this->tablaExiste('permisos_trasteo')) return [];

        $ph   = implode(',', array_fill(0, count($ticketIds), '?'));
        $rows = $this->query(
            "SELECT * FROM permisos_trasteo WHERE ticket_id IN ($ph)",
            array_values($ticketIds)
        )->fetchAll();

        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['ticket_id']] = $r;
        }
        return $map;
    }

    /**
     * Autoriza y genera el código de portería. Se reintenta si el azar repite
     * uno ya vigente: el celador lo escribe a mano, así que conviene que sea
     * corto y sin ambigüedad.
     */
    public function aprobar(int $id, int $adminId, string $respuesta): string
    {
        if (!$this->tablaExiste('permisos_trasteo')) return '';

        $codigo = '';
        for ($i = 0; $i < 5; $i++) {
            $codigo = strtoupper(bin2hex(random_bytes(3)));
            // Se compara contra cualquier código, usado o no: reutilizar uno viejo
            // haría que el celador pudiera validar el trasteo equivocado.
            $existe = $this->query(
                "SELECT COUNT(*) FROM permisos_trasteo WHERE codigo = ?",
                [$codigo]
            )->fetchColumn();
            if (!$existe) break;
        }

        $stmt = $this->query(
            "UPDATE permisos_trasteo
             SET estado = 'aprobado', codigo = ?, respuesta = ?, resuelto_por = ?, resuelto_en = NOW()
             WHERE id = ? AND estado = 'pendiente'",
            [$codigo, $respuesta, $adminId, $id]
        );
        // Si otro administrador la resolvió primero, el UPDATE no toca filas y no
        // debe emitirse un código que nunca quedó guardado.
        return $stmt->rowCount() === 1 ? $codigo : '';
    }

    public function denegar(int $id, int $adminId, string $respuesta): bool
    {
        if (!$this->tablaExiste('permisos_trasteo')) return false;
        $stmt = $this->query(
            "UPDATE permisos_trasteo
             SET estado = 'denegado', respuesta = ?, resuelto_por = ?, resuelto_en = NOW()
             WHERE id = ? AND estado = 'pendiente'",
            [$respuesta, $adminId, $id]
        );
        return $stmt->rowCount() === 1;
    }

    /**
     * Busca la autorización de un código con los datos del titular y de su
     * unidad vigente, que son los que se muestran al celador al validarlo.
     */
    public function buscarPorCodigo(string $codigo): ?array
    {
        if (!$this->tablaExiste('permisos_trasteo')) return null;

        return $this->query(
            "SELECT pt.*, t.titulo, t.descripcion, t.creado_en AS solicitud_creado_en,
                    u.nombre AS titular_nombre, u.apellido AS titular_apellido,
                    tor.nombre AS torre, ap.numero AS apartamento
             FROM permisos_trasteo pt
             JOIN tickets t  ON t.id = pt.ticket_id
             JOIN usuarios u ON u.id = pt.usuario_id
             LEFT JOIN historial_propiedad hp ON hp.usuario_id = pt.usuario_id AND hp.fecha_fin IS NULL
             LEFT JOIN apartamentos ap ON ap.id = hp.apartamento_id
             LEFT JOIN torres tor      ON tor.id = ap.torre_id
             WHERE pt.codigo = ?
             ORDER BY pt.id DESC
             LIMIT 1",
            [strtoupper(trim($codigo))]
        )->fetch() ?: null;
    }

    /** Consume el código: ya no vuelve a servir en portería. */
    public function marcarVerificado(int $id, int $verificadorId): bool
    {
        if (!$this->tablaExiste('permisos_trasteo')) return false;
        $stmt = $this->query(
            "UPDATE permisos_trasteo
             SET usado = 1, verificado_por = ?, verificado_en = NOW()
             WHERE id = ? AND usado = 0",
            [$verificadorId, $id]
        );
        return $stmt->rowCount() === 1;
    }
}
