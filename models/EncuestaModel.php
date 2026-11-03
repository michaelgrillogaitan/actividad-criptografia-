<?php
require_once __DIR__ . '/BaseModel.php';

class EncuestaModel extends BaseModel {

    public function __construct() {
        parent::__construct();
        if (empty($_SESSION['_encuesta_migrada'])) {
            $this->migrar();
            $_SESSION['_encuesta_migrada'] = true;
        }
    }

    private function migrar(): void {
        try {
            if (!$this->tablaExiste('encuestas')) {
                $this->db->exec("CREATE TABLE encuestas (
                    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    codigo       VARCHAR(20)  UNIQUE,
                    titulo       VARCHAR(255) NOT NULL,
                    pregunta     TEXT         NOT NULL,
                    tipo         ENUM('opcion_multiple','si_no','calificacion') NOT NULL DEFAULT 'opcion_multiple',
                    estado       ENUM('activa','cerrada','programada')           NOT NULL DEFAULT 'activa',
                    destinatario ENUM('todo','torre')                            NOT NULL DEFAULT 'todo',
                    torre_id     INT UNSIGNED NULL,
                    fecha_inicio DATE         NULL,
                    fecha_cierre DATE         NOT NULL,
                    creado_en    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            }
            if (!$this->tablaExiste('opciones_encuesta')) {
                $this->db->exec("CREATE TABLE opciones_encuesta (
                    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    encuesta_id INT UNSIGNED NOT NULL,
                    texto       VARCHAR(255) NOT NULL,
                    FOREIGN KEY (encuesta_id) REFERENCES encuestas(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            }
            if (!$this->tablaExiste('votos_encuesta')) {
                $this->db->exec("CREATE TABLE votos_encuesta (
                    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    encuesta_id INT UNSIGNED NOT NULL,
                    opcion_id   INT UNSIGNED NULL,
                    usuario_id  INT UNSIGNED NOT NULL,
                    votado_en   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY voto_unico (encuesta_id, usuario_id),
                    FOREIGN KEY (encuesta_id) REFERENCES encuestas(id) ON DELETE CASCADE,
                    FOREIGN KEY (opcion_id)   REFERENCES opciones_encuesta(id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            }
            if (!$this->tablaExiste('adjuntos_encuesta')) {
                $this->db->exec("CREATE TABLE adjuntos_encuesta (
                    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    encuesta_id     INT UNSIGNED NOT NULL,
                    tipo            ENUM('imagen','documento') NOT NULL,
                    nombre_original VARCHAR(255) NOT NULL,
                    archivo         VARCHAR(255) NOT NULL,
                    extension       VARCHAR(10)  NOT NULL,
                    tamano          INT UNSIGNED NOT NULL DEFAULT 0,
                    creado_en       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_ae_encuesta (encuesta_id),
                    FOREIGN KEY (encuesta_id) REFERENCES encuestas(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            }
            // Auto-crear opciones para encuestas si_no/calificacion sin opciones
            if ($this->tablaExiste('encuestas') && $this->tablaExiste('opciones_encuesta')) {
                $sinOps = $this->query(
                    "SELECT e.id, e.tipo FROM encuestas e
                     LEFT JOIN opciones_encuesta o ON o.encuesta_id = e.id
                     WHERE e.tipo IN ('si_no','calificacion')
                     GROUP BY e.id, e.tipo
                     HAVING COUNT(o.id) = 0"
                )->fetchAll();
                foreach ($sinOps as $enc) {
                    if ($enc['tipo'] === 'si_no') {
                        $this->query(
                            "INSERT INTO opciones_encuesta (encuesta_id, texto) VALUES (?,?),(?,?)",
                            [$enc['id'], 'Sí', $enc['id'], 'No']
                        );
                    } else {
                        foreach (['1','2','3','4','5'] as $v) {
                            $this->query(
                                "INSERT INTO opciones_encuesta (encuesta_id, texto) VALUES (?,?)",
                                [$enc['id'], $v]
                            );
                        }
                    }
                }
            }
        } catch (PDOException) {}
    }

    private function generarCodigo(): string {
        $ultimo = $this->query("SELECT codigo FROM encuestas ORDER BY id DESC LIMIT 1")->fetchColumn();
        if (!$ultimo) return 'EN-201';
        preg_match('/EN-(\d+)/', (string)$ultimo, $m);
        return 'EN-' . ((int)($m[1] ?? 200) + 1);
    }

    public function crear(array $d): int {
        $this->query(
            "INSERT INTO encuestas (codigo, titulo, pregunta, tipo, estado, destinatario, torre_id, fecha_inicio, fecha_cierre)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $this->generarCodigo(),
                $d['titulo'],
                $d['pregunta'],
                $d['tipo']         ?? 'opcion_multiple',
                $d['estado']       ?? 'activa',
                $d['destinatario'] ?? 'todo',
                $d['torre_id']     ?: null,
                $d['fecha_inicio'] ?? date('Y-m-d'),
                $d['fecha_cierre'],
            ]
        );
        return (int)$this->db->lastInsertId();
    }

    public function getTodas(array $f = []): array {
        $w = [];
        $p = [];
        if (!empty($f['estado'])) { $w[] = "e.estado = ?"; $p[] = $f['estado']; }
        if (!empty($f['tipo']))   { $w[] = "e.tipo = ?";   $p[] = $f['tipo'];   }
        if (!empty($f['fecha_desde'])) { $w[] = "DATE(e.creado_en) >= ?"; $p[] = $f['fecha_desde']; }
        if (!empty($f['fecha_hasta'])) { $w[] = "DATE(e.creado_en) <= ?"; $p[] = $f['fecha_hasta']; }

        $sql = "SELECT e.*, t.nombre AS torre_nombre,
                       (SELECT COUNT(*) FROM votos_encuesta v WHERE v.encuesta_id = e.id) AS total_votos,
                       DATEDIFF(e.fecha_cierre, CURDATE()) AS dias_restantes
                FROM encuestas e
                LEFT JOIN torres t ON t.id = e.torre_id"
             . ($w ? " WHERE " . implode(' AND ', $w) : "")
             . " ORDER BY e.creado_en DESC";
        return $this->query($sql, $p)->fetchAll();
    }

    public function getById(int $id): ?array {
        $r = $this->query(
            "SELECT e.*, t.nombre AS torre_nombre,
                    (SELECT COUNT(*) FROM votos_encuesta v WHERE v.encuesta_id = e.id) AS total_votos,
                    DATEDIFF(e.fecha_cierre, CURDATE()) AS dias_restantes
             FROM encuestas e
             LEFT JOIN torres t ON t.id = e.torre_id
             WHERE e.id = ?",
            [$id]
        )->fetch();
        return $r ?: null;
    }

    public function getOpciones(int $encuestaId): array {
        return $this->query(
            "SELECT o.*,
                    (SELECT COUNT(*) FROM votos_encuesta v WHERE v.opcion_id = o.id) AS votos
             FROM opciones_encuesta o
             WHERE o.encuesta_id = ?
             ORDER BY o.id ASC",
            [$encuestaId]
        )->fetchAll();
    }

    public function agregarOpcion(int $encuestaId, string $texto): int {
        $this->query(
            "INSERT INTO opciones_encuesta (encuesta_id, texto) VALUES (?, ?)",
            [$encuestaId, trim($texto)]
        );
        return (int)$this->db->lastInsertId();
    }

    public function eliminarOpcion(int $id): void {
        $this->query("DELETE FROM opciones_encuesta WHERE id = ?", [$id]);
    }

    // 'fecha_inicio' es opcional: solo llega al editar una encuesta programada (su fecha
    // de publicación). Sin ella se conserva la que tenía.
    public function actualizar(int $id, array $d): void {
        $this->query(
            "UPDATE encuestas SET titulo=?, pregunta=?, tipo=?, estado=?, destinatario=?, torre_id=?, fecha_cierre=?,
                    fecha_inicio = COALESCE(?, fecha_inicio)
             WHERE id=?",
            [
                $d['titulo'],
                $d['pregunta'],
                $d['tipo'],
                $d['estado'],
                $d['destinatario'],
                $d['torre_id'] ?: null,
                $d['fecha_cierre'],
                $d['fecha_inicio'] ?? null,
                $id,
            ]
        );
    }

    /**
     * Publica las encuestas programadas cuya fecha de publicación (fecha_inicio) ya llegó y
     * devuelve sus ids, para que cron/diario.php avise a los titulares. Una programada que ya
     * pasó su fecha de cierre no se publica: se cierra, porque nadie alcanzaría a responderla.
     */
    public function activarProgramadas(): array {
        $this->query(
            "UPDATE encuestas SET estado = 'cerrada'
             WHERE estado = 'programada' AND fecha_cierre < CURDATE()"
        );
        $ids = $this->query(
            "SELECT id FROM encuestas
             WHERE estado = 'programada' AND (fecha_inicio IS NULL OR fecha_inicio <= CURDATE())"
        )->fetchAll(PDO::FETCH_COLUMN);
        $ids = array_map('intval', $ids);
        if ($ids) {
            $marcas = implode(',', array_fill(0, count($ids), '?'));
            $this->query("UPDATE encuestas SET estado = 'activa' WHERE id IN ($marcas) AND estado = 'programada'", $ids);
        }
        return $ids;
    }

    public function cerrar(int $id): void {
        $this->query("UPDATE encuestas SET estado='cerrada' WHERE id=?", [$id]);
    }



    public function getTorreUsuario(int $usuarioId): ?int {
        $res = $this->query(
            "SELECT a.torre_id
             FROM historial_propiedad hp
             JOIN apartamentos a ON a.id = hp.apartamento_id
             WHERE hp.usuario_id = ? AND hp.fecha_fin IS NULL
             LIMIT 1",
            [$usuarioId]
        )->fetchColumn();
        return ($res !== false && $res !== null) ? (int)$res : null;
    }

    public function getActivasParaTitular(int $usuarioId): array {
        return $this->query(
            "SELECT e.*,
                    (SELECT COUNT(*) FROM votos_encuesta v WHERE v.encuesta_id = e.id) AS total_votos,
                    (SELECT COUNT(*) FROM votos_encuesta v WHERE v.encuesta_id = e.id AND v.usuario_id = ?) AS ya_voto,
                    DATEDIFF(e.fecha_cierre, CURDATE()) AS dias_restantes
             FROM encuestas e
             WHERE e.estado = 'activa'
               AND e.fecha_cierre >= CURDATE()
               AND (
                   e.destinatario = 'todo'
                   OR (e.destinatario = 'torre' AND e.torre_id = (
                       SELECT a.torre_id
                       FROM historial_propiedad hp
                       JOIN apartamentos a ON a.id = hp.apartamento_id
                       WHERE hp.usuario_id = ? AND hp.fecha_fin IS NULL
                       LIMIT 1
                   ))
               )
             ORDER BY e.creado_en DESC",
            [$usuarioId, $usuarioId]
        )->fetchAll();
    }

    /**
     * Correos de los titulares que deben recibir el aviso de una encuesta: activos, con
     * correo y con las notificaciones de noticias encendidas (las encuestas se responden
     * desde Noticias). Si la encuesta es por torre, solo los de esa torre — misma regla que
     * getActivasParaTitular() usa para mostrársela.
     */
    public function getDestinatarios(array $encuesta): array {
        $sql = "SELECT DISTINCT u.email
                FROM usuarios u
                JOIN roles r ON r.id = u.rol_id AND r.nombre = 'titular'
                WHERE u.activo = 1 AND u.email IS NOT NULL AND u.email <> ''
                  AND (u.notif_noticias IS NULL OR u.notif_noticias = 1)";
        $params = [];
        if ($encuesta['destinatario'] === 'torre') {
            $sql .= " AND EXISTS (
                        SELECT 1 FROM historial_propiedad hp
                        JOIN apartamentos a ON a.id = hp.apartamento_id
                        WHERE hp.usuario_id = u.id AND hp.fecha_fin IS NULL AND a.torre_id = ?
                      )";
            $params[] = (int) $encuesta['torre_id'];
        }
        return $this->query($sql, $params)->fetchAll(PDO::FETCH_COLUMN);
    }

    public function yaVoto(int $encuestaId, int $usuarioId): bool {
        return (bool) $this->query(
            "SELECT COUNT(*) FROM votos_encuesta WHERE encuesta_id = ? AND usuario_id = ?",
            [$encuestaId, $usuarioId]
        )->fetchColumn();
    }

    public function votar(int $encuestaId, int $opcionId, int $usuarioId): void {
        $this->query(
            "INSERT IGNORE INTO votos_encuesta (encuesta_id, opcion_id, usuario_id) VALUES (?, ?, ?)",
            [$encuestaId, $opcionId, $usuarioId]
        );
    }
}
