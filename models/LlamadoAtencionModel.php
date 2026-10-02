<?php
require_once __DIR__ . '/BaseModel.php';

class LlamadoAtencionModel extends BaseModel {

    // Roles autorizados a emitir y a retirar un llamado de atención
    public const ROLES_AUTORIZADOS = ['administrador', 'celador', 'convivencia', 'ingeniero'];

    public function crear(array $data): int {
        $this->query(
            "INSERT INTO llamados_atencion (usuario_id, creado_por, motivo, descripcion)
             VALUES (?, ?, ?, ?)",
            [
                $data['usuario_id'],
                $data['creado_por'],
                trim($data['motivo']),
                trim($data['descripcion']),
            ]
        );
        return (int) $this->db->lastInsertId();
    }

    // Llamados vigentes de un titular — los que ve en la alerta de su dashboard
    public function getActivosPorUsuario(int $usuarioId): array {
        return $this->query(
            "SELECT l.*, u.nombre AS emisor_nombre, u.apellido AS emisor_apellido, r.nombre AS emisor_rol
             FROM llamados_atencion l
             JOIN usuarios u ON u.id = l.creado_por
             JOIN roles r    ON r.id = u.rol_id
             WHERE l.usuario_id = ? AND l.activo = 1
             ORDER BY l.creado_en DESC",
            [$usuarioId]
        )->fetchAll();
    }

    // Llamados de un titular, para su propia vista «Mis Llamados».
    // Con $soloActivos = false trae también los retirados (y quién los retiró),
    // porque al titular se le muestra el historial aunque ya no estén vigentes.
    public function getPorUsuario(int $usuarioId, bool $soloActivos = true): array {
        $where = $soloActivos ? 'AND l.activo = 1' : '';
        return $this->query(
            "SELECT l.*,
                    emi.nombre AS emisor_nombre, emi.apellido AS emisor_apellido,
                    rol_emi.nombre AS emisor_rol,
                    ret.nombre AS retirador_nombre, ret.apellido AS retirador_apellido
             FROM llamados_atencion l
             JOIN usuarios emi  ON emi.id = l.creado_por
             JOIN roles rol_emi ON rol_emi.id = emi.rol_id
             LEFT JOIN usuarios ret ON ret.id = l.retirado_por
             WHERE l.usuario_id = ? $where
             ORDER BY l.activo DESC, l.creado_en DESC",
            [$usuarioId]
        )->fetchAll();
    }

    public function getTodos(bool $soloActivos = true): array {
        $where = $soloActivos ? "WHERE l.activo = 1" : "";
        return $this->query(
            "SELECT l.*,
                    tit.nombre AS titular_nombre, tit.apellido AS titular_apellido,
                    t.nombre AS torre, a.numero AS apartamento,
                    emi.nombre AS emisor_nombre, emi.apellido AS emisor_apellido,
                    rol_emi.nombre AS emisor_rol,
                    ret.nombre AS retirador_nombre, ret.apellido AS retirador_apellido
             FROM llamados_atencion l
             JOIN usuarios tit  ON tit.id = l.usuario_id
             JOIN usuarios emi  ON emi.id = l.creado_por
             JOIN roles rol_emi ON rol_emi.id = emi.rol_id
             LEFT JOIN usuarios ret ON ret.id = l.retirado_por
             LEFT JOIN historial_propiedad hp ON hp.usuario_id = l.usuario_id AND hp.fecha_fin IS NULL
             LEFT JOIN apartamentos a ON a.id = hp.apartamento_id
             LEFT JOIN torres t ON t.id = a.torre_id
             $where
             ORDER BY l.creado_en DESC"
        )->fetchAll();
    }

    public function getById(int $id): ?array {
        $row = $this->query(
            "SELECT l.*, u.nombre AS titular_nombre, u.apellido AS titular_apellido, u.email AS titular_email
             FROM llamados_atencion l
             JOIN usuarios u ON u.id = l.usuario_id
             WHERE l.id = ?",
            [$id]
        )->fetch();
        return $row ?: null;
    }

    // Retiro lógico: desaparece de la vista del titular pero queda el historial
    public function retirar(int $id, int $staffId): void {
        $this->query(
            "UPDATE llamados_atencion
             SET activo = 0, retirado_por = ?, retirado_en = NOW()
             WHERE id = ? AND activo = 1",
            [$staffId, $id]
        );
    }

    // Titulares activos con su ubicación, para el selector del formulario
    public function getTitulares(): array {
        return $this->query(
            "SELECT u.id, u.nombre, u.apellido, t.nombre AS torre, a.numero AS apartamento
             FROM usuarios u
             JOIN roles r ON r.id = u.rol_id AND r.nombre = 'titular'
             LEFT JOIN historial_propiedad hp ON hp.usuario_id = u.id AND hp.fecha_fin IS NULL
             LEFT JOIN apartamentos a ON a.id = hp.apartamento_id
             LEFT JOIN torres t ON t.id = a.torre_id
             WHERE u.activo = 1
             ORDER BY u.nombre, u.apellido"
        )->fetchAll();
    }

    // Conteo de llamados por titular (vigentes e historicos) para el aviso de reincidencia
    public function getConteoPorTitular(): array {
        $filas = $this->query(
            "SELECT usuario_id,
                    SUM(activo = 1) AS activos,
                    COUNT(*)        AS total
             FROM llamados_atencion
             GROUP BY usuario_id"
        )->fetchAll();

        $conteos = [];
        foreach ($filas as $f) {
            $conteos[(int) $f['usuario_id']] = [
                'activos' => (int) $f['activos'],
                'total'   => (int) $f['total'],
            ];
        }
        return $conteos;
    }

    /* ═══ Documentos adjuntos ═══════════════════════════════════════════ */

    public function agregarDocumento(array $d): void {
        $this->query(
            "INSERT INTO documentos_llamado (llamado_id, subido_por, nombre_original, archivo, extension, tamano)
             VALUES (?, ?, ?, ?, ?, ?)",
            [$d['llamado_id'], $d['subido_por'], $d['nombre_original'], $d['archivo'], $d['extension'], $d['tamano']]
        );
    }

    public function getDocumento(int $id): ?array {
        $row = $this->query(
            "SELECT d.*, l.usuario_id AS titular_id
             FROM documentos_llamado d
             JOIN llamados_atencion l ON l.id = d.llamado_id
             WHERE d.id = ?",
            [$id]
        )->fetch();
        return $row ?: null;
    }

    // Documentos agrupados por llamado: [llamado_id => [doc, doc, …]]
    public function getDocumentosPorLlamados(array $ids): array {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) { return []; }
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $filas  = $this->query(
            "SELECT id, llamado_id, nombre_original, extension, tamano
             FROM documentos_llamado
             WHERE llamado_id IN ($marcas)
             ORDER BY creado_en",
            $ids
        )->fetchAll();

        $agrupados = [];
        foreach ($filas as $f) {
            $agrupados[(int) $f['llamado_id']][] = $f;
        }
        return $agrupados;
    }

    public function esTitular(int $usuarioId): bool {
        return (bool) $this->query(
            "SELECT COUNT(*) FROM usuarios u
             JOIN roles r ON r.id = u.rol_id AND r.nombre = 'titular'
             WHERE u.id = ? AND u.activo = 1",
            [$usuarioId]
        )->fetchColumn();
    }
}
