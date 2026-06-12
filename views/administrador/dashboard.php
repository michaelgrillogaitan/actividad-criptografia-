<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/FacturaModel.php';
require_once __DIR__ . '/../../models/TicketModel.php';
require_once __DIR__ . '/../../models/UsuarioModel.php';

Auth::requerir('administrador');


$fm     = new FacturaModel();
$tm     = new TicketModel();
$um     = new UsuarioModel();

$resumen   = $fm->getResumenGlobal();
$mapaData  = $fm->getMapaTorres();
$morosidad = $fm->getMonitorMorosidad();
$tickets   = $tm->getTodos(['estado' => 'abierto']);
$usuarios  = $um->getTodos();

$stats  = ['pagado' => 0, 'pendiente' => 0, 'mora' => 0];
$montos = ['pagado' => 0, 'pendiente' => 0, 'mora' => 0];
foreach ($resumen as $r) {
    $stats[$r['estado']]  = $r['total'];
    $montos[$r['estado']] = $r['monto_total'];
}

// Agrupar apartamentos por torre para el mapa
$torres = [];
foreach ($mapaData as $row) {
    $tid = $row['torre_id'];
    if (!isset($torres[$tid])) {
        $torres[$tid] = ['nombre' => $row['torre'], 'apartamentos' => []];
    }
    $torres[$tid]['apartamentos'][] = $row;
}

// Datos adicionales para el modal de detalle
$db = Database::getConnection();

