<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/BaseModel.php';

Auth::requerir(['administrador', 'celador']);
$esCelador = $_SESSION['usuario_rol'] === 'celador';

class ApartamentoModel extends BaseModel {
    public function getTorresConApartamentos(): array {
        $torres          = $this->query("SELECT * FROM torres ORDER BY nombre")->fetchAll();
        $tieneParqueadero = $this->columnaExiste('historial_propiedad', 'tipo_parqueadero');
        $tieneVehiculo    = $this->columnaExiste('usuarios', 'tipo_vehiculo');
        $tienePlaca       = $this->columnaExiste('usuarios', 'placa_vehiculo');
        $vehiculoSql      = $tieneVehiculo ? ', u.tipo_vehiculo' : '';
        $placaSql         = $tienePlaca    ? ', u.placa_vehiculo' : '';
        foreach ($torres as &$t) {
            if ($tieneParqueadero) {
                $t['apartamentos'] = $this->query(
                    "SELECT a.*,
                            hp.usuario_id, hp.tipo_parqueadero,
                            u.nombre, u.apellido, u.email, u.telefono, u.documento_identidad{$vehiculoSql}{$placaSql}
                     FROM apartamentos a
                     LEFT JOIN historial_propiedad hp ON hp.apartamento_id = a.id AND hp.fecha_fin IS NULL
                     LEFT JOIN usuarios u ON u.id = hp.usuario_id
                     WHERE a.torre_id = ?
                     ORDER BY CAST(a.numero AS UNSIGNED), a.numero",
                    [$t['id']]
                )->fetchAll();
            } else {
                $aptos = $this->query(
                    "SELECT a.*, hp.usuario_id, u.nombre, u.apellido, u.email, u.telefono, u.documento_identidad{$vehiculoSql}{$placaSql}
                     FROM apartamentos a
                     LEFT JOIN historial_propiedad hp ON hp.apartamento_id = a.id AND hp.fecha_fin IS NULL
                     LEFT JOIN usuarios u ON u.id = hp.usuario_id
                     WHERE a.torre_id = ?
                     ORDER BY CAST(a.numero AS UNSIGNED), a.numero",
                    [$t['id']]
                )->fetchAll();
                foreach ($aptos as &$a) { $a['tipo_parqueadero'] = 'ninguno'; }
                unset($a);
                $t['apartamentos'] = $aptos;
            }
            if (!$tieneVehiculo) {
                foreach ($t['apartamentos'] as &$a) { $a['tipo_vehiculo'] = 'ninguno'; }
                unset($a);
            }
            if (!$tienePlaca) {
                foreach ($t['apartamentos'] as &$a) { $a['placa_vehiculo'] = null; }
                unset($a);
            }
        }
        return $torres;
    }

    public function getParqueaderosPorTitulares(): array {
        if (!$this->tablaExiste('asignaciones_parqueadero')) return [];
        $rows = $this->query(
            "SELECT ap.usuario_id, p.numero, z.nombre AS zona, z.tipo
             FROM asignaciones_parqueadero ap
             JOIN parqueaderos p ON p.id = ap.parqueadero_id
             JOIN zonas_parqueadero z ON z.id = p.zona_id
             WHERE ap.fecha_fin IS NULL AND p.activo = 1 AND z.activo = 1"
        )->fetchAll();
        $map = [];
        foreach ($rows as $r) {
            $map[$r['usuario_id']][] = [
                'numero' => $r['numero'],
                'zona'   => $r['zona'],
                'tipo'   => $r['tipo'],
            ];
        }
        return $map;
    }

    public function getResidentesHogarPorApartamento(): array {
        $rows = $this->query(
            "SELECT apartamento_id, nombre, apellido, documento_identidad, telefono
             FROM residentes_hogar WHERE activo = 1
             ORDER BY apartamento_id, nombre"
        )->fetchAll();
        $map = [];
        foreach ($rows as $r) {
            $map[$r['apartamento_id']][] = $r;
        }
        return $map;
    }

    public function getFacturasRecientesPorApartamento(): array {
        $rows = $this->query(
            "SELECT f.apartamento_id, f.periodo, f.total, f.mora_acumulada, f.estado,
                    cc.nombre AS concepto
             FROM facturas f
             JOIN conceptos_cobro cc ON cc.id = f.concepto_id
             WHERE f.status_archivado = 0
             ORDER BY f.apartamento_id, f.periodo DESC, f.id DESC"
        )->fetchAll();
        $map = [];
        foreach ($rows as $r) {
            $id = $r['apartamento_id'];
            if (!isset($map[$id])) $map[$id] = [];
            if (count($map[$id]) < 6) $map[$id][] = $r;
        }
        return $map;
    }

    public function editarTorre(int $id, string $nombre, int $pisos, int $aptosPorPiso): void {
        $nombre = trim($nombre);
        $pisos  = max(1, $pisos);
        $this->query("UPDATE torres SET nombre = ?, pisos = ? WHERE id = ?", [$nombre, $pisos, $id]);
        if ($aptosPorPiso > 0) {
            for ($p = 1; $p <= $pisos; $p++) {
                for ($a = 1; $a <= $aptosPorPiso; $a++) {
                    $numero = $p . '0' . $a;
                    $this->query(
                        "INSERT IGNORE INTO apartamentos (torre_id, numero, activo) VALUES (?, ?, 1)",
                        [$id, $numero]
                    );
                }
            }
        }
    }

