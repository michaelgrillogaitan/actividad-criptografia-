<?php
require_once __DIR__ . '/BaseModel.php';

class UsuarioModel extends BaseModel {

    // Normaliza 'residente' → 'titular' por si la BD fue creada con el nombre antiguo
    private const ROL_SQL = "CASE r.nombre WHEN 'residente' THEN 'titular' ELSE r.nombre END AS rol";

    public function getByEmail(string $email): array|false {
        $rolSql = self::ROL_SQL;
        return $this->query(
            "SELECT u.*, {$rolSql} FROM usuarios u
             JOIN roles r ON r.id = u.rol_id
             WHERE u.email = ? AND u.activo = 1",
            [$email]
        )->fetch();
    }

    public function getById(int $id): array|false {
        $rolSql = self::ROL_SQL;
        return $this->query(
            "SELECT u.*, {$rolSql} FROM usuarios u
             JOIN roles r ON r.id = u.rol_id WHERE u.id = ?",
            [$id]
        )->fetch();
    }

    /**
     * Una página del listado de usuarios, ya filtrada en el servidor. Devuelve
     * ['filas' => [...], 'total' => N] con las mismas columnas que getTodos().
     *
     * $filtros: 'q' (texto: nombre, correo, documento, teléfono, torre o apartamento),
     * 'rol' (nombre del rol) y 'estado' ('activo' | 'inactivo'). Antes la pantalla cargaba a
     * todos y filtraba en el navegador: con 1000 usuarios eran 7 MB de página.
     */
    public function buscarPagina(array $filtros, int $pagina, int $porPagina): array {
        $rolSql           = self::ROL_SQL;
        $tieneParqueadero = $this->columnaExiste('historial_propiedad', 'tipo_parqueadero');
        $parqSql          = $tieneParqueadero ? ', hp.tipo_parqueadero' : '';

        $where  = ["r.nombre <> 'ingeniero'"];
        $params = [];
        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $like    = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $where[] = "(CONCAT(u.nombre, ' ', u.apellido) LIKE ? OR u.email LIKE ? OR u.documento_identidad LIKE ?
                         OR u.telefono LIKE ? OR CONCAT(COALESCE(t.nombre, ''), ' ', COALESCE(a.numero, '')) LIKE ?)";
            array_push($params, $like, $like, $like, $like, $like);
        }
        if (!empty($filtros['rol'])) {
            $where[]  = 'r.nombre = ?';
            $params[] = $filtros['rol'];
        }
        if (in_array($filtros['estado'] ?? '', ['activo', 'inactivo'], true)) {
            $where[] = 'u.activo = ' . ($filtros['estado'] === 'activo' ? 1 : 0);
        }
        $desde = "FROM usuarios u
                  JOIN roles r ON r.id = u.rol_id
                  LEFT JOIN historial_propiedad hp ON hp.usuario_id = u.id AND hp.fecha_fin IS NULL
                  LEFT JOIN apartamentos a ON a.id = hp.apartamento_id
                  LEFT JOIN torres t ON t.id = a.torre_id
                  WHERE " . implode(' AND ', $where);

        $total = (int) $this->query("SELECT COUNT(*) $desde", $params)->fetchColumn();

        $porPagina = max(1, min(200, $porPagina));
        $pagina    = max(1, min($pagina, max(1, (int) ceil($total / $porPagina))));
        $offset    = ($pagina - 1) * $porPagina;
        $filas = $this->query(
            "SELECT u.*, {$rolSql}, hp.tipo_relacion{$parqSql}, t.nombre AS torre, a.numero AS apartamento
             $desde
             ORDER BY u.creado_en DESC, u.id DESC
             LIMIT $porPagina OFFSET $offset",
            $params
        )->fetchAll();
        if (!$tieneParqueadero) {
            foreach ($filas as &$fila) { $fila['tipo_parqueadero'] = 'ninguno'; }
            unset($fila);
        }
        return ['filas' => $filas, 'total' => $total, 'pagina' => $pagina];
    }

    public function getTodos(): array {
        $rolSql           = self::ROL_SQL;
        $tieneParqueadero = $this->columnaExiste('historial_propiedad', 'tipo_parqueadero');
        $parqSql          = $tieneParqueadero ? ', hp.tipo_parqueadero' : '';
        $rows = $this->query(
            "SELECT u.*, {$rolSql},
                    hp.tipo_relacion{$parqSql},
                    t.nombre AS torre, a.numero AS apartamento
             FROM usuarios u
             JOIN roles r ON r.id = u.rol_id
             LEFT JOIN historial_propiedad hp ON hp.usuario_id = u.id AND hp.fecha_fin IS NULL
             LEFT JOIN apartamentos a ON a.id = hp.apartamento_id
             LEFT JOIN torres t ON t.id = a.torre_id
             WHERE r.nombre <> 'ingeniero'
             ORDER BY u.creado_en DESC"
        )->fetchAll();
        if (!$tieneParqueadero) {
            foreach ($rows as &$row) { $row['tipo_parqueadero'] = 'ninguno'; }
        }
        return $rows;
    }

    public function getApartamentos(): array {
        return $this->query(
            "SELECT a.id, a.torre_id, a.numero, t.nombre AS torre
             FROM apartamentos a
             JOIN torres t ON t.id = a.torre_id
             WHERE a.activo = 1
             ORDER BY t.nombre, CAST(a.numero AS UNSIGNED), a.numero"
        )->fetchAll();
    }

    public function asignarApartamento(int $usuario_id, int $apartamento_id, int $registrado_por): void {
        $this->query(
            "UPDATE historial_propiedad SET fecha_fin = CURDATE() WHERE usuario_id = ? AND fecha_fin IS NULL",
            [$usuario_id]
        );
        // tipo_parqueadero empieza siempre en 'ninguno'; lo actualiza el sistema de parqueaderos al asignar un puesto
        if ($this->columnaExiste('historial_propiedad', 'tipo_parqueadero')) {
            $this->query(
                "INSERT INTO historial_propiedad (usuario_id, apartamento_id, tipo_relacion, tipo_parqueadero, fecha_inicio, registrado_por)
                 VALUES (?, ?, 'propietario', 'ninguno', CURDATE(), ?)",
                [$usuario_id, $apartamento_id, $registrado_por]
            );
        } else {
            $this->query(
                "INSERT INTO historial_propiedad (usuario_id, apartamento_id, tipo_relacion, fecha_inicio, registrado_por)
                 VALUES (?, ?, 'propietario', CURDATE(), ?)",
                [$usuario_id, $apartamento_id, $registrado_por]
            );
        }
    }

    public function actualizarParqueadero(int $usuario_id, string $tipo_parqueadero): void {
        if (!$this->columnaExiste('historial_propiedad', 'tipo_parqueadero')) return;
        $this->query(
            "UPDATE historial_propiedad SET tipo_parqueadero = ? WHERE usuario_id = ? AND fecha_fin IS NULL",
            [$tipo_parqueadero, $usuario_id]
        );
    }

    public function crear(array $data): int {
        $hash         = password_hash($data['password'], PASSWORD_BCRYPT, ['cost' => 12]);
        $valVehiculo  = ['ninguno','carro','moto','ambos'];
        $tipoVehiculo = in_array($data['tipo_vehiculo'] ?? '', $valVehiculo, true)
                        ? $data['tipo_vehiculo'] : 'ninguno';
        $placa = !empty($data['placa_vehiculo']) ? strtoupper(trim($data['placa_vehiculo'])) : null;
        try {
            $this->query(
                "INSERT INTO usuarios (rol_id, nombre, apellido, email, telefono, documento_identidad, password_hash, dia_cobro, tipo_vehiculo, placa_vehiculo)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $data['rol_id'], $data['nombre'], $data['apellido'], $data['email'],
                    $data['telefono'] ?? null, $data['documento_identidad'], $hash,
                    !empty($data['dia_cobro']) ? (int)$data['dia_cobro'] : null,
                    $tipoVehiculo, $placa,
                ]
            );
        } catch (PDOException) {
            $this->query(
                "INSERT INTO usuarios (rol_id, nombre, apellido, email, telefono, documento_identidad, password_hash)
                 VALUES (?, ?, ?, ?, ?, ?, ?)",
                [
                    $data['rol_id'], $data['nombre'], $data['apellido'], $data['email'],
                    $data['telefono'] ?? null, $data['documento_identidad'], $hash,
                ]
            );
        }
        return (int) $this->db->lastInsertId();
    }

    public function actualizarPerfil(int $id, array $data): void {
        $this->guardarCampos($id, $data, ['nombre', 'apellido', 'email', 'telefono', 'documento_identidad'], true);
    }

    public function actualizar(int $id, array $data): void {
        // dia_cobro se omite automáticamente si la columna no existe (PDO ignorará el campo al fallar)
        $this->guardarCampos($id, $data, ['nombre', 'apellido', 'email', 'telefono', 'documento_identidad', 'rol_id', 'activo', 'dia_cobro', 'tipo_vehiculo', 'placa_vehiculo'], false);
    }

    // UPDATE de los $campos presentes en $data (y la contraseña, si llega una nueva).
    // $omitirSiVacio: sin nada que cambiar no se ejecuta el UPDATE (así lo hacía actualizarPerfil).
    private function guardarCampos(int $id, array $data, array $campos, bool $omitirSiVacio): void {
        $sets   = [];
        $vals   = [];
        foreach ($campos as $c) {
            if (array_key_exists($c, $data)) {
                $sets[] = "$c = ?";
                $vals[] = $data[$c];
            }
        }
        if (isset($data['password']) && $data['password'] !== '') {
            $sets[] = "password_hash = ?";
            $vals[] = password_hash($data['password'], PASSWORD_BCRYPT, ['cost' => 12]);
        }
        if ($omitirSiVacio && empty($sets)) return;
        $vals[] = $id;
        $this->query("UPDATE usuarios SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
    }

    public function eliminar(int $id): void {
        $this->query("UPDATE usuarios SET activo = 0 WHERE id = ?", [$id]);
    }

    public function eliminarDefinitivo(int $id): bool {
        $checks = [
            "SELECT 1 FROM facturas           WHERE usuario_id  = ? LIMIT 1",
            "SELECT 1 FROM historial_propiedad WHERE usuario_id  = ? LIMIT 1",
            "SELECT 1 FROM tickets             WHERE creado_por  = ? LIMIT 1",
            "SELECT 1 FROM pagos               WHERE usuario_id  = ? LIMIT 1",
        ];
        foreach ($checks as $sql) {
            if ($this->query($sql, [$id])->fetch()) return false;
        }
        $this->query("DELETE FROM residentes_hogar         WHERE titular_id = ?", [$id]);
        $this->query("DELETE FROM asignaciones_parqueadero WHERE usuario_id = ?", [$id]);
        $this->query("DELETE FROM votos_encuesta           WHERE usuario_id = ?", [$id]);
        $this->query("DELETE FROM reservas                 WHERE usuario_id = ?", [$id]);
        $this->query("DELETE FROM usuarios                 WHERE id         = ?", [$id]);
        return true;
    }

    public function getRoles(): array {
        // "ingeniero" es un rol interno oculto: nunca debe listarse en ningún selector/UI
        return $this->query("SELECT * FROM roles WHERE nombre <> 'ingeniero'")->fetchAll();
    }

    // Verifica si un rol_id corresponde al rol interno "ingeniero" (para bloquear su creación vía la app)
    public function esRolIngeniero(int $rolId): bool {
        $row = $this->query("SELECT 1 FROM roles WHERE id = ? AND nombre = 'ingeniero'", [$rolId])->fetch();
        return $row !== false;
    }

    public function obtenerOCrearTorre(string $nombre): int {
        $nombre = trim($nombre);
        $row = $this->query("SELECT id FROM torres WHERE LOWER(nombre) = LOWER(?)", [$nombre])->fetch();
        if ($row) return (int)$row['id'];
        $this->query("INSERT INTO torres (nombre, pisos) VALUES (?, 1)", [$nombre]);
        return (int)$this->db->lastInsertId();
    }

    public function obtenerOCrearApartamento(int $torre_id, string $numero): int {
        $numero = trim($numero);
        $row = $this->query(
            "SELECT id FROM apartamentos WHERE torre_id = ? AND numero = ?", [$torre_id, $numero]
        )->fetch();
        if ($row) return (int)$row['id'];
        $this->query("INSERT INTO apartamentos (torre_id, numero, activo) VALUES (?, ?, 1)", [$torre_id, $numero]);
        return (int)$this->db->lastInsertId();
    }

    public function getRolPorNombre(string $nombre): array|false {
        $nombre = strtolower(trim($nombre));
        if ($nombre === 'ingeniero') return false; // rol interno: nunca resoluble desde import/formularios
        $row = $this->query("SELECT id FROM roles WHERE LOWER(nombre) = ?", [$nombre])->fetch();
        if ($row) return $row;
        // Alias y correcciones comunes
        $alias = [
            'residente'    => 'titular',
            'propietario'  => 'titular',
            'admin'        => 'administrador',
            'convivecia'   => 'convivencia',
            'conviviencia' => 'convivencia',
            'vigilante'    => 'celador',
            'seguridad'    => 'celador',
            'contadora'    => 'contador',
        ];
        if (isset($alias[$nombre])) {
            return $this->query("SELECT id FROM roles WHERE LOWER(nombre) = ?", [$alias[$nombre]])->fetch();
        }
        return false;
    }

    public function getApartamentoPorTorreYNumero(string $torre, string $numero): array|false {
        return $this->query(
            "SELECT a.id FROM apartamentos a
             JOIN torres t ON t.id = a.torre_id
             WHERE LOWER(t.nombre) = LOWER(?) AND a.numero = ? AND a.activo = 1
             LIMIT 1",
            [strtolower(trim($torre)), trim($numero)]
        )->fetch();
    }

    public function getResidentes(): array {
        return $this->query(
            "SELECT u.id, u.nombre, u.apellido,
                    hp.apartamento_id,
                    hp.tipo_relacion,
                    a.numero AS numero_apto,
                    t.nombre AS torre_nombre
             FROM usuarios u
             JOIN roles r ON r.id = u.rol_id AND r.nombre IN ('titular','residente')
             LEFT JOIN historial_propiedad hp ON hp.usuario_id = u.id AND hp.fecha_fin IS NULL
             LEFT JOIN apartamentos a ON a.id = hp.apartamento_id
             LEFT JOIN torres t ON t.id = a.torre_id
             WHERE u.activo = 1
             ORDER BY hp.tipo_relacion, u.nombre, u.apellido"
        )->fetchAll();
    }

    public function getApartamentoTitular(int $titular_id): array|false {
        return $this->query(
            "SELECT a.id, a.numero, t.nombre AS torre
             FROM historial_propiedad hp
             JOIN apartamentos a ON a.id = hp.apartamento_id
             JOIN torres t ON t.id = a.torre_id
             WHERE hp.usuario_id = ? AND hp.fecha_fin IS NULL",
            [$titular_id]
        )->fetch();
    }

    /**
     * Datos de apoyo para la ventana «Información del usuario» de administrador/usuarios.php,
     * como mapas por id de usuario y con una consulta agrupada cada uno (no una por usuario):
     *   'residentes' → residentes del hogar activos que registró
     *   'puestos'    → parqueaderos que tiene asignados hoy
     *   'cartera'    → facturas sin archivar: cuántas debe, cuánto, y cuántas ha pagado
     */
    public function getDetallesParaFicha(): array {
        $residentes = $puestos = $cartera = [];

        foreach ($this->query(
            "SELECT titular_id, nombre, apellido, documento_identidad, telefono
             FROM residentes_hogar WHERE activo = 1 ORDER BY nombre, apellido"
        )->fetchAll() as $r) {
            $residentes[(int) $r['titular_id']][] = [
                'nombre' => $r['nombre'], 'apellido' => $r['apellido'],
                'documento_identidad' => $r['documento_identidad'], 'telefono' => $r['telefono'],
            ];
        }

        if ($this->tablaExiste('asignaciones_parqueadero')) {
            foreach ($this->query(
                "SELECT ap.usuario_id, p.numero, z.nombre AS zona, z.tipo
                 FROM asignaciones_parqueadero ap
                 JOIN parqueaderos p      ON p.id = ap.parqueadero_id
                 JOIN zonas_parqueadero z ON z.id = p.zona_id
                 WHERE ap.fecha_fin IS NULL AND p.activo = 1 AND z.activo = 1
                 ORDER BY z.tipo, z.nombre, p.numero"
            )->fetchAll() as $r) {
                $puestos[(int) $r['usuario_id']][] = ['zona' => $r['zona'], 'numero' => $r['numero'], 'tipo' => $r['tipo']];
            }
        }

        foreach ($this->query(
            "SELECT usuario_id,
                    SUM(estado = 'pendiente') AS pendientes,
                    SUM(estado = 'mora')      AS en_mora,
                    SUM(estado = 'pagado')    AS pagadas,
                    COALESCE(SUM(CASE WHEN estado <> 'pagado' THEN total END), 0) AS deuda
             FROM facturas WHERE status_archivado = 0 GROUP BY usuario_id"
        )->fetchAll() as $r) {
            $cartera[(int) $r['usuario_id']] = [
                'pendientes' => (int) $r['pendientes'], 'en_mora' => (int) $r['en_mora'],
                'pagadas'    => (int) $r['pagadas'],    'deuda'   => (float) $r['deuda'],
            ];
        }

        return ['residentes' => $residentes, 'puestos' => $puestos, 'cartera' => $cartera];
    }

    public function getResidentesHogar(int $titular_id): array {
        return $this->query(
            "SELECT * FROM residentes_hogar
             WHERE titular_id = ? AND activo = 1
             ORDER BY nombre, apellido",
            [$titular_id]
        )->fetchAll();
    }

    public function registrarResidenteHogar(array $data): int {
        $this->query(
            "INSERT INTO residentes_hogar (titular_id, apartamento_id, nombre, apellido, documento_identidad, telefono)
             VALUES (?, ?, ?, ?, ?, ?)",
            [
                $data['titular_id'],
                $data['apartamento_id'],
                $data['nombre'],
                $data['apellido'],
                $data['documento_identidad'],
                $data['telefono'] ?? null,
            ]
        );
        return (int) $this->db->lastInsertId();
    }

    public function eliminarResidenteHogar(int $id, int $titular_id): void {
        $this->query(
            "UPDATE residentes_hogar SET activo = 0 WHERE id = ? AND titular_id = ?",
            [$id, $titular_id]
        );
    }
}
