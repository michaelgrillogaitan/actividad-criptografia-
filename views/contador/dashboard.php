<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/FacturaModel.php';

Auth::requerir('contador');

$fm      = new FacturaModel();
$resumen = $fm->getResumenGlobal();
$reporte = $fm->getReporteFinanciero(date('Y-01-01'), date('Y-m-d'));

$totales = ['pagado' => 0, 'pendiente' => 0, 'mora' => 0];
$montos  = ['pagado' => 0, 'pendiente' => 0, 'mora' => 0];
foreach ($resumen as $r) {
    $totales[$r['estado']] = $r['total'];
    $montos[$r['estado']]  = (float)$r['monto_total'];
}
$totalFacturado = array_sum($montos);
$totalCobrado   = $montos['pagado'];
$porCobrar      = $montos['pendiente'] + $montos['mora'];

$pageTitle = 'Dashboard Contador – Kabash Retail';
?>
<?php include __DIR__ . '/../layouts/head.php'; ?>
<?php include __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <div class="mb-8">
        <h1 class="text-2xl font-bold text-dark">Panel Financiero</h1>
        <p class="text-slate-500">Resumen del año <?= date('Y') ?></p>
    </div>

    <!-- KPIs financieros -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-8">
        <div class="bg-gradient-to-br from-primary to-blue-600 text-white rounded-2xl p-6 shadow-lg shadow-primary/30">
            <p class="text-white/70 text-sm mb-1">Total facturado</p>
            <p class="text-3xl font-black">$<?= number_format($totalFacturado, 0, ',', '.') ?></p>
            <p class="text-white/60 text-xs mt-1">Acumulado <?= date('Y') ?></p>
        </div>

        <div class="bg-gradient-to-br from-success to-green-600 text-white rounded-2xl p-6 shadow-lg shadow-success/30">
            <p class="text-white/70 text-sm mb-1">Total cobrado</p>
            <p class="text-3xl font-black">$<?= number_format($totalCobrado, 0, ',', '.') ?></p>
            <p class="text-white/60 text-xs mt-1">
                <?= $totalFacturado > 0 ? round($totalCobrado / $totalFacturado * 100, 1) : 0 ?>% del total
            </p>
        </div>

        <div class="bg-gradient-to-br from-orange-500 to-red-500 text-white rounded-2xl p-6 shadow-lg shadow-orange-500/30">
            <p class="text-white/70 text-sm mb-1">Por cobrar</p>
            <p class="text-3xl font-black">$<?= number_format($porCobrar, 0, ',', '.') ?></p>
            <p class="text-white/60 text-xs mt-1">
                Mora: $<?= number_format($montos['mora'], 0, ',', '.') ?>
            </p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Distribución estados -->
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
            <h2 class="font-bold text-dark mb-5">Distribución de facturas</h2>
            <?php
            $items = [
                ['label' => 'Pagadas',    'count' => $totales['pagado'],    'monto' => $montos['pagado'],    'color' => 'bg-success', 'text' => 'text-success'],
                ['label' => 'Pendientes', 'count' => $totales['pendiente'], 'monto' => $montos['pendiente'], 'color' => 'bg-warning', 'text' => 'text-warning'],
                ['label' => 'En mora',    'count' => $totales['mora'],      'monto' => $montos['mora'],      'color' => 'bg-danger',  'text' => 'text-danger'],
            ];
            $totalCount = array_sum(array_column($items, 'count'));
            foreach ($items as $item):
                $pct = $totalCount > 0 ? round($item['count'] / $totalCount * 100) : 0;
            ?>
            <div class="mb-4">
                <div class="flex items-center justify-between mb-1.5">
                    <div class="flex items-center gap-2">
                        <div class="w-2.5 h-2.5 rounded-full <?= $item['color'] ?>"></div>
                        <span class="text-sm text-slate-700"><?= $item['label'] ?></span>
                        <span class="text-xs text-slate-400">(<?= $item['count'] ?>)</span>
                    </div>
                    <span class="text-sm font-bold <?= $item['text'] ?>">$<?= number_format($item['monto'], 0, ',', '.') ?></span>
                </div>
                <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                    <div class="h-full <?= $item['color'] ?> rounded-full transition-all" style="width: <?= $pct ?>%"></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Desglose por concepto este año -->
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-bold text-dark">Por concepto – <?= date('Y') ?></h2>
                <a href="reporte.php" class="text-primary text-sm hover:underline">Ver detalle</a>
            </div>
            <div class="space-y-3">
                <?php foreach ($reporte as $r): ?>
                <div class="flex items-center justify-between py-2 border-b border-slate-50 last:border-0">
                    <div>
                        <p class="text-sm font-medium text-dark"><?= htmlspecialchars($r['concepto']) ?></p>
                        <p class="text-xs text-slate-400"><?= $r['cantidad'] ?> factura(s)</p>
                    </div>
                    <div class="text-right">
                        <p class="text-sm font-bold text-dark">$<?= number_format($r['total_general'], 0, ',', '.') ?></p>
                        <?php if ($r['mora'] > 0): ?>
                        <p class="text-xs text-danger">mora: $<?= number_format($r['mora'], 0, ',', '.') ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if (empty($reporte)): ?>
                <p class="text-center text-slate-400 py-6 text-sm">Sin datos para el período.</p>
                <?php endif; ?>
            </div>

            <div class="mt-4 flex gap-2">
                <a href="reporte.php"
                   class="flex-1 text-center py-2 rounded-xl bg-primary/10 text-primary text-sm font-medium hover:bg-primary/20 transition">
                    <i class="fa-solid fa-chart-bar mr-1.5"></i>Reportes
                </a>
                <a href="exportar.php?format=csv&desde=<?= date('Y-01-01') ?>&hasta=<?= date('Y-m-d') ?>"
                   class="flex-1 text-center py-2 rounded-xl bg-success/10 text-success text-sm font-medium hover:bg-success/20 transition">
                    <i class="fa-solid fa-download mr-1.5"></i>CSV
                </a>
            </div>
        </div>
    </div>
</main>

</div></body></html>