    public function crearTorre(string $nombre, int $pisos, int $aptosPorPiso): void {
        $this->query("INSERT INTO torres (nombre, pisos) VALUES (?, ?)", [$nombre, $pisos]);
        if ($aptosPorPiso < 1) return;
        $torreId = (int) $this->db->lastInsertId();
        for ($piso = 1; $piso <= $pisos; $piso++) {
            for ($apt = 1; $apt <= $aptosPorPiso; $apt++) {
                $this->query(
                    "INSERT IGNORE INTO apartamentos (torre_id, numero) VALUES (?, ?)",
                    [$torreId, $piso . '0' . $apt]
                );
            }
        }
    }

    public function crearApartamento(int $torreId, string $numero, float $area): void {
        $this->query("INSERT INTO apartamentos (torre_id, numero, area_m2) VALUES (?, ?, ?)",
            [$torreId, $numero, $area]);
    }

    public function getApartamento(int $id): array|false {
        return $this->query(
            "SELECT a.id, a.numero, a.torre_id, t.nombre AS torre
             FROM apartamentos a JOIN torres t ON t.id = a.torre_id WHERE a.id = ?",
            [$id]
        )->fetch();
    }

    /**
     * Motivos por los que un apartamento NO se puede eliminar (arreglo vacío = sí se puede).
     * Solo se borra una unidad que no tiene a nadie ni nada a su nombre: con titular vigente,
     * facturas, solicitudes que la señalan o residentes activos hay historia que no se puede
     * perder (y las llaves foráneas tampoco lo permitirían).
     */
    public function bloqueosApartamento(int $id): array {
        $cuenta = fn(string $sql) => (int) $this->query($sql, [$id])->fetchColumn();
        $motivos = [];
        if ($cuenta("SELECT COUNT(*) FROM historial_propiedad hp JOIN usuarios u ON u.id = hp.usuario_id
                     WHERE hp.apartamento_id = ? AND hp.fecha_fin IS NULL") > 0) {
            $motivos[] = 'tiene un titular asignado';
        }
        if (($n = $cuenta("SELECT COUNT(*) FROM facturas WHERE apartamento_id = ?")) > 0) {
            $motivos[] = "tiene {$n} factura(s)";
        }
        if (($n = $cuenta("SELECT COUNT(*) FROM tickets WHERE apartamento_id = ?")) > 0) {
            $motivos[] = "{$n} solicitud(es) lo señalan como posible implicado";
        }
        if (($n = $cuenta("SELECT COUNT(*) FROM residentes_hogar WHERE apartamento_id = ? AND activo = 1")) > 0) {
            $motivos[] = "tiene {$n} residente(s) del hogar";
        }
        return $motivos;
    }

    // Borra el apartamento y lo que quedaba colgando de él (historial ya cerrado y
    // residentes inactivos). Llamar solo si bloqueosApartamento() devolvió vacío.
    private function borrarApartamento(int $id): void {
        $this->query("DELETE FROM residentes_hogar WHERE apartamento_id = ?", [$id]);
        $this->query("DELETE FROM historial_propiedad WHERE apartamento_id = ?", [$id]);
        $this->query("DELETE FROM apartamentos WHERE id = ?", [$id]);
    }

    /** Elimina un apartamento. Devuelve el mensaje de error, o null si se eliminó. */
    public function eliminarApartamento(int $id): ?string {
        $apto = $this->getApartamento($id);
        if (!$apto) return 'El apartamento no existe.';
        $motivos = $this->bloqueosApartamento($id);
        if ($motivos) {
            return "No se puede eliminar {$apto['torre']} – Apto {$apto['numero']}: " . implode(', ', $motivos) . '.';
        }
        $this->db->beginTransaction();
        try {
            $this->borrarApartamento($id);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            error_log('[Eliminar apartamento] ' . $e->getMessage());
            return 'No se pudo eliminar el apartamento.';
        }
        return null;
    }

    /**
     * Elimina una torre con todos sus apartamentos, solo si TODOS se pueden eliminar: basta
     * uno con titular, facturas, solicitudes o residentes para que no se toque nada.
     * Devuelve ['error' => string|null, 'apartamentos' => cuántos se borraron].
     */
    public function eliminarTorre(int $id): array {
        $torre = $this->query("SELECT id, nombre FROM torres WHERE id = ?", [$id])->fetch();
        if (!$torre) return ['error' => 'La torre no existe.', 'apartamentos' => 0];

        $aptos = $this->query("SELECT id, numero FROM apartamentos WHERE torre_id = ? ORDER BY CAST(numero AS UNSIGNED), numero", [$id])->fetchAll();
        $ocupados = [];
        foreach ($aptos as $a) {
            $motivos = $this->bloqueosApartamento((int) $a['id']);
            if ($motivos) $ocupados[] = "Apto {$a['numero']} ({$motivos[0]})";
        }
        if ($ocupados) {
            $lista = implode('; ', array_slice($ocupados, 0, 5)) . (count($ocupados) > 5 ? '; y ' . (count($ocupados) - 5) . ' más' : '');
            return ['error' => "No se puede eliminar {$torre['nombre']}: " . count($ocupados) . " apartamento(s) tienen información asociada — {$lista}.", 'apartamentos' => 0];
        }

        $this->db->beginTransaction();
        try {
            foreach ($aptos as $a) { $this->borrarApartamento((int) $a['id']); }
            // Una encuesta dirigida solo a esta torre se quedaría sin destinatarios: se cierra.
            // (encuestas.torre_id es ON DELETE SET NULL.)
            if ($this->tablaExiste('encuestas')) {
                $this->query("UPDATE encuestas SET estado = 'cerrada' WHERE torre_id = ? AND estado <> 'cerrada'", [$id]);
            }
            $this->query("DELETE FROM torres WHERE id = ?", [$id]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            error_log('[Eliminar torre] ' . $e->getMessage());
            return ['error' => 'No se pudo eliminar la torre.', 'apartamentos' => 0];
        }
        return ['error' => null, 'apartamentos' => count($aptos), 'nombre' => $torre['nombre']];
    }
}

$am = new ApartamentoModel();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$esCelador) {
    // Los formularios ya enviaban el token, pero nadie lo verificaba.
    Auth::verificarCsrf();
    $action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS);
    if ($action === 'editar_torre') {
        $am->editarTorre(
            (int) filter_input(INPUT_POST, 'torre_id',      FILTER_SANITIZE_NUMBER_INT),
            filter_input(INPUT_POST, 'nombre',               FILTER_SANITIZE_SPECIAL_CHARS),
            (int) filter_input(INPUT_POST, 'pisos',          FILTER_SANITIZE_NUMBER_INT),
            (int) filter_input(INPUT_POST, 'aptos_por_piso', FILTER_SANITIZE_NUMBER_INT)
        );
    } elseif ($action === 'crear_torre') {
        $am->crearTorre(
            filter_input(INPUT_POST, 'nombre', FILTER_SANITIZE_SPECIAL_CHARS),
            (int) filter_input(INPUT_POST, 'pisos', FILTER_SANITIZE_NUMBER_INT),
            (int) filter_input(INPUT_POST, 'aptos_por_piso', FILTER_SANITIZE_NUMBER_INT)
        );
    } elseif ($action === 'crear_apto') {
        $am->crearApartamento(
            (int) filter_input(INPUT_POST, 'torre_id', FILTER_SANITIZE_NUMBER_INT),
            filter_input(INPUT_POST, 'numero', FILTER_SANITIZE_SPECIAL_CHARS),
            (float) filter_input(INPUT_POST, 'area', FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION)
        );
    } elseif ($action === 'eliminar_apto' || $action === 'eliminar_torre') {
        // Eliminar es definitivo: el modelo se niega si la unidad tiene titular, facturas,
        // solicitudes o residentes, y cada eliminación queda en la auditoría.
        require_once __DIR__ . '/../../models/AuditoriaModel.php';
        $auditoria = new AuditoriaModel();
        if ($action === 'eliminar_apto') {
            $aptoId = (int) filter_input(INPUT_POST, 'apartamento_id', FILTER_SANITIZE_NUMBER_INT);
            $apto   = $am->getApartamento($aptoId);
            $error  = $am->eliminarApartamento($aptoId);
            if ($error) {
                $_SESSION['error'] = $error;
            } else {
                $auditoria->registrar((int) $_SESSION['usuario_id'], 'eliminar_apartamento', 'apartamentos', $aptoId, null, null,
                    ['torre' => $apto['torre'], 'numero' => $apto['numero']]);
                $_SESSION['success'] = "Se eliminó {$apto['torre']} – Apto {$apto['numero']}.";
            }
        } else {
            $torreId = (int) filter_input(INPUT_POST, 'torre_id', FILTER_SANITIZE_NUMBER_INT);
            $res     = $am->eliminarTorre($torreId);
            if ($res['error']) {
                $_SESSION['error'] = $res['error'];
            } else {
                $auditoria->registrar((int) $_SESSION['usuario_id'], 'eliminar_torre', 'torres', $torreId, null, null,
                    ['torre' => $res['nombre'], 'apartamentos' => $res['apartamentos']]);
                $_SESSION['success'] = "Se eliminó {$res['nombre']} con sus {$res['apartamentos']} apartamento(s).";
            }
        }
    }
    header('Location: apartamentos.php');
    exit;
}

