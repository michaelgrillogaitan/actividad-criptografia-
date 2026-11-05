<?php
require_once __DIR__ . '/BaseModel.php';

class TicketModel extends BaseModel {

    // Apartamentos activos con su torre, para el selector de «posible implicado» del
    // celador y del titular. Se embeben en el formulario y el <select> se reconstruye por
    // JS al cambiar de torre (ocultar <option> con CSS no funciona en varios navegadores).
    public function getApartamentosConTorre(): array {
        return $this->query(
            "SELECT a.id, a.numero, a.torre_id, t.nombre AS torre
             FROM apartamentos a
             JOIN torres t ON t.id = a.torre_id
             WHERE a.activo = 1
             ORDER BY t.nombre, LENGTH(a.numero), a.numero"
        )->fetchAll();
    }

    public function existeApartamento(int $id): bool {
        return (bool) $this->query(
            "SELECT COUNT(*) FROM apartamentos WHERE id = ? AND activo = 1", [$id]
        )->fetchColumn();
    }

    // Cambia el «posible implicado» de una solicitud; null lo quita. Lo usa el staff: en los
    // reportes del celador los tres roles que gestionan casos; en las solicitudes del titular,
    // Administración y Convivencia (TicketController::actualizarImplicado()).
    public function actualizarImplicado(int $ticketId, ?int $apartamentoId): void {
        $this->query(
            "UPDATE tickets SET apartamento_id = ? WHERE id = ?",
            [$apartamentoId, $ticketId]
        );
    }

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

    // Categoría sembrada por la migración v24. Va con activo = 0 para no salir en
    // el selector del titular, así que se busca por nombre y sin filtrar por activo.
    public function getIdCategoriaPermisoVehiculo(): int
    {
        return (int) $this->query(
            "SELECT id FROM categorias_ticket
             WHERE nombre = 'Autorización de cambio de información de vehículo' LIMIT 1"
        )->fetchColumn();
    }

    // Categoría de la solicitud de ingreso de trasteo, que se resuelve con
    // Autorizar / No autorizar y un código que valida el celador en portería.
    public function getIdCategoriaTrasteo(): int
    {
        return (int) $this->query(
            "SELECT id FROM categorias_ticket
             WHERE nombre = 'Solicitud ingreso de trasteo' AND rol = 'titular'
             ORDER BY id ASC LIMIT 1"
        )->fetchColumn();
    }

    public function getCategoriaPorId(int $id): array|false {
        return $this->query(
            "SELECT * FROM categorias_ticket WHERE id = ? AND activo = 1",
            [$id]
        )->fetch();
    }

