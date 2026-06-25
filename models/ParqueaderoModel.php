<?php
require_once __DIR__ . '/BaseModel.php';

class ParqueaderoModel extends BaseModel {

    public function getZonasConParqueaderos(): array {
        if (!$this->tablaExiste('zonas_parqueadero')) return [];
        $zonas = $this->query(
            "SELECT * FROM zonas_parqueadero WHERE activo = 1 ORDER BY tipo, nombre"
        )->fetchAll();
        if (!$zonas) return [];

        // Verificar columnas una sola vez fuera del loop
        $tieneVehiculo = $this->columnaExiste('usuarios', 'tipo_vehiculo');
        $tienePlaca    = $this->columnaExiste('usuarios', 'placa_vehiculo');
        $vSql  = $tieneVehiculo ? ', u.tipo_vehiculo' : '';
        $pSql  = $tienePlaca    ? ', u.placa_vehiculo' : '';

        // Traer todos los parqueaderos de todas las zonas en una sola query
        $zonaIds      = array_column($zonas, 'id');
        $placeholders = implode(',', array_fill(0, count($zonaIds), '?'));
        $todos = $this->query(
            "SELECT p.*,
                    ap.id AS asignacion_id, ap.tipo_asignacion, ap.fecha_inicio,
                    u.id AS titular_id, u.nombre, u.apellido,
                    u.email, u.telefono, u.documento_identidad{$vSql}{$pSql}
             FROM parqueaderos p
             LEFT JOIN asignaciones_parqueadero ap ON ap.parqueadero_id = p.id AND ap.fecha_fin IS NULL
             LEFT JOIN usuarios u ON u.id = ap.usuario_id
             WHERE p.zona_id IN ($placeholders) AND p.activo = 1
             ORDER BY p.zona_id, CAST(p.numero AS UNSIGNED), p.numero",
            $zonaIds
        )->fetchAll();

        // Agrupar por zona
        $porZona = [];
        foreach ($todos as $p) {
            if (!$tieneVehiculo) $p['tipo_vehiculo']  = 'ninguno';
            if (!$tienePlaca)    $p['placa_vehiculo'] = null;
            $porZona[$p['zona_id']][] = $p;
        }

        foreach ($zonas as &$z) {
            $z['parqueaderos'] = $porZona[$z['id']] ?? [];
        }
        unset($z);
        return $zonas;
    }

    public function editarZona(int $id, string $nombre, string $tipo, ?int $nuevoTotal = null): void {
        $validos = ['carro', 'moto'];
        if (!in_array($tipo, $validos, true)) return;
        $this->query(
            "UPDATE zonas_parqueadero SET nombre = ?, tipo = ? WHERE id = ?",
            [trim($nombre), $tipo, $id]
        );

        if ($nuevoTotal === null || $nuevoTotal < 0) return;

        $total = (int) $this->query(
            "SELECT COUNT(*) FROM parqueaderos WHERE zona_id = ? AND activo = 1", [$id]
        )->fetchColumn();

        if ($nuevoTotal > $total) {
            $maxNum = (int) $this->query(
                "SELECT COALESCE(MAX(CAST(numero AS UNSIGNED)), 0) FROM parqueaderos WHERE zona_id = ?", [$id]
            )->fetchColumn();
            $add = $nuevoTotal - $total;
            for ($i = 1; $i <= $add; $i++) {
                $this->query(
                    "INSERT INTO parqueaderos (zona_id, numero, activo) VALUES (?, ?, 1)",
                    [$id, (string)($maxNum + $i)]
                );
            }
        } elseif ($nuevoTotal < $total) {
            $toRemove = $total - $nuevoTotal;
            $freeIds  = $this->query(
                "SELECT p.id FROM parqueaderos p
                 LEFT JOIN asignaciones_parqueadero ap ON ap.parqueadero_id = p.id AND ap.fecha_fin IS NULL
                 WHERE p.zona_id = ? AND p.activo = 1 AND ap.id IS NULL
                 ORDER BY CAST(p.numero AS UNSIGNED) DESC",
                [$id]
            )->fetchAll(PDO::FETCH_COLUMN);

            $idsToDelete = array_slice($freeIds, 0, $toRemove);
            if (!empty($idsToDelete)) {
                $ph = implode(',', array_fill(0, count($idsToDelete), '?'));
                $this->query("DELETE FROM parqueaderos WHERE id IN ($ph)", $idsToDelete);
            }
        }
    }