$torres           = $am->getTorresConApartamentos();
$residentesMap    = $am->getResidentesHogarPorApartamento();
$facturasMap      = $am->getFacturasRecientesPorApartamento();
$parqueaderosMap  = $am->getParqueaderosPorTitulares();

// Construye la estructura de datos JS por apartamento
$aptoDataJS = [];
foreach ($torres as $torre) {
    foreach ($torre['apartamentos'] as $a) {
        $aptoId    = $a['id'];
        $titId     = $a['usuario_id'] ?? null;
        $aptoDataJS[$aptoId] = [
            'numero'           => $a['numero'],
            'torre'            => $torre['nombre'],
            'area'             => $a['area_m2'],
            'titular'          => $titId ? [
                'nombre'       => $a['nombre'] . ' ' . $a['apellido'],
                'email'        => $a['email']              ?? '',
                'telefono'     => $a['telefono']           ?? '',
                'documento'    => $a['documento_identidad'] ?? '',
                'tipo_vehiculo'=> $a['tipo_vehiculo']      ?? 'ninguno',
                'placa'        => $a['placa_vehiculo']     ?? null,
            ] : null,
            'parqueadero'      => $a['tipo_parqueadero']   ?? 'ninguno',
            'spots_asignados'  => array_values($parqueaderosMap[$titId] ?? []),
            'residentes'       => array_values($residentesMap[$aptoId]  ?? []),
            'facturas'         => array_values($facturasMap[$aptoId]    ?? []),
        ];
    }
}