// Residentes del hogar por apartamento
$residentesMap = [];
try {
    $rows = $db->query(
        "SELECT apartamento_id, nombre, apellido, documento_identidad, telefono
         FROM residentes_hogar WHERE activo = 1 ORDER BY apartamento_id, nombre"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) { $residentesMap[$r['apartamento_id']][] = $r; }
} catch (PDOException) {}

// Facturas recientes por apartamento (máx 5)
$facturasMap = [];
try {
    $rows = $db->query(
        "SELECT f.apartamento_id, f.periodo, f.total, f.mora_acumulada, f.estado,
                cc.nombre AS concepto
         FROM facturas f
         JOIN conceptos_cobro cc ON cc.id = f.concepto_id
         WHERE f.status_archivado = 0
         ORDER BY f.apartamento_id, f.periodo DESC, f.id DESC"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $f) {
        $aid = $f['apartamento_id'];
        if (count($facturasMap[$aid] ?? []) < 5) $facturasMap[$aid][] = $f;
    }
} catch (PDOException) {}

// Parqueaderos asignados por usuario
$parqMap = [];
try {
    $rows = $db->query(
        "SELECT ap.usuario_id, p.numero, z.nombre AS zona, z.tipo
         FROM asignaciones_parqueadero ap
         JOIN parqueaderos p ON p.id = ap.parqueadero_id
         JOIN zonas_parqueadero z ON z.id = p.zona_id
         WHERE ap.fecha_fin IS NULL AND p.activo = 1 AND z.activo = 1"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) { $parqMap[$r['usuario_id']][] = $r; }
} catch (PDOException) {}

$pageTitle = 'Panel Administrador – Kabash Retail';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <div class="mb-8">
        <h1 class="text-2xl font-bold text-dark">Panel de Administración</h1>
        <p class="text-slate-500">Monitor global del conjunto residencial</p>
    </div>

    <!-- KPIs -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
        <div class="bg-white rounded-2xl p-5 shadow-sm border border-slate-100">
            <div class="flex items-center justify-between mb-3">
                <p class="text-slate-500 text-sm">Total usuarios</p>
                <div class="w-9 h-9 rounded-xl bg-primary/10 flex items-center justify-center">
                    <i class="fa-solid fa-users text-primary text-sm"></i>
                </div>
            </div>
            <p class="text-3xl font-bold text-dark"><?= count($usuarios) ?></p>
        </div>
        <div class="bg-white rounded-2xl p-5 shadow-sm border border-slate-100">
            <div class="flex items-center justify-between mb-3">
                <p class="text-slate-500 text-sm">Pagados</p>
                <div class="w-9 h-9 rounded-xl bg-success/10 flex items-center justify-center">
                    <i class="fa-solid fa-circle-check text-success text-sm"></i>
                </div>
            </div>
            <p class="text-3xl font-bold text-success"><?= $stats['pagado'] ?></p>
            <p class="text-xs text-slate-400 mt-1">$<?= number_format($montos['pagado'], 0, ',', '.') ?></p>
        </div>
        <div class="bg-white rounded-2xl p-5 shadow-sm border border-slate-100">
            <div class="flex items-center justify-between mb-3">
                <p class="text-slate-500 text-sm">Pendientes</p>
                <div class="w-9 h-9 rounded-xl bg-warning/10 flex items-center justify-center">
                    <i class="fa-solid fa-clock text-warning text-sm"></i>
                </div>
            </div>
            <p class="text-3xl font-bold text-warning"><?= $stats['pendiente'] ?></p>
            <p class="text-xs text-slate-400 mt-1">$<?= number_format($montos['pendiente'], 0, ',', '.') ?></p>
        </div>
        <div class="bg-white rounded-2xl p-5 shadow-sm border border-slate-100">
            <div class="flex items-center justify-between mb-3">
                <p class="text-slate-500 text-sm">En mora</p>
                <div class="w-9 h-9 rounded-xl bg-danger/10 flex items-center justify-center">
                    <i class="fa-solid fa-triangle-exclamation text-danger text-sm"></i>
                </div>
            </div>
            <p class="text-3xl font-bold text-danger"><?= $stats['mora'] ?></p>
            <p class="text-xs text-slate-400 mt-1">$<?= number_format($montos['mora'], 0, ',', '.') ?></p>
        </div>
    </div>

    <!-- Botones emergentes -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
        <button onclick="toggleModal('modalMapaTorres')"
                class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5 flex items-center justify-between hover:border-primary/40 hover:shadow-md transition text-left w-full group">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-primary/10 flex items-center justify-center group-hover:bg-primary/20 transition">
                    <i class="fa-solid fa-building text-primary"></i>
                </div>
                <div>
                    <p class="font-bold text-dark">Mapa de Torres</p>
                    <p class="text-xs text-slate-400">Estado de apartamentos</p>
                </div>
            </div>
            <span class="bg-primary/10 text-primary text-sm font-bold px-3 py-1.5 rounded-full">
                <?= count($mapaData) ?>
            </span>
        </button>

        <button onclick="toggleModal('modalTickets')"
                class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5 flex items-center justify-between hover:border-warning/40 hover:shadow-md transition text-left w-full group">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-warning/10 flex items-center justify-center group-hover:bg-warning/20 transition">
                    <i class="fa-solid fa-ticket text-warning"></i>
                </div>
                <div>
                    <p class="font-bold text-dark">Solicitudes abiertas</p>
                    <p class="text-xs text-slate-400">Reportes pendientes</p>
                </div>
            </div>
            <span class="bg-warning/15 text-warning text-sm font-bold px-3 py-1.5 rounded-full">
                <?= count($tickets) ?>
            </span>
        </button>
    </div>

    <!-- Botón Monitor de morosidad -->
    <div class="mt-4">
        <button onclick="toggleModal('modalMorosidad')"
                class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5 flex items-center justify-between hover:border-danger/40 hover:shadow-md transition text-left w-full group">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-danger/10 flex items-center justify-center group-hover:bg-danger/20 transition">
                    <i class="fa-solid fa-chart-line text-danger"></i>
                </div>
                <div>
                    <p class="font-bold text-dark">Monitor de morosidad</p>
                    <p class="text-xs text-slate-400">Residentes con deudas activas</p>
                </div>
            </div>
            <span class="bg-danger/10 text-danger text-sm font-bold px-3 py-1.5 rounded-full">
                <?= count($morosidad) ?>
            </span>
        </button>
    </div>
</main>

<!-- Modal Mapa de Torres -->
<div id="modalMapaTorres" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-3xl p-6 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">
                <i class="fa-solid fa-building text-primary mr-2"></i>Mapa de Torres
                <span class="ml-2 bg-primary/10 text-primary text-sm font-bold px-2.5 py-1 rounded-full"><?= count($mapaData) ?></span>
            </h3>
            <button onclick="toggleModal('modalMapaTorres')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>

        <?php if (empty($torres)): ?>
        <div class="text-center py-10 text-slate-400">
            <i class="fa-solid fa-building text-3xl mb-2 block"></i>
            <p class="text-sm">No hay torres ni apartamentos registrados.</p>
            <a href="apartamentos.php" class="text-primary text-xs hover:underline mt-1 inline-block">Ir a Apartamentos →</a>
        </div>
        <?php else: ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
            <?php foreach ($torres as $torre): ?>
            <div>
                <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">
                    <i class="fa-solid fa-building-columns mr-1"></i>
                    <?= htmlspecialchars($torre['nombre']) ?>
                    <span class="font-normal normal-case text-slate-400">(<?= count($torre['apartamentos']) ?> aptos)</span>
                </p>
                <div class="grid grid-cols-4 gap-1.5">
                    <?php foreach ($torre['apartamentos'] as $apto):
                        $color = match($apto['estado']) {
                            'mora'         => 'semaforo-rojo',
                            'pendiente'    => 'semaforo-amarillo',
                            'pagado'       => 'semaforo-verde',
                            'sin_facturas' => 'bg-blue-200',
                            default        => 'bg-slate-200',
                        };
                    ?>
                    <div class="h-9 rounded-lg <?= $color ?> flex items-center justify-center cursor-pointer transition-transform hover:scale-110 hover:brightness-110"
                         onclick="abrirDetalleApto(<?= $apto['apartamento_id'] ?>)"
                         title="Apto <?= htmlspecialchars($apto['numero']) ?>">
                        <span class="text-[10px] font-bold text-white drop-shadow-sm leading-none">
                            <?= htmlspecialchars($apto['numero']) ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="flex flex-wrap items-center gap-4 mt-5 pt-4 border-t border-slate-100 text-xs text-slate-500">
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded semaforo-verde inline-block"></span> Pagado</span>
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded semaforo-amarillo inline-block"></span> Pendiente</span>
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded semaforo-rojo inline-block"></span> Mora</span>
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-blue-200 inline-block"></span> Sin facturas</span>
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-slate-200 inline-block"></span> Vacío</span>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Tickets abiertos -->
<div id="modalTickets" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md p-6 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">
                <i class="fa-solid fa-ticket text-warning mr-2"></i>Solicitudes abiertas
                <span class="ml-2 bg-warning/15 text-warning text-sm font-bold px-2.5 py-1 rounded-full"><?= count($tickets) ?></span>
            </h3>
            <button onclick="toggleModal('modalTickets')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <div class="space-y-3">
            <?php foreach ($tickets as $t):
                $prioColor = match($t['prioridad']) {
                    'alta'  => 'border-l-red-500',
                    'media' => 'border-l-yellow-400',
                    default => 'border-l-slate-300',
                };
            ?>
            <div class="border-l-4 <?= $prioColor ?> pl-3 py-1">
                <p class="text-sm font-medium text-dark"><?= htmlspecialchars($t['titulo']) ?></p>
                <p class="text-xs text-slate-400">
                    <?= htmlspecialchars($t['creador_nombre']) ?> ·
                    <?= date('d/m/Y', strtotime($t['creado_en'])) ?>
                </p>
            </div>
            <?php endforeach; ?>
            <?php if (empty($tickets)): ?>
            <div class="text-center py-8">
                <i class="fa-solid fa-circle-check text-success text-3xl mb-2"></i>
                <p class="text-slate-400 text-sm">Sin solicitudes abiertas</p>
            </div>
            <?php endif; ?>
        </div>
        <a href="tickets.php" class="mt-5 block text-center text-sm text-primary hover:underline border-t border-slate-100 pt-4">
            Ver todas las solicitudes →
        </a>
    </div>
</div>

<!-- Modal Monitor de morosidad -->
<div id="modalMorosidad" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-5xl p-6 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">
                <i class="fa-solid fa-chart-line text-danger mr-2"></i>Monitor de morosidad
                <span class="ml-2 bg-danger/10 text-danger text-sm font-bold px-2.5 py-1 rounded-full"><?= count($morosidad) ?></span>
            </h3>
            <div class="flex items-center gap-3">
                <a href="facturas.php" class="text-primary text-sm hover:underline">Ver todas las facturas →</a>
                <button onclick="toggleModal('modalMorosidad')" class="text-slate-400 hover:text-slate-600">
                    <i class="fa-solid fa-xmark text-xl"></i>
                </button>
            </div>
        </div>

        <?php if (empty($morosidad)): ?>
        <div class="text-center py-10 text-slate-400">
            <i class="fa-solid fa-circle-check text-success text-3xl mb-2 block"></i>
            <p class="text-sm">No hay residentes registrados aún.</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-slate-400 border-b border-slate-100 text-xs uppercase tracking-wide">
                        <th class="pb-3 font-medium">Residente</th>
                        <th class="pb-3 font-medium">Unidad</th>
                        <th class="pb-3 font-medium">Tipo</th>
                        <th class="pb-3 font-medium text-center">Mora</th>
                        <th class="pb-3 font-medium text-center">Pendiente</th>
                        <th class="pb-3 font-medium text-right">Deuda total</th>
                        <th class="pb-3 font-medium text-center">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    <?php foreach ($morosidad as $r):
                        $badge = match($r['estado_peor']) {
                            'mora'      => 'bg-red-100 text-red-700',
                            'pendiente' => 'bg-yellow-100 text-yellow-700',
                            'pagado'    => 'bg-green-100 text-green-700',
                            default     => 'bg-slate-100 text-slate-500',
                        };
                        $labelEstado = match($r['estado_peor']) {
                            'mora'      => 'En mora',
                            'pendiente' => 'Pendiente',
                            'pagado'    => 'Al día',
                            default     => 'Sin facturas',
                        };
                    ?>
                    <tr class="hover:bg-slate-50 transition">
                        <td class="py-3">
                            <div class="flex items-center gap-2">
                                <div class="w-7 h-7 rounded-full bg-primary/10 flex items-center justify-center text-primary text-xs font-bold flex-shrink-0">
                                    <?= strtoupper(substr($r['nombre'], 0, 1)) ?>
                                </div>
                                <span class="font-medium text-dark"><?= htmlspecialchars($r['nombre'] . ' ' . $r['apellido']) ?></span>
                            </div>
                        </td>
                        <td class="py-3 text-slate-500 text-xs">
                            <?php if ($r['torre']): ?>
                                <?= htmlspecialchars($r['torre'] . ' – Apto ' . $r['apartamento']) ?>
                            <?php else: ?>
                                <span class="italic text-slate-300">Sin asignar</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3">
                            <?php if ($r['tipo_relacion']): ?>
                            <span class="<?= $r['tipo_relacion'] === 'propietario' ? 'bg-indigo-100 text-indigo-700' : 'bg-cyan-100 text-cyan-700' ?> text-xs font-medium px-2 py-0.5 rounded-full capitalize">
                                <?= $r['tipo_relacion'] ?>
                            </span>
                            <?php else: ?>
                            <span class="text-slate-300 text-xs">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3 text-center">
                            <?php if ($r['facturas_mora'] > 0): ?>
                            <span class="bg-red-100 text-red-700 text-xs font-bold px-2 py-0.5 rounded-full"><?= $r['facturas_mora'] ?></span>
                            <?php else: ?>
                            <span class="text-slate-300 text-xs">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3 text-center">
                            <?php if ($r['facturas_pendiente'] > 0): ?>
                            <span class="bg-yellow-100 text-yellow-700 text-xs font-bold px-2 py-0.5 rounded-full"><?= $r['facturas_pendiente'] ?></span>
                            <?php else: ?>
                            <span class="text-slate-300 text-xs">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3 text-right font-bold <?= $r['total_deuda'] > 0 ? 'text-red-600' : 'text-slate-300' ?>">
                            <?= $r['total_deuda'] > 0 ? '$' . number_format($r['total_deuda'], 0, ',', '.') : '—' ?>
                        </td>
                        <td class="py-3 text-center">
                            <span class="<?= $badge ?> text-xs font-medium px-2.5 py-1 rounded-full"><?= $labelEstado ?></span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal detalle apartamento (se abre encima del mapa) -->
<div id="modalDetalleApto" class="fixed inset-0 bg-black/40 z-[60] hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-y-auto">
        <!-- Cabecera sticky -->
        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 sticky top-0 bg-white rounded-t-2xl z-10">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-primary/10 flex items-center justify-center">
                    <i class="fa-solid fa-door-open text-primary text-sm"></i>
                </div>
                <div>
                    <h4 class="font-bold text-dark leading-none" id="da-titulo">Apartamento</h4>
                    <span id="da-estado-badge" class="text-[10px] font-semibold px-2 py-0.5 rounded-full mt-0.5 inline-block"></span>
                </div>
            </div>
            <button onclick="document.getElementById('modalDetalleApto').classList.add('hidden')"
                    class="text-slate-400 hover:text-slate-600 p-1">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>

        <div class="px-6 py-5 space-y-5">
            <!-- Titular -->
            <div>
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                    <i class="fa-solid fa-user text-slate-300"></i> Titular
                </p>
                <div id="da-titular"></div>
            </div>
            <!-- Vehículo y Parqueadero -->
            <div>
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                    <i class="fa-solid fa-car text-slate-300"></i> Vehículo y Parqueadero
                </p>
                <div id="da-parqueadero"></div>
            </div>
            <!-- Residentes -->
            <div>
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                    <i class="fa-solid fa-users text-slate-300"></i> Residentes del hogar
                    <span id="da-res-count" class="bg-slate-100 text-slate-500 text-[10px] font-bold px-1.5 py-0.5 rounded-full"></span>
                </p>
                <div id="da-residentes"></div>
            </div>
            <!-- Facturas -->
            <div>
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                    <i class="fa-solid fa-file-invoice-dollar text-slate-300"></i> Facturas recientes
                </p>
                <div id="da-facturas"></div>
            </div>
        </div>
    </div>
</div>

<script>
const aptoMapDash = <?= json_encode(
    array_column(
        array_map(fn($a) => [
            'id'          => $a['apartamento_id'],
            'numero'      => $a['numero'],
            'torre'       => $a['torre'],
            'estado'      => $a['estado'],
            'deuda'       => (float)$a['deuda_total'],
            'titular'     => $a['residente_nombre'] ? [
                'nombre'        => $a['residente_nombre'] . ' ' . $a['residente_apellido'],
                'email'         => $a['residente_email']       ?? '',
                'telefono'      => $a['residente_telefono']    ?? '',
                'documento'     => $a['residente_documento']   ?? '',
                'dia_cobro'     => $a['residente_dia_cobro']      ?? null,
                'tipo_vehiculo' => $a['residente_tipo_vehiculo']  ?? 'ninguno',
                'placa'         => $a['residente_placa_vehiculo'] ?? null,
                'usuario_id'    => $a['residente_id']             ?? null,
            ] : null,
            'spots'       => array_values($parqMap[$a['residente_id'] ?? 0] ?? []),
            'residentes'  => array_values($residentesMap[$a['apartamento_id']] ?? []),
            'facturas'    => array_values($facturasMap[$a['apartamento_id']]   ?? []),
        ], $mapaData),
        null, 'id'
    ), JSON_UNESCAPED_UNICODE) ?>;

const estadoInfo = {
    mora:         { texto: 'En mora',      clase: 'bg-red-100 text-red-700' },
    pendiente:    { texto: 'Pendiente',    clase: 'bg-yellow-100 text-yellow-700' },
    pagado:       { texto: 'Al día',       clase: 'bg-green-100 text-green-700' },
    sin_facturas: { texto: 'Sin facturas', clase: 'bg-blue-100 text-blue-700' },
    vacio:        { texto: 'Vacío',        clase: 'bg-slate-100 text-slate-500' },
};
const vehiculoInfo = {
    carro: { texto: 'Carro',       icon: 'fa-car',        clase: 'bg-blue-50 text-blue-600' },
    moto:  { texto: 'Moto',        icon: 'fa-motorcycle', clase: 'bg-indigo-50 text-indigo-600' },
    ambos: { texto: 'Carro y moto',icon: 'fa-car-side',   clase: 'bg-purple-50 text-purple-600' },
};
const spotColor = { carro: 'bg-blue-50 text-blue-600', moto: 'bg-indigo-50 text-indigo-600' };
const spotIcon  = { carro: 'fa-car', moto: 'fa-motorcycle' };
const estadoBadge = {
    pagado:   'bg-green-100 text-green-700',
    pendiente:'bg-yellow-100 text-yellow-700',
    mora:     'bg-red-100 text-red-700',
};

function esc(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}
function fmt(n) {
    return '$' + parseFloat(n||0).toLocaleString('es-CO', {maximumFractionDigits:0});
}

function abrirDetalleApto(id) {
    const d = aptoMapDash[id];
    if (!d) return;

    document.getElementById('da-titulo').textContent = d.torre + ' – Apto ' + d.numero;
    const ei    = estadoInfo[d.estado] ?? estadoInfo.vacio;
    const badge = document.getElementById('da-estado-badge');
    badge.textContent = ei.texto;
    badge.className   = 'text-[10px] font-semibold px-2 py-0.5 rounded-full mt-0.5 inline-block ' + ei.clase;

    // ── Titular ─────────────────────────────────────────────────
    const titEl = document.getElementById('da-titular');
    if (d.titular) {
        const t        = d.titular;
        const initials = t.nombre.split(' ').map(w=>w[0]).slice(0,2).join('').toUpperCase();
        const vInfo    = vehiculoInfo[t.tipo_vehiculo] ?? null;
        const vBadge   = vInfo
            ? `<span class="${vInfo.clase} text-[10px] font-semibold px-2 py-0.5 rounded-full inline-flex items-center gap-1 ml-1">
                   <i class="fa-solid ${vInfo.icon}"></i>${vInfo.texto}
               </span>` : `<span class="text-[10px] text-slate-400 ml-1">Sin vehículo</span>`;
        titEl.innerHTML = `
            <div class="bg-slate-50 rounded-xl p-4">
                <div class="flex items-center gap-3 mb-2">
                    <div class="w-10 h-10 rounded-full bg-primary/20 flex items-center justify-center text-primary font-bold text-sm flex-shrink-0">${initials}</div>
                    <div class="min-w-0">
                        <p class="font-semibold text-dark text-sm">${esc(t.nombre)}</p>
                        ${t.email    ? `<p class="text-xs text-slate-500 truncate">${esc(t.email)}</p>` : ''}
                        <div class="flex flex-wrap gap-x-3 mt-0.5">
                            ${t.telefono  ? `<span class="text-xs text-slate-400"><i class="fa-solid fa-phone mr-1"></i>${esc(t.telefono)}</span>` : ''}
                            ${t.documento ? `<span class="text-xs text-slate-400"><i class="fa-solid fa-id-card mr-1"></i>${esc(t.documento)}</span>` : ''}
                        </div>
                    </div>
                </div>
                <div class="flex items-center gap-2 border-t border-slate-200 pt-2 flex-wrap">
                    <span class="text-[10px] text-slate-400 font-medium uppercase tracking-wide">Vehículo:</span>${vBadge}
                    ${t.placa ? `<span class="bg-slate-100 text-slate-600 text-[10px] font-mono font-semibold px-2 py-0.5 rounded-full"><i class="fa-solid fa-hashtag mr-0.5 text-[8px]"></i>${esc(t.placa)}</span>` : ''}
                    ${t.dia_cobro ? `<span class="ml-auto bg-primary/10 text-primary text-[10px] font-semibold px-2 py-0.5 rounded-full">Día ${t.dia_cobro}</span>` : ''}
                </div>
                ${t.tipo_vehiculo !== 'ninguno' && !t.placa ? `
                <div class="mt-2 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2 flex items-center gap-2">
                    <i class="fa-solid fa-triangle-exclamation text-amber-500 text-xs"></i>
                    <p class="text-xs text-amber-700 font-medium">Sin placa registrada</p>
                </div>` : ''}
            </div>`;
    } else {
        titEl.innerHTML = `<p class="text-sm text-slate-400 italic bg-slate-50 rounded-xl px-4 py-3">Sin titular asignado</p>`;
    }

    // ── Vehículo y Parqueadero ───────────────────────────────────
    const parqEl = document.getElementById('da-parqueadero');
    if (d.spots && d.spots.length > 0) {
        const badges = d.spots.map(s =>
            `<span class="${spotColor[s.tipo]||'bg-slate-100 text-slate-600'} text-xs font-semibold px-3 py-1.5 rounded-full inline-flex items-center gap-1.5">
                <i class="fa-solid ${spotIcon[s.tipo]||'fa-square-parking'}"></i>${esc(s.zona)} #${esc(s.numero)}
            </span>`
        ).join('');
        parqEl.innerHTML = `<div class="flex flex-wrap gap-2">${badges}</div>`;
    } else if (d.titular) {
        parqEl.innerHTML = `<span class="text-xs text-slate-400 italic bg-slate-50 rounded-lg px-3 py-2 inline-block">Sin parqueadero asignado</span>`;
    } else {
        parqEl.innerHTML = `<span class="text-xs text-slate-300 italic">—</span>`;
    }

    // ── Residentes del hogar ─────────────────────────────────────
    const resEl  = document.getElementById('da-residentes');
    const resCnt = document.getElementById('da-res-count');
    resCnt.textContent = d.residentes.length || '';
    if (d.residentes.length === 0) {
        resEl.innerHTML = d.titular
            ? `<div class="bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 flex items-start gap-3">
                   <i class="fa-solid fa-triangle-exclamation text-amber-500 mt-0.5"></i>
                   <div>
                       <p class="text-sm font-semibold text-amber-700">Sin residentes registrados</p>
                       <p class="text-xs text-amber-600 mt-0.5">El titular aún no ha registrado ningún habitante del hogar.</p>
                   </div>
               </div>`
            : `<p class="text-sm text-slate-400 italic bg-slate-50 rounded-xl px-4 py-3">Sin titular asignado.</p>`;
    } else {
        const filas = d.residentes.map(r => `
            <div class="flex items-center gap-3 py-2.5 border-b border-slate-50 last:border-0">
                <div class="w-8 h-8 rounded-full bg-primary/10 flex items-center justify-center text-primary text-xs font-bold flex-shrink-0">
                    ${(r.nombre[0]+r.apellido[0]).toUpperCase()}
                </div>
                <div class="min-w-0">
                    <p class="text-sm font-medium text-dark">${esc(r.nombre+' '+r.apellido)}</p>
                    <p class="text-xs text-slate-400">
                        <i class="fa-solid fa-id-card mr-1"></i>${esc(r.documento_identidad)}
                        ${r.telefono ? `<span class="ml-2"><i class="fa-solid fa-phone mr-1"></i>${esc(r.telefono)}</span>` : ''}
                    </p>
                </div>
            </div>`).join('');
        resEl.innerHTML = `<div class="bg-slate-50 rounded-xl px-4 divide-y divide-slate-100">${filas}</div>`;
    }

    // ── Facturas recientes ───────────────────────────────────────
    const facEl = document.getElementById('da-facturas');
    if (d.facturas.length === 0) {
        facEl.innerHTML = `<p class="text-sm text-slate-400 italic bg-slate-50 rounded-xl px-4 py-3">Sin facturas registradas.</p>`;
    } else {
        const filas = d.facturas.map(f => {
            const b   = estadoBadge[f.estado] ?? 'bg-slate-100 text-slate-600';
            const per = new Date(f.periodo+'T12:00:00').toLocaleDateString('es-CO',{month:'short',year:'numeric'});
            const mora = parseFloat(f.mora_acumulada||0);
            return `<tr class="border-b border-slate-50 last:border-0">
                <td class="py-2 pr-2 text-xs text-slate-600 max-w-[130px] truncate pl-4">${esc(f.concepto)}</td>
                <td class="py-2 pr-2 text-xs text-slate-400 whitespace-nowrap">${per}</td>
                <td class="py-2 pr-2 text-xs font-semibold text-dark text-right whitespace-nowrap">${fmt(f.total)}</td>
                <td class="py-2 pr-2 text-xs text-right whitespace-nowrap ${mora>0?'text-red-500 font-medium':'text-slate-300'}">${mora>0?fmt(mora):'—'}</td>
                <td class="py-2 pr-4 text-right">
                    <span class="${b} text-[10px] font-semibold px-2 py-0.5 rounded-full capitalize">${f.estado}</span>
                </td>
            </tr>`;
        }).join('');
        facEl.innerHTML = `
            <div class="bg-slate-50 rounded-xl overflow-hidden">
                <table class="w-full">
                    <thead><tr class="text-[10px] uppercase tracking-wide text-slate-400 border-b border-slate-200">
                        <th class="px-4 pt-2 pb-1.5 font-medium text-left">Concepto</th>
                        <th class="pt-2 pb-1.5 pr-2 font-medium text-left">Período</th>
                        <th class="pt-2 pb-1.5 pr-2 font-medium text-right">Total</th>
                        <th class="pt-2 pb-1.5 pr-2 font-medium text-right">Mora</th>
                        <th class="pt-2 pb-1.5 pr-4 font-medium text-right">Estado</th>
                    </tr></thead>
                    <tbody>${filas}</tbody>
                </table>
                <div class="pb-2"></div>
            </div>`;
    }

    // Deuda en mora destacada — limpiar banner anterior antes de insertar
    facEl.parentElement.querySelectorAll('.da-deuda-banner').forEach(el => el.remove());
    if (d.deuda > 0) {
        facEl.insertAdjacentHTML('beforebegin', `
            <div class="da-deuda-banner bg-red-50 border border-red-200 rounded-xl px-4 py-3 flex items-center justify-between -mt-2 mb-2">
                <p class="text-xs font-medium text-red-600"><i class="fa-solid fa-triangle-exclamation mr-1"></i>Saldo pendiente</p>
                <p class="text-base font-black text-red-700">${fmt(d.deuda)}</p>
            </div>`);
    }

    document.getElementById('modalDetalleApto').classList.remove('hidden');
}

function toggleModal(id) {
    document.getElementById(id).classList.toggle('hidden');
}
['modalMapaTorres','modalTickets','modalMorosidad'].forEach(id => {
    document.getElementById(id).addEventListener('click', e => {
        if (e.target === document.getElementById(id)) toggleModal(id);
    });
});
document.getElementById('modalDetalleApto').addEventListener('click', e => {
    if (e.target === document.getElementById('modalDetalleApto'))
        document.getElementById('modalDetalleApto').classList.add('hidden');
});
</script>

</div></body></html>
