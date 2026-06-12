<?php
require_once __DIR__ . '/BaseModel.php';

class EncuestaModel extends BaseModel {

    public function __construct() {
        parent::__construct();
        $this->migrar();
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
            // Auto-crear opciones para encuestas si_no/calificacion sin opciones
            if ($this->tablaExiste('encuestas') && $this->tablaExiste('opciones_encuesta')) {
                $sinOps = $this->query(
                    "SELECT id, tipo FROM encuestas
                     WHERE tipo IN ('si_no','calificacion')
                       AND (SELECT COUNT(*) FROM opciones_encuesta WHERE encuesta_id = encuestas.id) = 0"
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

    public function actualizar(int $id, array $d): void {
        $this->query(
            "UPDATE encuestas SET titulo=?, pregunta=?, tipo=?, estado=?, destinatario=?, torre_id=?, fecha_cierre=? WHERE id=?",
            [
                $d['titulo'],
                $d['pregunta'],
                $d['tipo'],
                $d['estado'],
                $d['destinatario'],
                $d['torre_id'] ?: null,
                $d['fecha_cierre'],
                $id,
            ]
        );
    }

    public function cerrar(int $id): void {
        $this->query("UPDATE encuestas SET estado='cerrada' WHERE id=?", [$id]);
    }

    public function getTorres(): array {
        try {
            return $this->query("SELECT id, nombre FROM torres ORDER BY nombre")->fetchAll();
        } catch (PDOException) { return []; }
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