$pageTitle = 'Apartamentos – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Torres y Apartamentos</h1>
            <p class="text-slate-500">Mapa físico del conjunto residencial.</p>
        </div>
        <?php if (!$esCelador): ?>
        <button onclick="toggleModal('modalTorre'); actualizarPreviewTorre()"
                class="border border-slate-200 text-slate-700 hover:bg-slate-50 px-4 py-2.5 rounded-xl text-sm font-medium transition flex items-center gap-2">
            <i class="fa-solid fa-building-circle-arrow-right"></i> Nueva torre
        </button>
        <?php endif; ?>
    </div>

    <?php include_once __DIR__ . '/../layouts/_alert.php'; ?>

    <?php if ($esCelador): ?>
    <!-- Buscador celador -->
    <div class="mb-6 relative">
        <div class="relative">
            <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
            <label for="buscadorTorres" class="sr-only">Buscar por torre, apartamento o nombre</label>
            <input type="text" id="buscadorTorres"
                   placeholder="Buscar por torre, apartamento o nombre del titular..."
                   autocomplete="off"
                   aria-label="Buscar por torre, apartamento o nombre"
                   class="w-full pl-10 pr-4 py-3 border border-slate-200 rounded-2xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 bg-white shadow-sm">
        </div>
        <div id="buscadorTorresResultados"
             class="hidden absolute left-0 right-0 mt-2 bg-white rounded-2xl shadow-xl border border-slate-100 z-30 max-h-80 overflow-y-auto"></div>
    </div>
    <?php endif; ?>

    <!-- Tarjetas de torres -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
    <?php foreach ($torres as $torre):
        $ocupados = count(array_filter($torre['apartamentos'], fn($a) => !empty($a['usuario_id'])));
    ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5 flex items-center justify-between hover:border-primary/40 hover:shadow-md transition group">
        <button onclick="toggleModal('modalTorre_<?= $torre['id'] ?>')"
                class="flex items-center gap-3 flex-1 text-left">
            <div class="w-10 h-10 rounded-xl bg-primary/10 flex items-center justify-center group-hover:bg-primary/20 transition">
                <i class="fa-solid fa-building text-primary"></i>
            </div>
            <div>
                <p class="font-bold text-dark"><?= htmlspecialchars($torre['nombre']) ?></p>
                <p class="text-xs text-slate-400"><?= $torre['pisos'] ?> piso(s) · <?= $ocupados ?> ocupados / <?= count($torre['apartamentos']) ?> unidades</p>
            </div>
        </button>
        <div class="flex items-center gap-2 flex-shrink-0">
            <?php if (!$esCelador): ?>
            <button onclick="abrirEditarTorre(<?= $torre['id'] ?>, '<?= htmlspecialchars(addslashes($torre['nombre'])) ?>', <?= $torre['pisos'] ?>)"
                    class="p-1.5 rounded-lg text-slate-400 hover:text-primary hover:bg-primary/10 transition" title="Editar torre">
                <i class="fa-solid fa-pen-to-square"></i>
            </button>
            <?php endif; ?>
            <span class="bg-primary/10 text-primary text-sm font-bold px-3 py-1.5 rounded-full">
                <?= count($torre['apartamentos']) ?>
            </span>
        </div>
    </div>
    <?php endforeach; ?>
    </div>

    <?php if (empty($torres)): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-12 text-center">
        <i class="fa-solid fa-building text-slate-200 text-6xl mb-4"></i>
        <p class="text-slate-500 font-medium">No hay torres registradas.</p>
        <button onclick="toggleModal('modalTorre')" class="mt-4 text-primary hover:underline text-sm">
            Crear la primera torre →
        </button>
    </div>
    <?php endif; ?>
</main>

<!-- ─── Modal Nueva Torre ──────────────────────────────────────────── -->
<div id="modalTorre" class="modal-backdrop fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark">Nueva torre</h3>
            <button onclick="toggleModal('modalTorre')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form method="POST" class="space-y-4">
            <input type="hidden" name="action" value="crear_torre">
            <?= Auth::campoCsrf() ?>
            <div>
                <label for="torre-nombre" class="block text-sm font-medium text-slate-700 mb-1.5">Nombre de la torre *</label>
                <input type="text" name="nombre" id="torre-nombre" required placeholder="Ej: Torre A"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <div>
                <label for="torre-pisos" class="block text-sm font-medium text-slate-700 mb-1.5">Número de pisos</label>
                <input type="number" name="pisos" id="torre-pisos" min="1" max="50" value="5" oninput="actualizarPreviewTorre()"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <div>
                <label for="torre-aptos-piso" class="block text-sm font-medium text-slate-700 mb-1.5">Apartamentos por piso</label>
                <input type="number" name="aptos_por_piso" id="torre-aptos-piso" min="0" max="20" value="4" oninput="actualizarPreviewTorre()"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <p class="text-xs text-slate-400 mt-1">Pon 0 si prefieres crear los apartamentos manualmente.</p>
            </div>
            <div id="torre-preview" class="bg-slate-50 rounded-xl p-3 text-xs text-slate-500 space-y-0.5"></div>
            <div class="flex gap-3">
                <button type="button" onclick="toggleModal('modalTorre')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm">Cancelar</button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white text-sm font-semibold hover:bg-blue-500 transition">Crear</button>
            </div>
        </form>
    </div>
</div>

