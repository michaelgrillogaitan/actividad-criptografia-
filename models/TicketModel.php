<?php
require_once __DIR__ . '/BaseModel.php';

class TicketModel extends BaseModel {

    public function crear(array $data): int {
        $destinoRol    = $data['destino_rol'] ?? 'administrador';
        $estadoInicial = match ($destinoRol) {
            'convivencia'   => 'en_revision_convivencia',
            'administrador' => 'en_revision',
            default         => 'abierto',   // contador
        };

        $this->query(
            "INSERT INTO tickets (creado_por, categoria_id, apartamento_id, titulo, descripcion, evidencia_url, prioridad, destino_rol, visible_admin_exencion, estado)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $data['creado_por'],
                $data['categoria_id'],
                $data['apartamento_id'] ?? null,
                $data['titulo'],
                $data['descripcion'],
                $data['evidencia_url'] ?? null,
                $data['prioridad'] ?? 'media',
                $destinoRol,
                $data['visible_admin_exencion'] ?? 0,
                $estadoInicial,
            ]
        );
        return (int) $this->db->lastInsertId();
    }

    public function getCategoriaPorId(int $id): array|false {
        return $this->query(
            "SELECT * FROM categorias_ticket WHERE id = ? AND activo = 1",
            [$id]
        )->fetch();
    }

    public function getByUsuario(int $usuarioId, array $filtros = []): array {
        $where  = ["t.creado_por = ?", "t.status_archivado = 0"];
        $params = [$usuarioId];

        if (!empty($filtros['estado'])) {
            $where[]  = "t.estado = ?";
            $params[] = $filtros['estado'];
        }
        if (!empty($filtros['categoria_id'])) {
            $where[]  = "t.categoria_id = ?";
            $params[] = (int) $filtros['categoria_id'];
        }

        return $this->query(
            "SELECT t.*, ct.nombre AS categoria, u.nombre AS asignado_nombre
             FROM tickets t
             JOIN categorias_ticket ct ON ct.id = t.categoria_id
             LEFT JOIN usuarios u ON u.id = t.asignado_a
             WHERE " . implode(' AND ', $where) . "
             ORDER BY t.creado_en DESC",
            $params
        )->fetchAll();
    }

    private function aplicarFiltros(array &$where, array &$params, array $filtros): void {
        if (!empty($filtros['estado'])) {
            $where[]  = "t.estado = ?";
            $params[] = $filtros['estado'];
        }
        if (!empty($filtros['prioridad'])) {
            $where[]  = "t.prioridad = ?";
            $params[] = $filtros['prioridad'];
        }
        if (!empty($filtros['categoria_id'])) {
            $where[]  = "t.categoria_id = ?";
            $params[] = (int) $filtros['categoria_id'];
        }
    }

    private function getPorDestino(string $destinoWhere, array $filtros = []): array {
        // Por defecto solo las vigentes; con 'archivados' se consulta el archivo
        $archivadas = !empty($filtros['archivados']) ? 1 : 0;
        $where  = ["t.status_archivado = $archivadas", $destinoWhere];
        $params = [];
        $this->aplicarFiltros($where, $params, $filtros);
        if (!empty($filtros['rol_creador'])) {
            $where[]  = "r.nombre = ?";
            $params[] = $filtros['rol_creador'];
        }
        $sql = "SELECT t.*, ct.nombre AS categoria, r.nombre AS creador_rol,
                       u.nombre AS creador_nombre, u.apellido AS creador_apellido,
                       a2.nombre AS asignado_nombre
                FROM tickets t
                JOIN categorias_ticket ct ON ct.id = t.categoria_id
                JOIN usuarios u  ON u.id  = t.creado_por
                JOIN roles r     ON r.id  = u.rol_id
                LEFT JOIN usuarios a2 ON a2.id = t.asignado_a
                WHERE " . implode(' AND ', $where) . "
                ORDER BY t.prioridad DESC, t.creado_en DESC";
        return $this->query($sql, $params)->fetchAll();
    }

    public function getParaAdministrador(array $filtros = []): array {
        return $this->getPorDestino(
            "(t.destino_rol = 'administrador' OR t.escalado_admin = 1 OR t.visible_admin_exencion = 1)",
            $filtros
        );
    }

    public function getParaContador(array $filtros = []): array {
        return $this->getPorDestino("t.destino_rol = 'contador'", $filtros);
    }

    public function getParaConvivencia(array $filtros = []): array {
        return $this->getPorDestino("t.destino_rol = 'convivencia'", $filtros);
    }

    public function escalarAAdmin(int $ticketId): void {
        $this->query(
            "UPDATE tickets SET escalado_admin = 1 WHERE id = ? AND destino_rol = 'convivencia'",
            [$ticketId]
        );
    }

    public function cambiarEstado(int $ticketId, string $estado, int $adminId): void {
        $cerradoEn = habbit_estado_ticket_es_final($estado) ? 'NOW()' : 'NULL';
        // 'tramitado' (Admin) y 'archivado' (Convivencia) archivan la solicitud;
        // volver a un estado anterior la desarchiva.
        $archivado = habbit_estado_ticket_archiva($estado) ? 1 : 0;
        $this->query(
            "UPDATE tickets SET estado = ?, asignado_a = ?, cerrado_en = $cerradoEn, status_archivado = ? WHERE id = ?",
            [$estado, $adminId, $archivado, $ticketId]
        );
    }

    /* ── Documentos de proceso (comprobantes visibles solo para admin y convivencia) ── */

    public function agregarDocumento(array $data): int {
        $this->query(
            "INSERT INTO documentos_ticket (ticket_id, subido_por, nombre_original, archivo, extension, visibilidad, tamano)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $data['ticket_id'],
                $data['subido_por'],
                $data['nombre_original'],
                $data['archivo'],
                $data['extension'],
                $data['visibilidad'] ?? 'interno',
                $data['tamano'],
            ]
        );
        return (int) $this->db->lastInsertId();
    }

    /**
     * Documentos agrupados por ticket. Con $soloParaTitular = true devuelve únicamente los
     * dirigidos al propietario de la solicitud (los que sube el contador), que son los únicos
     * que puede ver quien la radicó.
     */
    public function getDocumentosPorTickets(array $ticketIds, bool $soloParaTitular = false): array {
        if (empty($ticketIds)) return [];
        $placeholders = implode(',', array_fill(0, count($ticketIds), '?'));
        $filtro = $soloParaTitular ? " AND d.visibilidad = 'titular'" : '';
        $rows = $this->query(
            "SELECT d.*, u.nombre, u.apellido, r.nombre AS rol
             FROM documentos_ticket d
             JOIN usuarios u ON u.id = d.subido_por
             JOIN roles r    ON r.id = u.rol_id
             WHERE d.ticket_id IN ($placeholders)$filtro
             ORDER BY d.creado_en ASC",
            $ticketIds
        )->fetchAll();
        $map = [];
        foreach ($rows as $r) {
            $map[$r['ticket_id']][] = $r;
        }
        return $map;
    }

    public function getDocumento(int $id): array|false {
        return $this->query("SELECT * FROM documentos_ticket WHERE id = ?", [$id])->fetch();
    }

    public function eliminarDocumento(int $id): void {
        $this->query("DELETE FROM documentos_ticket WHERE id = ?", [$id]);
    }

    public function agregarCategoria(string $nombre, string $rol): int {
        $this->query(
            "INSERT INTO categorias_ticket (nombre, rol) VALUES (?, ?)",
            [trim($nombre), $rol]
        );
        return (int) $this->db->lastInsertId();
    }

    public function getCategorias(string $rol = ''): array {
        if ($rol) {
            return $this->query(
                "SELECT * FROM categorias_ticket WHERE rol = ? AND activo = 1 ORDER BY nombre",
                [$rol]
            )->fetchAll();
        }
        return $this->query("SELECT * FROM categorias_ticket WHERE activo = 1 ORDER BY nombre")->fetchAll();
    }

    public function agregarComentario(int $ticketId, int $usuarioId, string $comentario): void {
        $this->query(
            "INSERT INTO comentarios_ticket (ticket_id, usuario_id, comentario) VALUES (?, ?, ?)",
            [$ticketId, $usuarioId, trim($comentario)]
        );
    }

    public function getComentariosPorTickets(array $ticketIds): array {
        if (empty($ticketIds)) return [];
        $placeholders = implode(',', array_fill(0, count($ticketIds), '?'));
        $rows = $this->query(
            "SELECT c.ticket_id, c.comentario, c.creado_en, u.nombre, u.apellido
             FROM comentarios_ticket c
             JOIN usuarios u ON u.id = c.usuario_id
             WHERE c.ticket_id IN ($placeholders)
             ORDER BY c.creado_en ASC",
            $ticketIds
        )->fetchAll();
        $map = [];
        foreach ($rows as $r) {
            $map[$r['ticket_id']][] = $r;
        }
        return $map;
    }

    public function getConPropietario(int $ticketId): array|false {
        return $this->query(
            "SELECT t.*, u.nombre AS owner_nombre, u.apellido AS owner_apellido,
                    u.email AS owner_email, ct.nombre AS categoria_nombre
             FROM tickets t
             JOIN usuarios u ON u.id = t.creado_por
             LEFT JOIN categorias_ticket ct ON ct.id = t.categoria_id
             WHERE t.id = ?",
            [$ticketId]
        )->fetch();
    }

    public function perteneceAUsuario(int $ticketId, int $usuarioId): bool {
        $row = $this->query(
            "SELECT id FROM tickets WHERE id = ? AND creado_por = ?",
            [$ticketId, $usuarioId]
        )->fetch();
        return $row !== false;
    }

    public function archivarAntiguas(): int {
        $stmt = $this->query(
            "UPDATE tickets SET status_archivado = 1
             WHERE status_archivado = 0 AND creado_en < DATE_SUB(NOW(), INTERVAL 4 MONTH)"
        );
        return $stmt->rowCount();
    }
}