    public function crearZona(string $nombre, string $tipo, int $cantidad = 0): int {
        $this->query("INSERT INTO zonas_parqueadero (nombre, tipo) VALUES (?, ?)", [trim($nombre), $tipo]);
        $zonaId = (int) $this->db->lastInsertId();
        for ($i = 1; $i <= $cantidad; $i++) {
            $this->query("INSERT INTO parqueaderos (zona_id, numero) VALUES (?, ?)", [$zonaId, (string)$i]);
        }
        return $zonaId;
    }

    public function crearParqueadero(int $zonaId, string $numero): void {
        $this->query("INSERT INTO parqueaderos (zona_id, numero) VALUES (?, ?)", [$zonaId, trim($numero)]);
    }

    public function asignar(int $parqueaderoId, int $usuarioId, int $adminId, string $tipo = 'manual'): void {
        $this->query(
            "UPDATE asignaciones_parqueadero SET fecha_fin = CURDATE() WHERE parqueadero_id = ? AND fecha_fin IS NULL",
            [$parqueaderoId]
        );
        $this->query(
            "INSERT INTO asignaciones_parqueadero (parqueadero_id, usuario_id, fecha_inicio, asignado_por, tipo_asignacion)
             VALUES (?, ?, CURDATE(), ?, ?)",
            [$parqueaderoId, $usuarioId, $adminId, $tipo]
        );
        $this->sincronizarTipoParqueadero($usuarioId);
    }

    public function desasignar(int $parqueaderoId): void {
        $row = $this->query(
            "SELECT usuario_id FROM asignaciones_parqueadero WHERE parqueadero_id = ? AND fecha_fin IS NULL",
            [$parqueaderoId]
        )->fetch();
        $this->query(
            "UPDATE asignaciones_parqueadero SET fecha_fin = CURDATE() WHERE parqueadero_id = ? AND fecha_fin IS NULL",
            [$parqueaderoId]
        );
        if ($row && $row['usuario_id']) {
            $this->sincronizarTipoParqueadero((int) $row['usuario_id']);
        }
    }

    private function sincronizarTipoParqueadero(int $usuarioId): void {
        if (!$this->columnaExiste('historial_propiedad', 'tipo_parqueadero')) return;
        $tipos = $this->query(
            "SELECT z.tipo FROM asignaciones_parqueadero ap
             JOIN parqueaderos p ON p.id = ap.parqueadero_id
             JOIN zonas_parqueadero z ON z.id = p.zona_id
             WHERE ap.usuario_id = ? AND ap.fecha_fin IS NULL",
            [$usuarioId]
        )->fetchAll(PDO::FETCH_COLUMN);

        $tipo = match(true) {
            in_array('carro', $tipos) && in_array('moto', $tipos) => 'ambos',
            in_array('carro', $tipos)                             => 'carro',
            in_array('moto',  $tipos)                             => 'moto',
            default                                               => 'ninguno',
        };
        $this->query(
            "UPDATE historial_propiedad SET tipo_parqueadero = ? WHERE usuario_id = ? AND fecha_fin IS NULL",
            [$tipo, $usuarioId]
        );
    }

    public function getEstadisticas(): array {
        $vacio = ['total' => 0, 'ocupados' => 0, 'libres' => 0, 'titulares_vehiculo' => 0, 'necesita_sorteo' => false];
        if (!$this->tablaExiste('zonas_parqueadero')) {
            return ['carro' => $vacio, 'moto' => $vacio];
        }
        $tieneVehiculo = $this->columnaExiste('usuarios', 'tipo_vehiculo');
        $stats = [];
        foreach (['carro', 'moto'] as $tipo) {
            $total = (int) $this->query(
                "SELECT COUNT(*) FROM parqueaderos p
                 JOIN zonas_parqueadero z ON z.id = p.zona_id
                 WHERE z.tipo = ? AND p.activo = 1 AND z.activo = 1",
                [$tipo]
            )->fetchColumn();

            $ocupados = (int) $this->query(
                "SELECT COUNT(*) FROM asignaciones_parqueadero ap
                 JOIN parqueaderos p ON p.id = ap.parqueadero_id
                 JOIN zonas_parqueadero z ON z.id = p.zona_id
                 WHERE z.tipo = ? AND ap.fecha_fin IS NULL AND p.activo = 1 AND z.activo = 1",
                [$tipo]
            )->fetchColumn();

            $titularesVehiculo = 0;
            if ($tieneVehiculo) {
                $cond = $tipo === 'carro'
                    ? "u.tipo_vehiculo IN ('carro','ambos')"
                    : "u.tipo_vehiculo IN ('moto','ambos')";
                $titularesVehiculo = (int) $this->query(
                    "SELECT COUNT(u.id) FROM usuarios u
                     JOIN roles r ON r.id = u.rol_id AND r.nombre IN ('titular','residente')
                     WHERE u.activo = 1 AND {$cond}"
                )->fetchColumn();
            }

            $stats[$tipo] = [
                'total'              => $total,
                'ocupados'           => $ocupados,
                'libres'             => $total - $ocupados,
                'titulares_vehiculo' => $titularesVehiculo,
                'necesita_sorteo'    => $titularesVehiculo > $total,
            ];
        }
        return $stats;
    }

