<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/FacturaModel.php';

Auth::requerir(['contador', 'administrador']);

$fm     = new FacturaModel();
$desde  = filter_input(INPUT_GET, 'desde', FILTER_SANITIZE_SPECIAL_CHARS) ?? date('Y-m-01');
$hasta  = filter_input(INPUT_GET, 'hasta', FILTER_SANITIZE_SPECIAL_CHARS) ?? date('Y-m-d');
$estado = filter_input(INPUT_GET, 'estado', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
$tab    = filter_input(INPUT_GET, 'tab', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'concepto';

// Valida estado
if (!in_array($estado, ['', 'pagado', 'pendiente', 'mora'], true)) $estado = '';

// Data
$resumen    = $fm->getReporteResumenPeriodo($desde, $hasta);
$porConcepto= $fm->getReporteFinanciero($desde, $hasta);
$porTorre   = $fm->getReportePorTorre($desde, $hasta);
$detalle    = $fm->getFacturasDetallePeriodo($desde, $hasta, $estado);
$mensual    = $fm->getReporteMensual((int)date('Y', strtotime($desde)));

$totalReporte = (float)($resumen['total_facturado'] ?? 0);

$pageTitle = 'Reportes Financieros – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-4 sm:p-6 min-h-screen">

    <!-- ═══ HEADER ═══ -->
    <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Reportes Financieros</h1>
            <p class="text-slate-500 text-sm mt-0.5">Vista consolidada de ingresos, morosidad y desglose por período</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <a href="exportar.php?format=excel&desde=<?= urlencode($desde) ?>&hasta=<?= urlencode($hasta) ?>"
               class="flex items-center gap-2 bg-white border border-slate-200 hover:border-green-600 text-slate-700 hover:text-green-700 px-4 py-2 rounded-xl text-sm font-medium transition shadow-sm">
                <i class="fa-solid fa-file-excel text-green-600"></i> Descargar Excel
            </a>
            <a href="exportar.php?format=csv&desde=<?= urlencode($desde) ?>&hasta=<?= urlencode($hasta) ?>&estado=<?= urlencode($estado) ?>&tab=<?= urlencode($tab) ?>"
               class="flex items-center gap-2 bg-white border border-slate-200 hover:border-success text-slate-700 hover:text-success px-4 py-2 rounded-xl text-sm font-medium transition shadow-sm">
                <i class="fa-solid fa-file-csv text-success"></i> Descargar CSV
            </a>
            <a href="exportar.php?format=pdf&desde=<?= urlencode($desde) ?>&hasta=<?= urlencode($hasta) ?>"
               class="flex items-center gap-2 bg-white border border-slate-200 hover:border-danger text-slate-700 hover:text-danger px-4 py-2 rounded-xl text-sm font-medium transition shadow-sm">
                <i class="fa-solid fa-file-pdf text-danger"></i> Generar PDF
            </a>
            <a href="dashboard.php"
               class="flex items-center gap-2 bg-white border border-slate-200 hover:border-primary text-slate-700 hover:text-primary px-4 py-2 rounded-xl text-sm font-medium transition shadow-sm">
                <i class="fa-solid fa-arrow-left text-primary"></i> Panel
            </a>
        </div>
    </div>

    <!-- ═══ FILTROS ═══ -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5 mb-6">
        <form method="GET" class="flex flex-wrap gap-4 items-end">
            <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">
            <div>
                <label for="cntDesde" class="block text-xs font-medium text-slate-500 mb-1.5">Desde</label>
                <input id="cntDesde" type="date" name="desde" value="<?= htmlspecialchars($desde) ?>"
                       class="px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <div>
                <label for="cntHasta" class="block text-xs font-medium text-slate-500 mb-1.5">Hasta</label>
                <input id="cntHasta" type="date" name="hasta" value="<?= htmlspecialchars($hasta) ?>"
                       class="px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <div>
                <label for="cntEstado" class="block text-xs font-medium text-slate-500 mb-1.5">Estado</label>
                <select id="cntEstado" name="estado"
                        class="px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value=""        <?= $estado===''         ? 'selected':'' ?>>Todos</option>
                    <option value="pagado"  <?= $estado==='pagado'   ? 'selected':'' ?>>Pagadas</option>
                    <option value="pendiente"<?= $estado==='pendiente'? 'selected':'' ?>>Pendientes</option>
                    <option value="mora"   <?= $estado==='mora'      ? 'selected':'' ?>>En mora</option>
                </select>
            </div>
            <!-- Atajos rápidos de período -->
            <div class="flex gap-1.5 flex-wrap">
                <?php
                $atajos = [
                    'Este mes'    => [date('Y-m-01'),                  date('Y-m-d')],
                    'Mes ant.'    => [date('Y-m-01', strtotime('-1 month')), date('Y-m-t', strtotime('-1 month'))],
                    'Este año'    => [date('Y-01-01'),                 date('Y-m-d')],
                    'Año ant.'    => [(date('Y')-1).'-01-01',          (date('Y')-1).'-12-31'],
                ];
                foreach ($atajos as $lbl => [$d, $h]):
                    $activo = $desde === $d && $hasta === $h;
                ?>
                <a href="?desde=<?= $d ?>&hasta=<?= $h ?>&estado=<?= urlencode($estado) ?>&tab=<?= urlencode($tab) ?>"
                   class="text-xs px-3 py-2 rounded-xl font-medium transition
                          <?= $activo ? 'bg-primary text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' ?>">
                    <?= $lbl ?>
                </a>
                <?php endforeach; ?>
            </div>
            <button type="submit"
                    class="bg-primary hover:bg-blue-500 text-white px-5 py-2.5 rounded-xl text-sm font-semibold transition shadow-sm shadow-primary/20">
                <i class="fa-solid fa-filter mr-1.5"></i>Filtrar
            </button>
        </form>
        <p class="text-xs text-slate-400 mt-3">
            Mostrando: <?= date('d M Y', strtotime($desde)) ?> → <?= date('d M Y', strtotime($hasta)) ?>
            <?= $estado ? ' · solo <strong>'.htmlspecialchars($estado).'</strong>' : '' ?>
        </p>
    </div>

    <!-- ═══ KPI CARDS DEL PERÍODO ═══ -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">Total facturado</p>
                <div class="w-9 h-9 bg-blue-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-file-invoice-dollar text-primary"></i>
                </div>
            </div>
            <p class="text-2xl font-black text-dark leading-none mb-1">$<?= number_format($resumen['total_facturado'] ?? 0, 0, ',', '.') ?></p>
            <p class="text-xs text-slate-400"><?= (int)($resumen['total_facturas'] ?? 0) ?> facturas</p>
        </div>

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">Cobrado</p>
                <div class="w-9 h-9 bg-green-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-circle-check text-green-500"></i>
                </div>
            </div>
            <p class="text-2xl font-black text-green-600 leading-none mb-1">$<?= number_format($resumen['total_cobrado'] ?? 0, 0, ',', '.') ?></p>
            <p class="text-xs text-slate-400">
                <?= $totalReporte > 0 ? round(($resumen['total_cobrado'] ?? 0) / $totalReporte * 100, 1) : 0 ?>% del total
                · <?= (int)($resumen['cant_pagadas'] ?? 0) ?> facturas
            </p>
        </div>

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">Por cobrar</p>
                <div class="w-9 h-9 bg-yellow-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-clock text-warning"></i>
                </div>
            </div>
            <p class="text-2xl font-black text-warning leading-none mb-1">$<?= number_format($resumen['por_cobrar'] ?? 0, 0, ',', '.') ?></p>
            <p class="text-xs text-slate-400">
                <?= (int)($resumen['cant_pendientes'] ?? 0) ?> pendientes · <?= (int)($resumen['cant_mora'] ?? 0) ?> en mora
            </p>
        </div>

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">Mora acumulada</p>
                <div class="w-9 h-9 bg-red-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-triangle-exclamation text-danger"></i>
                </div>
            </div>
            <p class="text-2xl font-black text-danger leading-none mb-1">$<?= number_format($resumen['mora_total'] ?? 0, 0, ',', '.') ?></p>
            <p class="text-xs text-slate-400">intereses acumulados</p>
        </div>
    </div>

    <!-- ═══ BARRA MENSUAL (año en curso) ═══ -->
    <?php if (!empty($mensual)): ?>
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 mb-6">
        <div class="flex items-center justify-between mb-5">
            <p class="font-bold text-dark">Evolución mensual <?= date('Y', strtotime($desde)) ?></p>
            <p class="text-xs text-slate-400">Barras: total facturado · línea verde: cobrado</p>
        </div>
        <?php
        $maxVal = max(array_map(fn($m) => (float)$m['total'], $mensual) ?: [1]);
        $meses  = ['ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic'];
        ?>
        <div class="flex items-end gap-2 h-32">
            <?php foreach ($mensual as $m):
                $mesNum  = (int)substr($m['mes'], 5, 2) - 1;
                $pctT    = round((float)$m['total']   / $maxVal * 100);
                $pctC    = round((float)$m['cobrado'] / $maxVal * 100);
                $esMes   = $m['mes'] === date('Y-m');
            ?>
            <div class="flex-1 flex flex-col items-center gap-1 min-w-0 group">
                <div class="relative w-full flex items-end justify-center" style="height:100px">
                    <!-- Barra total -->
                    <div class="w-full rounded-t-lg bg-slate-100 group-hover:bg-primary/20 transition absolute bottom-0"
                         style="height:<?= $pctT ?>%"></div>
                    <!-- Barra cobrado -->
                    <div class="w-3/4 rounded-t-lg bg-green-400 group-hover:bg-green-500 transition absolute bottom-0 mx-auto left-0 right-0"
                         style="height:<?= $pctC ?>%"></div>
                    <!-- Tooltip -->
                    <div class="absolute bottom-full mb-2 left-1/2 -translate-x-1/2 bg-dark text-white text-xs rounded-lg px-2.5 py-1.5
                                opacity-0 group-hover:opacity-100 transition pointer-events-none whitespace-nowrap z-10 shadow-lg">
                        <p class="font-bold mb-0.5">$<?= number_format($m['total'],0,',','.') ?></p>
                        <p class="text-green-300">↑ $<?= number_format($m['cobrado'],0,',','.') ?> cobrado</p>
                        <?php if ($m['mora'] > 0): ?>
                        <p class="text-red-300">mora $<?= number_format($m['mora'],0,',','.') ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <span class="text-[10px] text-slate-400 <?= $esMes ? 'font-bold text-primary' : '' ?>"><?= $meses[$mesNum] ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="flex items-center gap-4 mt-3">
            <div class="flex items-center gap-1.5"><div class="w-3 h-3 rounded bg-slate-200"></div><span class="text-xs text-slate-400">Facturado</span></div>
            <div class="flex items-center gap-1.5"><div class="w-3 h-3 rounded bg-green-400"></div><span class="text-xs text-slate-400">Cobrado</span></div>
        </div>
    </div>
    <?php endif; ?>

    <!-- ═══ TABS ═══ -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
        <!-- Nav tabs -->
        <div class="flex border-b border-slate-100 overflow-x-auto">
            <?php
            $tabs = [
                'concepto' => ['icon'=>'fa-tags',         'label'=>'Por concepto'],
                'torre'    => ['icon'=>'fa-building',     'label'=>'Por torre'],
                'detalle'  => ['icon'=>'fa-list',         'label'=>'Facturas individuales'],
            ];
            foreach ($tabs as $key => $t):
                $activo = $tab === $key;
            ?>
            <a href="?desde=<?= urlencode($desde) ?>&hasta=<?= urlencode($hasta) ?>&estado=<?= urlencode($estado) ?>&tab=<?= $key ?>"
               class="flex items-center gap-2 px-5 py-3.5 text-sm font-medium whitespace-nowrap border-b-2 transition
                      <?= $activo
                          ? 'border-primary text-primary bg-blue-50/40'
                          : 'border-transparent text-slate-500 hover:text-dark hover:border-slate-200' ?>">
                <i class="fa-solid <?= $t['icon'] ?> text-xs"></i>
                <?= $t['label'] ?>
            </a>
            <?php endforeach; ?>

            <!-- Export accesos rápidos -->
            <div class="ml-auto flex items-center gap-2 px-4">
                <a href="exportar.php?format=excel&desde=<?= urlencode($desde) ?>&hasta=<?= urlencode($hasta) ?>"
                   class="text-xs px-3 py-1.5 rounded-lg bg-green-600/10 text-green-700 hover:bg-green-600/20 font-medium transition whitespace-nowrap">
                    <i class="fa-solid fa-file-excel mr-1"></i>Excel
                </a>
                <a href="exportar.php?format=csv&desde=<?= urlencode($desde) ?>&hasta=<?= urlencode($hasta) ?>&estado=<?= urlencode($estado) ?>&tab=<?= urlencode($tab) ?>"
                   class="text-xs px-3 py-1.5 rounded-lg bg-success/10 text-success hover:bg-success/20 font-medium transition whitespace-nowrap">
                    <i class="fa-solid fa-download mr-1"></i>CSV
                </a>
                <a href="exportar.php?format=pdf&desde=<?= urlencode($desde) ?>&hasta=<?= urlencode($hasta) ?>"
                   class="text-xs px-3 py-1.5 rounded-lg bg-danger/10 text-danger hover:bg-danger/20 font-medium transition whitespace-nowrap">
                    <i class="fa-solid fa-file-pdf mr-1"></i>PDF
                </a>
            </div>
        </div>

        <!-- ── TAB: POR CONCEPTO ── -->
        <?php if ($tab === 'concepto'): ?>
        <?php if (empty($porConcepto)): ?>
        <div class="text-center py-16">
            <i class="fa-solid fa-chart-bar text-slate-200 text-5xl mb-3 block"></i>
            <p class="text-slate-400">Sin datos para el período seleccionado.</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-400 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-5 py-3 text-left font-medium">Concepto</th>
                        <th class="px-5 py-3 text-center font-medium">Facturas</th>
                        <th class="px-5 py-3 text-right font-medium">Base</th>
                        <th class="px-5 py-3 text-right font-medium">Mora</th>
                        <th class="px-5 py-3 text-right font-medium">Total</th>
                        <th class="px-5 py-3 text-right font-medium">% del total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    <?php foreach ($porConcepto as $row):
                        $pct       = $totalReporte > 0 ? round($row['total_general'] / $totalReporte * 100, 1) : 0;
                        $tipoBadge = match($row['tipo']) {
                            'multa'       => 'bg-warning/10 text-warning',
                            'parqueadero' => 'bg-indigo-50 text-indigo-600',
                            default       => 'bg-slate-100 text-slate-600',
                        };
                    ?>
                    <tr class="hover:bg-slate-50 transition">
                        <td class="px-5 py-3.5">
                            <p class="font-medium text-dark"><?= htmlspecialchars($row['concepto']) ?></p>
                            <span class="<?= $tipoBadge ?> text-xs px-2 py-0.5 rounded-full font-medium capitalize mt-0.5 inline-block">
                                <?= $row['tipo'] ?>
                            </span>
                        </td>
                        <td class="px-5 py-3.5 text-center">
                            <span class="bg-slate-100 text-slate-600 text-xs font-bold px-2.5 py-1 rounded-full"><?= $row['cantidad'] ?></span>
                        </td>
                        <td class="px-5 py-3.5 text-right text-slate-600">$<?= number_format($row['base'], 0, ',', '.') ?></td>
                        <td class="px-5 py-3.5 text-right <?= $row['mora'] > 0 ? 'text-danger font-medium' : 'text-slate-300' ?>">
                            $<?= number_format($row['mora'], 0, ',', '.') ?>
                        </td>
                        <td class="px-5 py-3.5 text-right font-bold text-dark">$<?= number_format($row['total_general'], 0, ',', '.') ?></td>
                        <td class="px-5 py-3.5 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <div class="w-20 h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                    <div class="h-full bg-primary rounded-full" style="width:<?= $pct ?>%"></div>
                                </div>
                                <span class="text-xs text-slate-500 w-8 text-right"><?= $pct ?>%</span>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="bg-slate-50 border-t-2 border-slate-200">
                        <td class="px-5 py-3.5 font-bold text-dark" colspan="2">TOTAL DEL PERÍODO</td>
                        <td class="px-5 py-3.5 text-right font-bold text-dark">$<?= number_format(array_sum(array_column($porConcepto,'base')), 0, ',', '.') ?></td>
                        <td class="px-5 py-3.5 text-right font-bold text-danger">$<?= number_format(array_sum(array_column($porConcepto,'mora')), 0, ',', '.') ?></td>
                        <td class="px-5 py-3.5 text-right font-bold text-dark">$<?= number_format($totalReporte, 0, ',', '.') ?></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php endif; ?>

        <!-- ── TAB: POR TORRE ── -->
        <?php elseif ($tab === 'torre'): ?>
        <?php if (empty($porTorre)): ?>
        <div class="text-center py-16">
            <i class="fa-solid fa-building text-slate-200 text-5xl mb-3 block"></i>
            <p class="text-slate-400">Sin torres registradas.</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-400 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-5 py-3 text-left font-medium">Torre</th>
                        <th class="px-5 py-3 text-center font-medium">Aptos</th>
                        <th class="px-5 py-3 text-center font-medium">Facturas</th>
                        <th class="px-5 py-3 text-right font-medium">Facturado</th>
                        <th class="px-5 py-3 text-right font-medium">Cobrado</th>
                        <th class="px-5 py-3 text-right font-medium">Por cobrar</th>
                        <th class="px-5 py-3 text-right font-medium">Mora</th>
                        <th class="px-5 py-3 text-right font-medium">% cobrado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    <?php
                    $totTorre = ['facturas'=>0,'facturado'=>0,'cobrado'=>0,'por_cobrar'=>0,'mora'=>0];
                    foreach ($porTorre as $t):
                        $totTorre['facturas']   += (int)$t['facturas'];
                        $totTorre['facturado']  += (float)$t['total_facturado'];
                        $totTorre['cobrado']    += (float)$t['cobrado'];
                        $totTorre['por_cobrar'] += (float)$t['por_cobrar'];
                        $totTorre['mora']       += (float)$t['mora'];
                        $pctCob = (float)$t['total_facturado'] > 0
                            ? round((float)$t['cobrado'] / (float)$t['total_facturado'] * 100)
                            : 0;
                    ?>
                    <tr class="hover:bg-slate-50 transition">
                        <td class="px-5 py-3.5">
                            <div class="flex items-center gap-2.5">
                                <div class="w-8 h-8 rounded-lg bg-primary/10 flex items-center justify-center flex-shrink-0">
                                    <i class="fa-solid fa-building text-primary text-xs"></i>
                                </div>
                                <span class="font-semibold text-dark"><?= htmlspecialchars($t['torre']) ?></span>
                            </div>
                        </td>
                        <td class="px-5 py-3.5 text-center text-slate-600"><?= $t['aptos'] ?></td>
                        <td class="px-5 py-3.5 text-center">
                            <span class="bg-slate-100 text-slate-600 text-xs font-bold px-2.5 py-1 rounded-full">
                                <?= $t['facturas'] ?: '—' ?>
                            </span>
                        </td>
                        <td class="px-5 py-3.5 text-right font-medium text-dark">$<?= number_format($t['total_facturado'], 0, ',', '.') ?></td>
                        <td class="px-5 py-3.5 text-right text-green-600 font-medium">$<?= number_format($t['cobrado'], 0, ',', '.') ?></td>
                        <td class="px-5 py-3.5 text-right <?= $t['por_cobrar'] > 0 ? 'text-warning font-medium' : 'text-slate-300' ?>">
                            $<?= number_format($t['por_cobrar'], 0, ',', '.') ?>
                        </td>
                        <td class="px-5 py-3.5 text-right <?= $t['mora'] > 0 ? 'text-danger font-medium' : 'text-slate-300' ?>">
                            $<?= number_format($t['mora'], 0, ',', '.') ?>
                        </td>
                        <td class="px-5 py-3.5 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <div class="w-16 h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                    <div class="h-full <?= $pctCob >= 80 ? 'bg-green-400' : ($pctCob >= 50 ? 'bg-warning' : 'bg-danger') ?> rounded-full"
                                         style="width:<?= $pctCob ?>%"></div>
                                </div>
                                <span class="text-xs font-semibold <?= $pctCob >= 80 ? 'text-green-600' : ($pctCob >= 50 ? 'text-warning' : 'text-danger') ?> w-8 text-right">
                                    <?= $pctCob ?>%
                                </span>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="bg-slate-50 border-t-2 border-slate-200">
                        <td class="px-5 py-3.5 font-bold text-dark" colspan="2">TOTAL</td>
                        <td class="px-5 py-3.5 text-center font-bold text-dark"><?= $totTorre['facturas'] ?: '—' ?></td>
                        <td class="px-5 py-3.5 text-right font-bold text-dark">$<?= number_format($totTorre['facturado'], 0, ',', '.') ?></td>
                        <td class="px-5 py-3.5 text-right font-bold text-green-600">$<?= number_format($totTorre['cobrado'], 0, ',', '.') ?></td>
                        <td class="px-5 py-3.5 text-right font-bold text-warning">$<?= number_format($totTorre['por_cobrar'], 0, ',', '.') ?></td>
                        <td class="px-5 py-3.5 text-right font-bold text-danger">$<?= number_format($totTorre['mora'], 0, ',', '.') ?></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php endif; ?>

        <!-- ── TAB: FACTURAS INDIVIDUALES ── -->
        <?php elseif ($tab === 'detalle'): ?>
        <div class="px-5 py-3 border-b border-slate-50 flex items-center justify-between flex-wrap gap-3">
            <div class="flex gap-2 flex-wrap">
                <?php foreach ([''=>'Todas','pagado'=>'Pagadas','pendiente'=>'Pendientes','mora'=>'En mora'] as $v=>$l): ?>
                <a href="?desde=<?= urlencode($desde) ?>&hasta=<?= urlencode($hasta) ?>&estado=<?= $v ?>&tab=detalle"
                   class="text-xs px-3 py-1.5 rounded-lg font-medium transition
                          <?= $estado===$v ? 'bg-primary text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' ?>">
                    <?= $l ?>
                </a>
                <?php endforeach; ?>
            </div>
            <span class="text-xs text-slate-400"><?= count($detalle) ?> registros <?= count($detalle)===200?' (máx. 200)':'' ?></span>
        </div>
        <?php if (empty($detalle)): ?>
        <div class="text-center py-16">
            <i class="fa-solid fa-inbox text-slate-200 text-5xl mb-3 block"></i>
            <p class="text-slate-400">Sin facturas para el período y filtro seleccionados.</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm" id="tablaDetalle">
                <thead class="bg-slate-50 text-slate-400 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-4 py-3 text-left font-medium">Residente</th>
                        <th class="px-4 py-3 text-left font-medium">Unidad</th>
                        <th class="px-4 py-3 text-left font-medium">Concepto</th>
                        <th class="px-4 py-3 text-left font-medium">Período</th>
                        <th class="px-4 py-3 text-left font-medium">Vence</th>
                        <th class="px-4 py-3 text-left font-medium">Pagada</th>
                        <th class="px-4 py-3 text-right font-medium">Total</th>
                        <th class="px-4 py-3 text-right font-medium">Mora</th>
                        <th class="px-4 py-3 text-center font-medium">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    <?php foreach ($detalle as $f):
                        $badge = match($f['estado']) {
                            'pagado'  => 'bg-green-100 text-green-700',
                            'mora'    => 'bg-red-100 text-red-700',
                            default   => 'bg-yellow-100 text-yellow-700',
                        };
                        $tipoBadge = match($f['tipo']) {
                            'multa'       => 'bg-warning/10 text-warning',
                            'parqueadero' => 'bg-indigo-50 text-indigo-600',
                            default       => 'bg-slate-100 text-slate-600',
                        };
                    ?>
                    <tr class="hover:bg-slate-50 transition">
                        <td class="px-4 py-3 font-medium text-dark"><?= htmlspecialchars($f['nombre'].' '.$f['apellido']) ?></td>
                        <td class="px-4 py-3 text-slate-500 text-xs"><?= htmlspecialchars($f['torre'].' – '.$f['apartamento']) ?></td>
                        <td class="px-4 py-3">
                            <span class="<?= $tipoBadge ?> text-xs font-medium px-2 py-0.5 rounded-full">
                                <?= htmlspecialchars($f['concepto']) ?>
                            </span>
                        </td>
                        <td class="px-4 py-3 text-slate-500 text-xs"><?= date('M Y', strtotime($f['periodo'])) ?></td>
                        <td class="px-4 py-3 text-slate-500 text-xs"><?= date('d/m/Y', strtotime($f['fecha_limite'])) ?></td>
                        <td class="px-4 py-3 text-xs <?= !empty($f['fecha_pago']) ? 'text-green-600 font-medium' : 'text-slate-300' ?>"><?= !empty($f['fecha_pago']) ? date('d/m/Y', strtotime($f['fecha_pago'])) : '—' ?></td>
                        <td class="px-4 py-3 text-right font-bold text-dark">$<?= number_format($f['total'], 0, ',', '.') ?></td>
                        <td class="px-4 py-3 text-right <?= $f['mora_acumulada'] > 0 ? 'text-danger font-medium' : 'text-slate-300' ?>">
                            $<?= number_format($f['mora_acumulada'], 0, ',', '.') ?>
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="<?= $badge ?> text-xs font-medium px-2.5 py-1 rounded-full capitalize"><?= $f['estado'] ?></span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="bg-slate-50 border-t-2 border-slate-200">
                        <td class="px-4 py-3 font-bold text-dark text-xs uppercase" colspan="6">
                            Total (<?= count($detalle) ?> registros)
                        </td>
                        <td class="px-4 py-3 text-right font-bold text-dark">
                            $<?= number_format(array_sum(array_column($detalle,'total')), 0, ',', '.') ?>
                        </td>
                        <td class="px-4 py-3 text-right font-bold text-danger">
                            $<?= number_format(array_sum(array_column($detalle,'mora_acumulada')), 0, ',', '.') ?>
                        </td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div><!-- /tabs card -->

</main>

</div></body></html>