<!-- ─── Modales de mapa por torre ─────────────────────────────────── -->
<?php foreach ($torres as $torre): ?>
<div id="modalTorre_<?= $torre['id'] ?>" class="modal-backdrop fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-3xl p-6 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between mb-5">
            <div>
                <h3 class="font-bold text-dark text-lg">
                    <i class="fa-solid fa-building text-primary mr-2"></i><?= htmlspecialchars($torre['nombre']) ?>
                    <span class="ml-2 bg-primary/10 text-primary text-sm font-bold px-2.5 py-1 rounded-full"><?= count($torre['apartamentos']) ?></span>
                </h3>
                <p class="text-xs text-slate-400"><?= $torre['pisos'] ?> piso(s) · Clic en un apartamento para ver detalles</p>
            </div>
            <button onclick="toggleModal('modalTorre_<?= $torre['id'] ?>')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>

        <!-- Leyenda -->
        <div class="flex gap-3 mb-4 flex-wrap">
            <span class="flex items-center gap-1.5 text-xs text-slate-500">
                <span class="w-3 h-3 rounded bg-primary/20 border border-primary/40 inline-block"></span> Ocupado
            </span>
            <span class="flex items-center gap-1.5 text-xs text-slate-500">
                <span class="w-3 h-3 rounded bg-slate-100 border border-slate-300 inline-block"></span> Vacío
            </span>
            <span class="flex items-center gap-1.5 text-xs text-slate-500">
                <i class="fa-solid fa-square-parking text-primary text-[10px]"></i> Con parqueadero
            </span>
        </div>

        <div class="grid grid-cols-3 sm:grid-cols-5 lg:grid-cols-7 xl:grid-cols-8 gap-2">
            <?php foreach ($torre['apartamentos'] as $a):
                $tieneResidente = !empty($a['usuario_id']);
                $tieneParqueo   = !empty($a['tipo_parqueadero']) && $a['tipo_parqueadero'] !== 'ninguno';
                $bg = $tieneResidente
                    ? 'bg-primary/10 border-primary/30 hover:bg-primary/20'
                    : 'bg-slate-50 border-slate-200 hover:bg-slate-100';
            ?>
            <div class="<?= $bg ?> border rounded-xl p-3 text-center cursor-pointer transition group"
                 role="button" tabindex="0"
                 onclick="abrirDetalle(<?= $a['id'] ?>)"
                 onkeydown="if(event.key==='Enter'||event.key===' ')abrirDetalle(<?= $a['id'] ?>)">
                <p class="font-bold text-dark text-sm leading-tight"><?= htmlspecialchars($a['numero']) ?></p>
                <?php if ($tieneResidente): ?>
                <p class="text-primary text-[10px] truncate mt-0.5" title="<?= htmlspecialchars($a['nombre'] . ' ' . $a['apellido']) ?>">
                    <?= htmlspecialchars($a['nombre']) ?>
                </p>
                <?php else: ?>
                <p class="text-slate-400 text-[10px] mt-0.5">Vacío</p>
                <?php endif; ?>
                <?php if ($tieneParqueo): ?>
                <i class="fa-solid fa-square-parking text-primary text-[9px] mt-0.5 block"></i>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <?php if (empty($torre['apartamentos'])): ?>
            <div class="col-span-full text-center py-6 text-slate-400 text-sm">
                <i class="fa-solid fa-door-open text-2xl mb-1 block"></i>Sin apartamentos registrados.
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endforeach; ?>

<!-- ─── Modal Detalle de Apartamento ──────────────────────────────── -->
<div id="modalDetalle" class="fixed inset-0 bg-black/50 z-[60] hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-y-auto">

        <!-- Cabecera -->
        <div class="flex items-center justify-between px-6 py-5 border-b border-slate-100 sticky top-0 bg-white rounded-t-2xl z-10">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-primary/10 flex items-center justify-center">
                    <i class="fa-solid fa-door-open text-primary"></i>
                </div>
                <div>
                    <h3 class="font-bold text-dark text-lg leading-none" id="det-titulo">Apartamento</h3>
                    <p class="text-xs text-slate-400 mt-0.5" id="det-subtitulo"></p>
                </div>
            </div>
            <button onclick="document.getElementById('modalDetalle').classList.add('hidden')"
                    class="text-slate-400 hover:text-slate-600 p-1">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>

        <div class="px-6 py-5 space-y-5">

            <!-- Titular -->
            <div>
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                    <i class="fa-solid fa-user text-slate-300"></i> Titular
                </p>
                <div id="det-titular-bloque"></div>
            </div>

            <!-- Vehículo y Parqueadero -->
            <div>
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                    <i class="fa-solid fa-car text-slate-300"></i> Vehículo y Parqueadero
                </p>
                <div id="det-parqueadero-bloque"></div>
            </div>

            <!-- Residentes del hogar -->
            <div>
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                    <i class="fa-solid fa-users text-slate-300"></i> Residentes del hogar
                    <span id="det-residentes-count" class="bg-slate-100 text-slate-500 text-[10px] font-bold px-1.5 py-0.5 rounded-full"></span>
                </p>
                <div id="det-residentes-bloque"></div>
            </div>

            <!-- Facturas recientes -->
            <div>
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                    <i class="fa-solid fa-file-invoice-dollar text-slate-300"></i> Facturas recientes
                </p>
                <div id="det-facturas-bloque"></div>
            </div>

            <?php if (!$esCelador): ?>
            <!-- Eliminar apartamento (solo administrador). El servidor es quien decide si se
                 puede; aquí solo se adelanta el motivo para no mandar un intento inútil. -->
            <form method="POST" class="pt-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3"
                  onsubmit="return confirm('¿Eliminar este apartamento? Esta acción no se puede deshacer.')">
                <input type="hidden" name="action" value="eliminar_apto">
                <input type="hidden" name="apartamento_id" id="det-eliminar-id">
                <?= Auth::campoCsrf() ?>
                <p id="det-eliminar-motivo" class="text-xs text-slate-400 flex-1 min-w-[12rem]"></p>
                <button type="submit" id="det-eliminar-btn"
                        class="px-4 py-2 rounded-xl border border-red-200 text-red-600 text-sm font-medium hover:bg-red-50 transition disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:bg-transparent">
                    <i class="fa-solid fa-trash mr-1.5"></i>Eliminar apartamento
                </button>
            </form>
            <?php endif; ?>

        </div>
    </div>
</div>

