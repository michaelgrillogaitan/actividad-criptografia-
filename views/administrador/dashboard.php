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

$pageTitle = 'Panel Administrador – Kabash Retail';
?>
<?php include __DIR__ . '/../layouts/head.php'; ?>
<?php include __DIR__ . '/../layouts/sidebar.php'; ?>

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
                    <p class="font-bold text-dark">Tickets abiertos</p>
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
                        $residente = $apto['residente_nombre']
                            ? $apto['residente_nombre'] . ' ' . $apto['residente_apellido']
                            : 'Vacío';
                        $tooltip = 'Apto ' . $apto['numero'] . ' — ' . $residente
                            . ($apto['deuda_total'] > 0
                                ? ' | Deuda: $' . number_format($apto['deuda_total'], 0, ',', '.')
                                : '');
                    ?>
                    <div class="h-9 rounded-lg <?= $color ?> flex items-center justify-center cursor-default transition-transform hover:scale-110"
                         title="<?= htmlspecialchars($tooltip) ?>">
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
                <i class="fa-solid fa-ticket text-warning mr-2"></i>Tickets abiertos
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
                <p class="text-slate-400 text-sm">Sin tickets abiertos</p>
            </div>
            <?php endif; ?>
        </div>
        <a href="tickets.php" class="mt-5 block text-center text-sm text-primary hover:underline border-t border-slate-100 pt-4">
            Ver todos los tickets →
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

<script>
function toggleModal(id) {
    document.getElementById(id).classList.toggle('hidden');
}
['modalMapaTorres', 'modalTickets', 'modalMorosidad'].forEach(id => {
    document.getElementById(id).addEventListener('click', e => {
        if (e.target === document.getElementById(id)) toggleModal(id);
    });
});
</script>

</div></body></html>
