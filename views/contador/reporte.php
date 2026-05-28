<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/FacturaModel.php';

Auth::requerir('contador');

$fm    = new FacturaModel();
$desde = filter_input(INPUT_GET, 'desde', FILTER_SANITIZE_SPECIAL_CHARS) ?? date('Y-m-01');
$hasta = filter_input(INPUT_GET, 'hasta', FILTER_SANITIZE_SPECIAL_CHARS) ?? date('Y-m-d');
$datos = $fm->getReporteFinanciero($desde, $hasta);
$totalGeneral = array_sum(array_column($datos, 'total_general'));

$pageTitle = 'Reportes Financieros – Kabash Retail';
?>
<?php include __DIR__ . '/../layouts/head.php'; ?>
<?php include __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <div class="mb-8">
        <h1 class="text-2xl font-bold text-dark">Reportes Financieros</h1>
        <p class="text-slate-500">Vista consolidada de ingresos y morosidad</p>
    </div>

    <!-- Filtros -->
    <form method="GET" class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5 mb-6">
        <div class="flex flex-wrap gap-4 items-end">
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Desde</label>
                <input type="date" name="desde" value="<?= htmlspecialchars($desde) ?>"
                       class="px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Hasta</label>
                <input type="date" name="hasta" value="<?= htmlspecialchars($hasta) ?>"
                       class="px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <button type="submit"
                    class="bg-primary text-white px-5 py-2 rounded-xl text-sm font-medium hover:bg-blue-500 transition">
                <i class="fa-solid fa-filter mr-1.5"></i>Filtrar
            </button>
            <a href="exportar.php?desde=<?= urlencode($desde) ?>&hasta=<?= urlencode($hasta) ?>&format=csv"
               class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-5 py-2 rounded-xl text-sm font-medium transition flex items-center gap-2">
                <i class="fa-solid fa-file-csv text-success"></i> CSV
            </a>
            <a href="exportar.php?desde=<?= urlencode($desde) ?>&hasta=<?= urlencode($hasta) ?>&format=pdf"
               class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-5 py-2 rounded-xl text-sm font-medium transition flex items-center gap-2">
                <i class="fa-solid fa-file-pdf text-danger"></i> PDF
            </a>
        </div>
    </form>

    <!-- Tarjeta total -->
    <div class="bg-gradient-to-r from-primary to-blue-600 rounded-2xl p-6 text-white mb-6 shadow-lg">
        <p class="text-white/70 text-sm font-medium mb-1">Total facturado en el período</p>
        <p class="text-4xl font-bold">$<?= number_format($totalGeneral, 0, ',', '.') ?></p>
        <p class="text-white/60 text-sm mt-1">
            <?= date('d M Y', strtotime($desde)) ?> → <?= date('d M Y', strtotime($hasta)) ?>
        </p>
    </div>

    <!-- Tabla -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
        <h2 class="font-bold text-dark mb-4">Desglose por concepto</h2>

        <?php if (empty($datos)): ?>
        <div class="text-center py-12">
            <i class="fa-solid fa-chart-bar text-slate-200 text-5xl mb-3"></i>
            <p class="text-slate-400">Sin datos para el período seleccionado.</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-slate-400 border-b border-slate-100 text-xs uppercase tracking-wide">
                        <th class="pb-3 font-medium">Concepto</th>
                        <th class="pb-3 font-medium text-center">Facturas</th>
                        <th class="pb-3 font-medium text-right">Base</th>
                        <th class="pb-3 font-medium text-right">Mora</th>
                        <th class="pb-3 font-medium text-right">Total</th>
                        <th class="pb-3 font-medium text-right">% del total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($datos as $row): ?>
                    <?php $pct = $totalGeneral > 0 ? round($row['total_general'] / $totalGeneral * 100, 1) : 0; ?>
                    <tr class="border-b border-slate-50 hover:bg-slate-50">
                        <td class="py-3">
                            <p class="font-medium text-dark"><?= htmlspecialchars($row['concepto']) ?></p>
                            <p class="text-xs text-slate-400 capitalize"><?= $row['tipo'] ?></p>
                        </td>
                        <td class="py-3 text-center">
                            <span class="bg-slate-100 text-slate-600 text-xs font-bold px-2 py-0.5 rounded-full">
                                <?= $row['cantidad'] ?>
                            </span>
                        </td>
                        <td class="py-3 text-right text-slate-600">$<?= number_format($row['base'], 0, ',', '.') ?></td>
                        <td class="py-3 text-right text-danger">$<?= number_format($row['mora'], 0, ',', '.') ?></td>
                        <td class="py-3 text-right font-bold text-dark">$<?= number_format($row['total_general'], 0, ',', '.') ?></td>
                        <td class="py-3 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <div class="w-16 h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                    <div class="h-full bg-primary rounded-full" style="width:<?= $pct ?>%"></div>
                                </div>
                                <span class="text-xs text-slate-500 w-8 text-right"><?= $pct ?>%</span>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="bg-slate-50">
                        <td class="py-3 font-bold text-dark" colspan="2">TOTAL</td>
                        <td class="py-3 text-right font-bold text-dark" colspan="3">
                            $<?= number_format($totalGeneral, 0, ',', '.') ?>
                        </td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php endif; ?>
    </div>
</main>

</div><!-- cierre sidebar -->
</body>
</html>