    public function getTitularesParaAsignar(string $tipoZona): array {
        if (!$this->columnaExiste('usuarios', 'tipo_vehiculo')) {
            return $this->query(
                "SELECT u.id, u.nombre, u.apellido FROM usuarios u
                 JOIN roles r ON r.id = u.rol_id AND r.nombre IN ('titular','residente')
                 WHERE u.activo = 1 ORDER BY u.nombre, u.apellido"
            )->fetchAll();
        }
        $cond = $tipoZona === 'carro'
            ? "u.tipo_vehiculo IN ('carro','ambos')"
            : "u.tipo_vehiculo IN ('moto','ambos')";
        return $this->query(
            "SELECT u.id, u.nombre, u.apellido FROM usuarios u
             JOIN roles r ON r.id = u.rol_id AND r.nombre IN ('titular','residente')
             WHERE u.activo = 1 AND {$cond}
             ORDER BY u.nombre, u.apellido"
        )->fetchAll();
    }

    public function ejecutarSorteo(string $tipo, int $adminId): array {
        if (!$this->tablaExiste('zonas_parqueadero') || !$this->columnaExiste('usuarios', 'tipo_vehiculo')) {
            return ['asignados' => [], 'sin_espacio' => [], 'tipo' => $tipo];
        }

        // Liberar todas las asignaciones activas del tipo para empezar desde cero
        $this->query(
            "UPDATE asignaciones_parqueadero ap
             JOIN parqueaderos p ON p.id = ap.parqueadero_id
             JOIN zonas_parqueadero z ON z.id = p.zona_id
             SET ap.fecha_fin = CURDATE()
             WHERE ap.fecha_fin IS NULL AND z.tipo = ?",
            [$tipo]
        );

        $cond = $tipo === 'carro'
            ? "u.tipo_vehiculo IN ('carro','ambos')"
            : "u.tipo_vehiculo IN ('moto','ambos')";

        $tieneVehiculo = $this->columnaExiste('usuarios', 'tipo_vehiculo');
        $tienePlaca    = $this->columnaExiste('usuarios', 'placa_vehiculo');
        $vSql = $tieneVehiculo ? ', u.tipo_vehiculo' : '';
        $pSql = $tienePlaca    ? ', u.placa_vehiculo' : '';

        $eligibles = $this->query(
            "SELECT u.id, u.nombre, u.apellido{$vSql}{$pSql},
                    a.numero AS apartamento, t.nombre AS torre
             FROM usuarios u
             JOIN roles r ON r.id = u.rol_id AND r.nombre IN ('titular','residente')
             LEFT JOIN historial_propiedad hp ON hp.usuario_id = u.id AND hp.fecha_fin IS NULL
             LEFT JOIN apartamentos a ON a.id = hp.apartamento_id
             LEFT JOIN torres t ON t.id = a.torre_id
             WHERE u.activo = 1 AND {$cond}
             AND NOT EXISTS (
                 SELECT 1 FROM facturas f
                 WHERE f.usuario_id = u.id AND f.estado = 'mora' AND f.status_archivado = 0
             )",
            []
        )->fetchAll();

        $libres = $this->query(
            "SELECT p.id, p.numero, z.nombre AS zona FROM parqueaderos p
             JOIN zonas_parqueadero z ON z.id = p.zona_id
             LEFT JOIN asignaciones_parqueadero ap ON ap.parqueadero_id = p.id AND ap.fecha_fin IS NULL
             WHERE z.tipo = ? AND p.activo = 1 AND z.activo = 1 AND ap.id IS NULL",
            [$tipo]
        )->fetchAll();

        shuffle($eligibles);
        shuffle($libres);

        $asignados  = [];
        $sinEspacio = [];
        $n = min(count($eligibles), count($libres));

        foreach ($eligibles as $i => $t) {
            if ($i < $n) {
                $spot = $libres[$i];
                $this->asignar($spot['id'], $t['id'], $adminId, 'sorteo');
                $asignados[] = [
                    'titular'       => $t['nombre'] . ' ' . $t['apellido'],
                    'puesto'        => $spot['zona'] . ' #' . $spot['numero'],
                    'apartamento'   => $t['apartamento'] ?? null,
                    'torre'         => $t['torre'] ?? null,
                    'tipo_vehiculo' => $t['tipo_vehiculo'] ?? null,
                    'placa'         => $t['placa_vehiculo'] ?? null,
                ];
            } else {
                $sinEspacio[] = $t['nombre'] . ' ' . $t['apellido'];
            }
        }

        return ['asignados' => $asignados, 'sin_espacio' => $sinEspacio, 'tipo' => $tipo];
    }

