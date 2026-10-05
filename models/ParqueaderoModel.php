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

    /**
     * Elimina una zona de parqueo con todos sus puestos. Solo si ningún puesto está asignado
     * hoy: hay que liberarlos antes, para no quitarle el parqueadero a un titular sin que el
     * admin lo vea. Devuelve ['error' => string|null, 'nombre', 'puestos', 'conservada'].
     *
     * Si algún puesto tuvo asignaciones en el pasado, la zona no se borra de la tabla: se
     * desactiva (activo = 0) junto con sus puestos, que es lo que ya filtran todos los
     * listados. Así se conserva el historial de asignaciones (asignaciones_parqueadero tiene
     * llave foránea a parqueaderos y no dejaría borrarlos). Sin historial, se borra de verdad.
     */
    public function eliminarZona(int $id): array {
        $zona = $this->query("SELECT id, nombre FROM zonas_parqueadero WHERE id = ? AND activo = 1", [$id])->fetch();
        if (!$zona) return ['error' => 'La zona no existe.'];

        $puestos = (int) $this->query("SELECT COUNT(*) FROM parqueaderos WHERE zona_id = ? AND activo = 1", [$id])->fetchColumn();
        $asignados = (int) $this->query(
            "SELECT COUNT(*) FROM asignaciones_parqueadero ap
             JOIN parqueaderos p ON p.id = ap.parqueadero_id
             WHERE p.zona_id = ? AND ap.fecha_fin IS NULL",
            [$id]
        )->fetchColumn();
        if ($asignados > 0) {
            return ['error' => "No se puede eliminar la zona «{$zona['nombre']}»: tiene {$asignados} puesto(s) asignado(s). Libéralos primero."];
        }
        $historial = (int) $this->query(
            "SELECT COUNT(*) FROM asignaciones_parqueadero ap
             JOIN parqueaderos p ON p.id = ap.parqueadero_id WHERE p.zona_id = ?",
            [$id]
        )->fetchColumn();

        $this->db->beginTransaction();
        try {
            if ($historial > 0) {
                $this->query("UPDATE parqueaderos SET activo = 0 WHERE zona_id = ?", [$id]);
                $this->query("UPDATE zonas_parqueadero SET activo = 0 WHERE id = ?", [$id]);
            } else {
                $this->query("DELETE FROM parqueaderos WHERE zona_id = ?", [$id]);
                $this->query("DELETE FROM zonas_parqueadero WHERE id = ?", [$id]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            error_log('[Eliminar zona] ' . $e->getMessage());
            return ['error' => 'No se pudo eliminar la zona.'];
        }
        return ['error' => null, 'nombre' => $zona['nombre'], 'puestos' => $puestos, 'conservada' => $historial > 0];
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

    /**
     * El sorteo total (carros y motos a la vez) solo se permite cuando los DOS sorteos por
     * tipo están habilitados, es decir, cuando en ambos hay puestos creados y más titulares
     * con vehículo que puestos. Si en uno alcanzan los puestos, sortearlo solo le quitaría el
     * suyo a quien ya lo tiene; si en uno no hay zonas, no hay nada que sortear. Lo usan la vista (botón) y sortearTotal() (por si el POST llega directo).
     */
    public function sorteoTotalHabilitado(?array $stats = null): bool {
        $stats ??= $this->getEstadisticas();
        return !empty($stats['carro']['necesita_sorteo']) && !empty($stats['moto']['necesita_sorteo']);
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
                // Hace falta sorteo cuando hay más titulares con ese vehículo que puestos... y hay
                // puestos que sortear: sin ninguna zona creada de ese tipo no hay nada que repartir.
                'necesita_sorteo'    => $total > 0 && $titularesVehiculo > $total,
            ];
        }
        return $stats;
    }

    // Titulares candidatos a un puesto. Trae también su unidad vigente (torre y
    // apartamento) porque el panel de asignación filtra por ellas.
    public function getTitularesParaAsignar(string $tipoZona): array {
        $cols = "u.id, u.nombre, u.apellido,
                    a.id AS apartamento_id, a.numero AS apartamento,
                    t.id AS torre_id, t.nombre AS torre";
        $unidad = "LEFT JOIN historial_propiedad hp ON hp.usuario_id = u.id AND hp.fecha_fin IS NULL
             LEFT JOIN apartamentos a ON a.id = hp.apartamento_id
             LEFT JOIN torres t ON t.id = a.torre_id";

        if (!$this->columnaExiste('usuarios', 'tipo_vehiculo')) {
            return $this->query(
                "SELECT {$cols} FROM usuarios u
                 JOIN roles r ON r.id = u.rol_id AND r.nombre IN ('titular','residente')
                 {$unidad}
                 WHERE u.activo = 1 ORDER BY u.nombre, u.apellido"
            )->fetchAll();
        }
        $cond = $tipoZona === 'carro'
            ? "u.tipo_vehiculo IN ('carro','ambos')"
            : "u.tipo_vehiculo IN ('moto','ambos')";
        return $this->query(
            "SELECT {$cols} FROM usuarios u
             JOIN roles r ON r.id = u.rol_id AND r.nombre IN ('titular','residente')
             {$unidad}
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

    /**
     * Inventario completo de puestos para el reporte del administrador: a qué
     * apartamento pertenece cada uno y con qué vehículo. Incluye los puestos libres
     * (las columnas del titular vienen en NULL) para que el reporte cuadre con el total.
     */
    public function getReporteParqueaderos(): array {
        if (!$this->tablaExiste('asignaciones_parqueadero')) return [];
        // Las columnas de vehículo las añadió una migración: puede que no existan.
        $colTipo  = $this->columnaExiste('usuarios', 'tipo_vehiculo')  ? 'u.tipo_vehiculo'  : "NULL AS tipo_vehiculo";
        $colPlaca = $this->columnaExiste('usuarios', 'placa_vehiculo') ? 'u.placa_vehiculo' : "NULL AS placa_vehiculo";

        return $this->query(
            "SELECT z.nombre AS zona, z.tipo AS tipo_zona, z.activo AS zona_activa,
                    pq.numero AS puesto, pq.activo AS puesto_activo,
                    u.nombre AS titular_nombre, u.apellido AS titular_apellido,
                    u.documento_identidad, u.telefono,
                    {$colTipo}, {$colPlaca},
                    t.nombre AS torre, ap2.numero AS apartamento,
                    asg.fecha_inicio, asg.tipo_asignacion
             FROM parqueaderos pq
             JOIN zonas_parqueadero z ON z.id = pq.zona_id
             LEFT JOIN asignaciones_parqueadero asg ON asg.parqueadero_id = pq.id AND asg.fecha_fin IS NULL
             LEFT JOIN usuarios u ON u.id = asg.usuario_id
             LEFT JOIN historial_propiedad hp ON hp.usuario_id = u.id AND hp.fecha_fin IS NULL
             LEFT JOIN apartamentos ap2 ON ap2.id = hp.apartamento_id
             LEFT JOIN torres t ON t.id = ap2.torre_id
             ORDER BY z.tipo, z.nombre, LENGTH(pq.numero), pq.numero"
        )->fetchAll();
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

    // Puestos de parqueadero vigentes de un titular (asignación sin fecha_fin),
    // con su zona y tipo. Devuelve lista porque un titular con vehículo 'ambos'
    // puede tener dos puestos asignados (uno de carro y uno de moto).
    public function getAsignacionesPorUsuario(int $usuarioId): array {
        if (!$this->tablaExiste('asignaciones_parqueadero')) return [];
        return $this->query(
            "SELECT p.numero, z.nombre AS zona, z.tipo, ap.fecha_inicio
             FROM asignaciones_parqueadero ap
             JOIN parqueaderos p      ON p.id = ap.parqueadero_id
             JOIN zonas_parqueadero z ON z.id = p.zona_id
             WHERE ap.usuario_id = ? AND ap.fecha_fin IS NULL
             ORDER BY z.tipo, p.numero",
            [$usuarioId]
        )->fetchAll();
    }

    // Tope de vehículos por tipo que puede declarar un titular.
    public const MAX_VEHICULOS_POR_TIPO = 5;

    // Vehículos declarados por un usuario (tabla vehiculos_usuario, migración v20).
    public function getVehiculos(int $usuarioId): array {
        if (!$this->tablaExiste('vehiculos_usuario')) return [];
        return $this->query(
            "SELECT id, tipo, placa FROM vehiculos_usuario
             WHERE usuario_id = ? ORDER BY tipo, id",
            [$usuarioId]
        )->fetchAll();
    }

    /**
     * Vehículos de TODOS los usuarios, como mapa usuario_id => [['tipo' => …, 'placa' => …], …]
     * (carros primero). Lo usan los paneles de detalle de apartamento y de usuario, que
     * muestran cuántos vehículos tiene el titular y sus placas.
     */
    public function getVehiculosPorUsuario(): array {
        if (!$this->tablaExiste('vehiculos_usuario')) return [];
        $mapa = [];
        foreach ($this->query("SELECT usuario_id, tipo, placa FROM vehiculos_usuario ORDER BY usuario_id, tipo, id")->fetchAll() as $v) {
            $mapa[(int) $v['usuario_id']][] = ['tipo' => $v['tipo'], 'placa' => $v['placa']];
        }
        return $mapa;
    }

    /**
     * Reemplaza por completo la lista de vehículos del usuario.
     * $placas llega como ['carro' => [...], 'moto' => [...]]; las vacías se descartan
     * y solo se aceptan los tipos coherentes con $tipo ('carro', 'moto' o 'ambos').
     *
     * Mantiene sincronizadas `usuarios.tipo_vehiculo` y `usuarios.placa_vehiculo` (esta
     * última con la PRIMERA placa): el sorteo, el reporte de parqueaderos y varias
     * consultas siguen leyendo esa columna y romperían si se quedara vacía.
     */
    public function guardarVehiculos(int $usuarioId, string $tipo, array $placas): void {
        if (!in_array($tipo, ['ninguno', 'carro', 'moto', 'ambos'], true)) $tipo = 'ninguno';

        $permitidos = match ($tipo) {
            'carro' => ['carro'],
            'moto'  => ['moto'],
            'ambos' => ['carro', 'moto'],
            default => [],
        };

        $limpias = [];
        foreach ($permitidos as $t) {
            $lista = is_array($placas[$t] ?? null) ? $placas[$t] : [];
            foreach (array_slice($lista, 0, self::MAX_VEHICULOS_POR_TIPO) as $pl) {
                $pl = strtoupper(trim((string) $pl));
                if ($pl !== '') $limpias[] = [$t, substr($pl, 0, 20)];
            }
        }

        $propia = !$this->db->inTransaction();
        if ($propia) $this->db->beginTransaction();
        try {
            if ($this->tablaExiste('vehiculos_usuario')) {
                $this->query("DELETE FROM vehiculos_usuario WHERE usuario_id = ?", [$usuarioId]);
                foreach ($limpias as [$t, $pl]) {
                    $this->query(
                        "INSERT INTO vehiculos_usuario (usuario_id, tipo, placa) VALUES (?, ?, ?)",
                        [$usuarioId, $t, $pl]
                    );
                }
            }
            $this->actualizarTipoVehiculo($usuarioId, $tipo);
            $this->actualizarPlacaVehiculo($usuarioId, $limpias[0][1] ?? null);
            if ($propia) $this->db->commit();
        } catch (\Throwable $e) {
            if ($propia) $this->db->rollBack();
            throw $e;
        }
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