<!-- ─── Modal Editar Torre ─────────────────────────────────────────── -->
<div id="modalEditarTorre" class="modal-backdrop fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark">Editar torre</h3>
            <button onclick="toggleModal('modalEditarTorre')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form method="POST" class="space-y-4">
            <input type="hidden" name="action"   value="editar_torre">
            <input type="hidden" name="torre_id" id="editTorreId">
            <?= Auth::campoCsrf() ?>
            <div>
                <label for="editTorreNombre" class="block text-sm font-medium text-slate-700 mb-1.5">Nombre de la torre *</label>
                <input type="text" name="nombre" id="editTorreNombre" required
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <div>
                <label for="editTorrePisos" class="block text-sm font-medium text-slate-700 mb-1.5">Número de pisos</label>
                <input type="number" name="pisos" id="editTorrePisos" min="1" max="50" oninput="actualizarPreviewEditarTorre()"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <div>
                <label for="editTorreAptosPiso" class="block text-sm font-medium text-slate-700 mb-1.5">Apartamentos por piso</label>
                <input type="number" name="aptos_por_piso" id="editTorreAptosPiso" min="0" max="20" value="0" oninput="actualizarPreviewEditarTorre()"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <p class="text-xs text-slate-400 mt-1">Solo se crearán los apartamentos que no existan aún. Pon 0 para no agregar ninguno.</p>
            </div>
            <div id="torre-edit-preview" class="bg-slate-50 rounded-xl p-3 text-xs text-slate-500 space-y-0.5"></div>
            <div class="flex gap-3">
                <button type="button" onclick="toggleModal('modalEditarTorre')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm">Cancelar</button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white text-sm font-semibold hover:bg-blue-500 transition">
                    <i class="fa-solid fa-floppy-disk mr-1"></i>Guardar
                </button>
            </div>
        </form>

        <!-- Eliminar la torre con todos sus apartamentos: solo si ninguno tiene titular,
             facturas, solicitudes ni residentes (lo decide eliminarTorre() en el servidor). -->
        <form method="POST" class="mt-5 pt-4 border-t border-slate-100"
              onsubmit="return confirm('¿Eliminar esta torre y TODOS sus apartamentos? Esta acción no se puede deshacer.')">
            <input type="hidden" name="action"   value="eliminar_torre">
            <input type="hidden" name="torre_id" id="elimTorreId">
            <?= Auth::campoCsrf() ?>
            <button type="submit"
                    class="w-full py-2.5 rounded-xl border border-red-200 text-red-600 text-sm font-medium hover:bg-red-50 transition">
                <i class="fa-solid fa-trash mr-1.5"></i>Eliminar torre y sus apartamentos
            </button>
            <p class="text-xs text-slate-400 mt-2">Solo se elimina si ningún apartamento tiene titular, facturas, solicitudes ni residentes.</p>
        </form>
    </div>
</div>

<script>
const aptoData = <?= json_encode($aptoDataJS, JSON_UNESCAPED_UNICODE) ?>;

const parqueoLabel = {
    ninguno: null,
    carro:   { texto: 'Solo carro',    clase: 'bg-blue-50 text-blue-600',   icon: 'fa-car' },
    moto:    { texto: 'Solo moto',     clase: 'bg-green-50 text-green-700', icon: 'fa-motorcycle' },
    ambos:   { texto: 'Carro y moto',  clase: 'bg-indigo-50 text-indigo-600', icon: 'fa-square-parking' },
};

const estadoBadge = {
    pagado:   'bg-green-100 text-green-700',
    pendiente:'bg-yellow-100 text-yellow-700',
    mora:     'bg-red-100 text-red-700',
};