    public function getByUsuario(int $usuarioId, array $filtros = []): array {
        // Por defecto solo las vigentes; con 'archivados' se consulta el archivo
        // (mismo patrón que getPorDestino() para los listados del staff).
        $archivadas = !empty($filtros['archivados']) ? 1 : 0;
        $where  = ["t.creado_por = ?", "t.status_archivado = $archivadas"];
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
            "SELECT t.*, ct.nombre AS categoria, u.nombre AS asignado_nombre,
                    ap.numero AS implicado_apto, tor.nombre AS implicado_torre
             FROM tickets t
             JOIN categorias_ticket ct ON ct.id = t.categoria_id
             LEFT JOIN usuarios u ON u.id = t.asignado_a
             LEFT JOIN apartamentos ap ON ap.id = t.apartamento_id
             LEFT JOIN torres tor      ON tor.id = ap.torre_id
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
        // «Abiertas» = solo los estados aún en curso: descarta Cerrado / Tramitado / Archivado,
        // los mismos estados finales que califica habbit_estado_ticket_es_final(). La usa la
        // tarjeta «Solicitudes y PQR's» del dashboard; ojo con filtrar por estado 'abierto':
        // los tickets del Administrador nacen 'en_revision' y los de Convivencia
        // 'en_revision_convivencia', así que ese valor solo lo traen los del Contador.
        if (!empty($filtros['no_finales'])) {
            $estadosFinales = ['cerrado', 'tramitado', 'archivado'];
            $where[]  = "t.estado NOT IN (" . implode(',', array_fill(0, count($estadosFinales), '?')) . ")";
            foreach ($estadosFinales as $ef) $params[] = $ef;
        }
        if (!empty($filtros['prioridad'])) {
            $where[]  = "t.prioridad = ?";
            $params[] = $filtros['prioridad'];
        }
        if (!empty($filtros['categoria_id'])) {
            $where[]  = "t.categoria_id = ?";
            $params[] = (int) $filtros['categoria_id'];
        }
        // Torre / apartamento: la unidad DE QUIEN RADICA la solicitud o la señalada como
        // «posible implicado». Son las dos que muestra la columna «Residente / Apto» del
        // listado; en un reporte del celador (que no tiene unidad) solo existe la segunda.
        if (!empty($filtros['torre_id'])) {
            $where[]  = "(apc.torre_id = ? OR ap.torre_id = ?)";
            $params[] = (int) $filtros['torre_id'];
            $params[] = (int) $filtros['torre_id'];
        }
        if (!empty($filtros['apartamento_id'])) {
            $where[]  = "(hpc.apartamento_id = ? OR t.apartamento_id = ?)";
            $params[] = (int) $filtros['apartamento_id'];
            $params[] = (int) $filtros['apartamento_id'];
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
        // Orden del listado (selector «Ordenar por» de los filtros). Sin elegir nada queda el
        // de siempre: las urgentes primero y, dentro de cada prioridad, las más recientes.
        // Solo entran estos textos fijos: lo que llega por la URL nunca toca la consulta.
        $orden = match ($filtros['orden'] ?? '') {
            'recientes' => 't.creado_en DESC, t.id DESC',
            'antiguas'  => 't.creado_en ASC, t.id ASC',
            default     => 't.prioridad DESC, t.creado_en DESC',
        };
        $sql = "SELECT t.*, ct.nombre AS categoria, r.nombre AS creador_rol,
                       u.nombre AS creador_nombre, u.apellido AS creador_apellido,
                       a2.nombre AS asignado_nombre,
                       ap.numero AS implicado_apto, tor.nombre AS implicado_torre,
                       apc.numero AS creador_apto, torc.nombre AS creador_torre, apc.torre_id AS creador_torre_id
                FROM tickets t
                JOIN categorias_ticket ct ON ct.id = t.categoria_id
                JOIN usuarios u  ON u.id  = t.creado_por
                JOIN roles r     ON r.id  = u.rol_id
                LEFT JOIN usuarios a2 ON a2.id = t.asignado_a
                LEFT JOIN apartamentos ap ON ap.id = t.apartamento_id
                LEFT JOIN torres tor      ON tor.id = ap.torre_id
                -- Unidad vigente de quien radicó la solicitud (para la columna y el filtro)
                LEFT JOIN historial_propiedad hpc ON hpc.usuario_id = t.creado_por AND hpc.fecha_fin IS NULL
                LEFT JOIN apartamentos apc ON apc.id = hpc.apartamento_id
                LEFT JOIN torres torc      ON torc.id = apc.torre_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY $orden";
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

    // Al escalar, el caso arranca el ciclo propio del Admin en 'en_revision' (estado_admin).
    // El `estado` (el de Convivencia) queda como «Asignado a Administración»: así Convivencia
    // ve en su listado/detalle que el caso pasó a manos del Administrador.
    public function escalarAAdmin(int $ticketId): void {
        $this->query(
            "UPDATE tickets
             SET estado = 'asignado_administracion', escalado_admin = 1, estado_admin = 'en_revision'
             WHERE id = ? AND destino_rol = 'convivencia'",
            [$ticketId]
        );
    }

    /**
     * Cambia el estado del ciclo del Administrador sobre un caso escalado.
     * Escribe `estado_admin`, NO `estado`: Convivencia conserva el suyo.
     * 'tramitado' cierra y archiva la solicitud igual que en el flujo normal.
     */
    /**
     * Archiva las autorizaciones de cambio de vehículo resueltas hace más de 24 h.
     *
     * Se cuentan desde `cerrado_en` (cuando el admin decidió), no desde la creación:
     * archivar una que sigue pendiente la escondería antes de que el admin la revise.
     * Esas 24 h son la ventana que tiene el titular para leer la respuesta y el código.
     */
    public function archivarPermisosVehiculoVencidos(): int {
        $cat = $this->getIdCategoriaPermisoVehiculo();
        if (!$cat) return 0;
        $stmt = $this->query(
            "UPDATE tickets
             SET status_archivado = 1
             WHERE categoria_id = ?
               AND status_archivado = 0
               AND cerrado_en IS NOT NULL
               AND cerrado_en < NOW() - INTERVAL 24 HOUR",
            [$cat]
        );
        return $stmt->rowCount();
    }

    /**
     * Cierra una solicitud **dejándola visible** en los listados.
     *
     * `cambiarEstado()` con 'tramitado' además la archiva, y `getByUsuario()` filtra
     * `status_archivado = 0`: la solicitud desaparecería de «Mis Solicitudes» del
     * titular justo cuando tiene que leer ahí la respuesta del admin. Aquí se fija el
     * estado y `cerrado_en` sin tocar la bandera de archivado.
     */
    public function cerrarSinArchivar(int $ticketId, string $estado, int $adminId): void {
        $this->query(
            "UPDATE tickets SET estado = ?, asignado_a = ?, cerrado_en = NOW() WHERE id = ?",
            [$estado, $adminId, $ticketId]
        );
    }

    public function cambiarEstadoAdmin(int $ticketId, string $estado, int $adminId): void {
        $cerradoEn = habbit_estado_ticket_es_final($estado) ? 'NOW()' : 'NULL';
        $archivado = habbit_estado_ticket_archiva($estado) ? 1 : 0;
        $this->query(
            "UPDATE tickets SET estado_admin = ?, asignado_a = ?, cerrado_en = $cerradoEn,
                    status_archivado = ? WHERE id = ?",
            [$estado, $adminId, $archivado, $ticketId]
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

    // Medidas marcadas por solicitud, como mapa ticket_id => [claves de medida].
    public function getMedidasPorTickets(array $ticketIds): array {
        if (empty($ticketIds) || !$this->tablaExiste('medidas_ticket')) return [];
        $ph   = implode(',', array_fill(0, count($ticketIds), '?'));
        $rows = $this->query(
            "SELECT ticket_id, medida FROM medidas_ticket WHERE ticket_id IN ($ph)",
            $ticketIds
        )->fetchAll();
        $map = [];
        foreach ($rows as $r) { $map[$r['ticket_id']][] = $r['medida']; }
        return $map;
    }

    /**
     * Reemplaza las medidas marcadas de una solicitud por la lista recibida.
     * Solo inserta/borra lo que cambió, para no perder `creado_en` ni `marcado_por`
     * de las que ya estaban: son sanciones y el rastro importa.
     */
    public function guardarMedidas(int $ticketId, array $medidas, int $usuarioId): void {
        if (!$this->tablaExiste('medidas_ticket')) return;

        $actuales = array_column(
            $this->query("SELECT medida FROM medidas_ticket WHERE ticket_id = ?", [$ticketId])->fetchAll(),
            'medida'
        );
        $agregar = array_diff($medidas, $actuales);
        $quitar  = array_diff($actuales, $medidas);

        $propia = !$this->db->inTransaction();
        if ($propia) $this->db->beginTransaction();
        try {
            foreach ($agregar as $m) {
                $this->query(
                    "INSERT INTO medidas_ticket (ticket_id, medida, marcado_por) VALUES (?, ?, ?)",
                    [$ticketId, $m, $usuarioId]
                );
            }
            if ($quitar) {
                $ph = implode(',', array_fill(0, count($quitar), '?'));
                $this->query(
                    "DELETE FROM medidas_ticket WHERE ticket_id = ? AND medida IN ($ph)",
                    array_merge([$ticketId], array_values($quitar))
                );
            }
            if ($propia) $this->db->commit();
        } catch (\Throwable $e) {
            if ($propia) $this->db->rollBack();
            throw $e;
        }
    }

    // $interno = true → nota que solo ven administrador y convivencia (no avisa al titular).
    public function agregarComentario(int $ticketId, int $usuarioId, string $comentario, bool $interno = false): void {
        $this->query(
            "INSERT INTO comentarios_ticket (ticket_id, usuario_id, comentario, interno) VALUES (?, ?, ?, ?)",
            [$ticketId, $usuarioId, trim($comentario), $interno ? 1 : 0]
        );
    }

    /**
     * Comentarios de una lista de solicitudes.
     *
     * Por defecto **excluye las notas internas**: así, si alguna vista nueva olvida
     * filtrarlas, el fallo es no mostrarlas, nunca filtrarlas a quien no debe.
     * Solo administrador y convivencia deben pasar $incluirInternos = true.
     */
    public function getComentariosPorTickets(array $ticketIds, bool $incluirInternos = false): array {
        if (empty($ticketIds)) return [];
        $placeholders = implode(',', array_fill(0, count($ticketIds), '?'));
        $filtro = $incluirInternos ? '' : ' AND c.interno = 0';
        $rows = $this->query(
            "SELECT c.ticket_id, c.comentario, c.creado_en, c.interno,
                    u.nombre, u.apellido, r.nombre AS autor_rol
             FROM comentarios_ticket c
             JOIN usuarios u ON u.id = c.usuario_id
             JOIN roles r    ON r.id = u.rol_id
             WHERE c.ticket_id IN ($placeholders)$filtro
             ORDER BY c.creado_en ASC",
            $ticketIds
        )->fetchAll();
        $map = [];
        foreach ($rows as $r) {
            $map[$r['ticket_id']][] = $r;
        }
        return $map;
    }

    /**
     * Una solicitud con todo lo del listado del staff (categoría, quien radicó y su rol, su
     * unidad vigente, el posible implicado y a quién está asignada), sin importar si está
     * archivada. La usa el caso imprimible (TicketController::descargarCaso()).
     */
    public function getCaso(int $ticketId): array|false {
        return $this->query(
            "SELECT t.*, ct.nombre AS categoria, r.nombre AS creador_rol,
                    u.nombre AS creador_nombre, u.apellido AS creador_apellido,
                    a2.nombre AS asignado_nombre,
                    ap.numero AS implicado_apto, tor.nombre AS implicado_torre,
                    apc.numero AS creador_apto, torc.nombre AS creador_torre
             FROM tickets t
             JOIN usuarios u  ON u.id = t.creado_por
             JOIN roles r     ON r.id = u.rol_id
             LEFT JOIN categorias_ticket ct ON ct.id = t.categoria_id
             LEFT JOIN usuarios a2     ON a2.id = t.asignado_a
             LEFT JOIN apartamentos ap ON ap.id = t.apartamento_id
             LEFT JOIN torres tor      ON tor.id = ap.torre_id
             LEFT JOIN historial_propiedad hpc ON hpc.usuario_id = t.creado_por AND hpc.fecha_fin IS NULL
             LEFT JOIN apartamentos apc ON apc.id = hpc.apartamento_id
             LEFT JOIN torres torc      ON torc.id = apc.torre_id
             WHERE t.id = ?
             LIMIT 1",
            [$ticketId]
        )->fetch();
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