    public function getResumenTitulares(): array {
        $total = (int) $this->query(
            "SELECT COUNT(u.id) FROM usuarios u
             JOIN roles r ON r.id = u.rol_id AND r.nombre IN ('titular','residente')
             WHERE u.activo = 1"
        )->fetchColumn();

        $conSpot = 0;
        $conVehiculo = 0;
        $conVehiculoSinSpot = 0;

        if ($this->tablaExiste('asignaciones_parqueadero')) {
            $conSpot = (int) $this->query(
                "SELECT COUNT(DISTINCT ap.usuario_id)
                 FROM asignaciones_parqueadero ap
                 JOIN usuarios u ON u.id = ap.usuario_id AND u.activo = 1
                 WHERE ap.fecha_fin IS NULL"
            )->fetchColumn();
        }

        if ($this->columnaExiste('usuarios', 'tipo_vehiculo')) {
            $conVehiculo = (int) $this->query(
                "SELECT COUNT(u.id) FROM usuarios u
                 JOIN roles r ON r.id = u.rol_id AND r.nombre IN ('titular','residente')
                 WHERE u.activo = 1 AND u.tipo_vehiculo != 'ninguno'"
            )->fetchColumn();

            if ($this->tablaExiste('asignaciones_parqueadero')) {
                $conVehiculoSinSpot = (int) $this->query(
                    "SELECT COUNT(u.id) FROM usuarios u
                     JOIN roles r ON r.id = u.rol_id AND r.nombre IN ('titular','residente')
                     WHERE u.activo = 1 AND u.tipo_vehiculo != 'ninguno'
                     AND NOT EXISTS (
                         SELECT 1 FROM asignaciones_parqueadero ap
                         WHERE ap.usuario_id = u.id AND ap.fecha_fin IS NULL
                     )"
                )->fetchColumn();
            } else {
                $conVehiculoSinSpot = $conVehiculo;
            }
        }

        return [
            'total'                  => $total,
            'con_parqueadero'        => $conSpot,
            'sin_parqueadero'        => $total - $conSpot,
            'con_vehiculo'           => $conVehiculo,
            'con_vehiculo_sin_spot'  => $conVehiculoSinSpot,
        ];
    }

    public function actualizarTipoVehiculo(int $usuarioId, string $tipo): void {
        $validos = ['ninguno', 'carro', 'moto', 'ambos'];
        if (!in_array($tipo, $validos, true)) $tipo = 'ninguno';
        if ($this->columnaExiste('usuarios', 'tipo_vehiculo')) {
            $this->query("UPDATE usuarios SET tipo_vehiculo = ? WHERE id = ?", [$tipo, $usuarioId]);
        }
    }

    public function actualizarPlacaVehiculo(int $usuarioId, ?string $placa): void {
        if ($this->columnaExiste('usuarios', 'placa_vehiculo')) {
            $valor = $placa ? strtoupper(trim($placa)) : null;
            $this->query("UPDATE usuarios SET placa_vehiculo = ? WHERE id = ?", [$valor, $usuarioId]);
        }
    }
}