function abrirDetalle(id) {
    const d = aptoData[id];
    if (!d) return;

    // Cabecera
    setTxt('det-titulo',    d.torre + ' – Apto ' + d.numero);
    setTxt('det-subtitulo', d.area ? d.area + ' m²' : '');

    // Eliminar: solo una unidad vacía. El servidor lo revalida (bloqueosApartamento()).
    const elimBtn = document.getElementById('det-eliminar-btn');
    if (elimBtn) {
        const motivo = d.titular ? 'tiene un titular asignado'
                     : d.residentes.length ? 'tiene residentes del hogar registrados'
                     : d.facturas.length ? 'tiene facturas'
                     : '';
        setVal('det-eliminar-id', id);
        elimBtn.disabled = motivo !== '';
        setTxt('det-eliminar-motivo', motivo
            ? 'No se puede eliminar: ' + motivo + '.'
            : 'Unidad vacía: se puede eliminar.');
    }

    // ── Titular ──────────────────────────────────────────────────────
    const titBloque = document.getElementById('det-titular-bloque');
    const vehiculoLabel = {
        ninguno: null,
        carro:   { texto: 'Carro',        icon: 'fa-car',        clase: 'bg-blue-50 text-blue-600' },
        moto:    { texto: 'Moto',          icon: 'fa-motorcycle', clase: 'bg-indigo-50 text-indigo-600' },
        ambos:   { texto: 'Carro y moto',  icon: 'fa-car-side',   clase: 'bg-purple-50 text-purple-600' },
    };
    if (d.titular) {
        const initials  = d.titular.nombre.split(' ').map(w => w[0]).slice(0,2).join('').toUpperCase();
        const vInfo     = vehiculoLabel[d.titular.tipo_vehiculo] ?? null;
        const vBadge    = vInfo
            ? `<span class="${vInfo.clase} text-[10px] font-semibold px-2 py-0.5 rounded-full inline-flex items-center gap-1 ml-1">
                   <i class="fa-solid ${vInfo.icon}"></i> ${vInfo.texto}
               </span>`
            : `<span class="text-[10px] text-slate-400 ml-1">Sin vehículo</span>`;
        titBloque.innerHTML = `
            <div class="bg-slate-50 rounded-xl p-4">
                <div class="flex items-center gap-3 mb-2">
                    <div class="w-10 h-10 rounded-full bg-primary/20 flex items-center justify-center text-primary font-bold text-sm flex-shrink-0">
                        ${initials}
                    </div>
                    <div class="min-w-0">
                        <p class="font-semibold text-dark text-sm">${escHtml(d.titular.nombre)}</p>
                        <p class="text-xs text-slate-500 truncate">${escHtml(d.titular.email)}</p>
                        <div class="flex flex-wrap gap-x-3 mt-0.5">
                            ${d.titular.telefono ? `<span class="text-xs text-slate-400"><i class="fa-solid fa-phone mr-1"></i>${escHtml(d.titular.telefono)}</span>` : ''}
                            ${d.titular.documento ? `<span class="text-xs text-slate-400"><i class="fa-solid fa-id-card mr-1"></i>${escHtml(d.titular.documento)}</span>` : ''}
                        </div>
                    </div>
                </div>
                <div class="flex items-center gap-1 border-t border-slate-200 pt-2 mt-1 flex-wrap">
                    <span class="text-[10px] text-slate-400 font-medium uppercase tracking-wide">Vehículo:</span>
                    ${vBadge}
                    ${d.titular.placa ? `<span class="bg-slate-100 text-slate-600 text-[10px] font-mono font-semibold px-2 py-0.5 rounded-full"><i class="fa-solid fa-hashtag mr-0.5 text-[8px]"></i>${escHtml(d.titular.placa)}</span>` : ''}
                </div>
                ${d.titular.tipo_vehiculo !== 'ninguno' && !d.titular.placa ? `
                <div class="mt-2 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2 flex items-center gap-2">
                    <i class="fa-solid fa-triangle-exclamation text-amber-500 text-xs"></i>
                    <p class="text-xs text-amber-700 font-medium">Sin placa registrada</p>
                </div>` : ''}
            </div>`;
    } else {
        titBloque.innerHTML = `<p class="text-sm text-slate-400 italic bg-slate-50 rounded-xl px-4 py-3">Sin titular asignado</p>`;
    }

    // ── Vehículo y Parqueadero ───────────────────────────────────────
    const parqBloque = document.getElementById('det-parqueadero-bloque');
    const tipoIcono  = { carro: 'fa-car', moto: 'fa-motorcycle' };
    const tipoColor  = { carro: 'bg-blue-50 text-blue-600', moto: 'bg-indigo-50 text-indigo-600' };

    if (d.spots_asignados && d.spots_asignados.length > 0) {
        const spots = d.spots_asignados.map(s => `
            <span class="${tipoColor[s.tipo] ?? 'bg-slate-100 text-slate-600'} text-xs font-semibold px-3 py-1.5 rounded-full inline-flex items-center gap-1.5">
                <i class="fa-solid ${tipoIcono[s.tipo] ?? 'fa-square-parking'}"></i>
                ${escHtml(s.zona)} #${escHtml(s.numero)}
            </span>`).join('');
        parqBloque.innerHTML = `<div class="flex flex-wrap gap-2">${spots}</div>`;
    } else if (d.titular) {
        parqBloque.innerHTML = `<span class="text-xs text-slate-400 italic bg-slate-50 rounded-lg px-3 py-2 inline-block">Sin parqueadero asignado</span>`;
    } else {
        parqBloque.innerHTML = `<span class="text-xs text-slate-300 italic">—</span>`;
    }

    // ── Residentes del hogar ─────────────────────────────────────────
    const resBloque = document.getElementById('det-residentes-bloque');
    const resCnt    = document.getElementById('det-residentes-count');
    if (resCnt) resCnt.textContent = d.residentes.length ? `${d.residentes.length}` : '';

    resBloque.innerHTML = htmlResidentesHogar(d.residentes, !!d.titular);   // assets/js/common.js

    // ── Facturas recientes ───────────────────────────────────────────
    const facBloque = document.getElementById('det-facturas-bloque');
    if (d.facturas.length === 0) {
        facBloque.innerHTML = `<p class="text-sm text-slate-400 italic bg-slate-50 rounded-xl px-4 py-3">Sin facturas registradas</p>`;
    } else {
        const filas = d.facturas.map(f => {
            const badge   = estadoBadge[f.estado] ?? 'bg-slate-100 text-slate-600';
            const periodo = new Date(f.periodo + 'T12:00:00').toLocaleDateString('es-CO', { month: 'short', year: 'numeric' });
            const mora    = parseFloat(f.mora_acumulada || 0);
            return `
                <tr class="border-b border-slate-50 last:border-0">
                    <td class="py-2.5 pr-3 text-xs text-slate-600 max-w-[140px] truncate">${escHtml(f.concepto)}</td>
                    <td class="py-2.5 pr-3 text-xs text-slate-500 whitespace-nowrap">${periodo}</td>
                    <td class="py-2.5 pr-3 text-xs font-semibold text-dark whitespace-nowrap text-right">${fmt(f.total)}</td>
                    <td class="py-2.5 pr-3 text-xs text-right ${mora > 0 ? 'text-red-500 font-medium' : 'text-slate-300'} whitespace-nowrap">${mora > 0 ? fmt(mora) : '—'}</td>
                    <td class="py-2.5 text-right">
                        <span class="${badge} text-[10px] font-semibold px-2 py-0.5 rounded-full capitalize whitespace-nowrap">${f.estado}</span>
                    </td>
                </tr>`;
        }).join('');
        facBloque.innerHTML = `
            <div class="bg-slate-50 rounded-xl overflow-hidden">
                <table class="w-full text-left">
                    <thead>
                        <tr class="text-[10px] uppercase tracking-wide text-slate-400 border-b border-slate-200">
                            <th class="px-4 pt-2.5 pb-1.5 font-medium">Concepto</th>
                            <th class="pt-2.5 pb-1.5 pr-3 font-medium">Período</th>
                            <th class="pt-2.5 pb-1.5 pr-3 font-medium text-right">Total</th>
                            <th class="pt-2.5 pb-1.5 pr-3 font-medium text-right">Mora</th>
                            <th class="pt-2.5 pb-1.5 font-medium text-right pr-4">Estado</th>
                        </tr>
                    </thead>
                    <tbody class="px-4">${filas}</tbody>
                </table>
                <div class="px-4 pb-2.5"></div>
            </div>`;
        // Indenta las celdas de la tabla con padding izquierdo en la primera columna
        facBloque.querySelectorAll('tbody td:first-child').forEach(td => td.classList.add('pl-4'));
    }

    document.getElementById('modalDetalle')?.classList.remove('hidden');
}

function abrirEditarTorre(id, nombre, pisos) {
    const el = document.getElementById('editTorreId');
    if (!el) return;
    el.value = id;
    setVal('elimTorreId',        id);
    setVal('editTorreNombre',    nombre);
    setVal('editTorrePisos',     pisos);
    setVal('editTorreAptosPiso', 0);
    const editPrev = document.getElementById('torre-edit-preview');
    if (editPrev) editPrev.innerHTML = '';
    toggleModal('modalEditarTorre');
}

function actualizarPreviewEditarTorre() {
    const pisos   = parseInt(document.getElementById('editTorrePisos')?.value ?? '0') || 0;
    const porPiso = parseInt(document.getElementById('editTorreAptosPiso')?.value ?? '0') || 0;
    const preview = document.getElementById('torre-edit-preview');
    if (porPiso === 0 || pisos === 0) { if (preview) preview.innerHTML = ''; return; }
    const total = pisos * porPiso;
    let html = `<p class="font-medium text-slate-600">Se agregarán hasta <strong>${total}</strong> apartamento(s) nuevos:</p>`;
    for (let p = 1; p <= Math.min(pisos, 3); p++) {
        const aptos = Array.from({length: porPiso}, (_, i) =>
            `<span class="inline-block bg-white border border-slate-200 rounded px-1.5 py-0.5 mr-1 mb-1">${p}0${i+1}</span>`
        ).join('');
        html += `<div><span class="font-medium">Piso ${p}:</span> ${aptos}</div>`;
    }
    if (pisos > 3) html += `<p class="text-slate-400 italic">… hasta piso ${pisos}</p>`;
    preview.innerHTML = html;
}


function actualizarPreviewTorre() {
    const pisos   = parseInt(document.getElementById('torre-pisos')?.value ?? '0') || 0;
    const porPiso = parseInt(document.getElementById('torre-aptos-piso')?.value ?? '0') || 0;
    const preview = document.getElementById('torre-preview');
    if (porPiso === 0 || pisos === 0) { if (preview) preview.innerHTML = ''; return; }
    const total = pisos * porPiso;
    let html = `<p class="font-medium text-slate-600">Se crearán <strong>${total}</strong> apartamento(s):</p>`;
    for (let p = 1; p <= Math.min(pisos, 3); p++) {
        const aptos = Array.from({length: porPiso}, (_, i) =>
            `<span class="inline-block bg-white border border-slate-200 rounded px-1.5 py-0.5 mr-1 mb-1">${p}0${i+1}</span>`
        ).join('');
        html += `<div><span class="font-medium">Piso ${p}:</span> ${aptos}</div>`;
    }
    if (pisos > 3) html += `<p class="text-slate-400 italic">… hasta piso ${pisos}</p>`;
    preview.innerHTML = html;
}

document.addEventListener('DOMContentLoaded', actualizarPreviewTorre);

// Cierra modalDetalle al pulsar fuera del contenido
document.addEventListener('click', e => {
    if (e.target.id === 'modalDetalle') e.target.classList.add('hidden');
});

// ── Buscador celador (Torres) ─────────────────────────────────────────────
(function () {
    const inp = document.getElementById('buscadorTorres');
    const box = document.getElementById('buscadorTorresResultados');
    if (!inp || !box) return;

    inp.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        if (!q) { box.innerHTML = ''; box.classList.add('hidden'); return; }

        const hits = [];
        for (const [id, a] of Object.entries(aptoData)) {
            const nombre = (a.titular?.nombre ?? '').toLowerCase();
            const torre  = (a.torre  ?? '').toLowerCase();
            const num    = (a.numero ?? '').toLowerCase();
            if (torre.includes(q) || num.includes(q) || nombre.includes(q)) {
                hits.push({id, ...a});
                if (hits.length >= 12) break;
            }
        }

        if (!hits.length) {
            box.innerHTML = '<p class="text-sm text-slate-400 text-center py-5">Sin resultados</p>';
        } else {
            box.innerHTML = hits.map(a => {
                const titNombre = a.titular ? escHtml(a.titular.nombre) : '<span class="text-slate-400">Sin titular</span>';
                const placa = a.titular?.placa ? `<span class="text-[10px] font-mono bg-slate-100 px-1.5 py-0.5 rounded-full ml-1">${escHtml(a.titular.placa)}</span>` : '';
                return `
                <button onclick="abrirDetalle(${a.id}); document.getElementById('buscadorTorresResultados').classList.add('hidden')"
                        class="w-full text-left flex items-center gap-3 px-4 py-3 hover:bg-slate-50 border-b border-slate-50 last:border-0 transition">
                    <div class="w-8 h-8 rounded-lg bg-primary/10 flex items-center justify-center flex-shrink-0">
                        <i class="fa-solid fa-door-open text-primary text-xs"></i>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-dark leading-tight">${escHtml(a.torre)} – Apto ${escHtml(a.numero)}</p>
                        <p class="text-xs text-slate-500 truncate">${titNombre}${placa}</p>
                    </div>
                </button>`;
            }).join('');
        }
        box.classList.remove('hidden');
    });

    document.addEventListener('click', e => {
        if (!inp.contains(e.target) && !box.contains(e.target)) box.classList.add('hidden');
    });
})();
</script>

</div></body></html>
