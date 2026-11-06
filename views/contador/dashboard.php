<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/FacturaModel.php';

Auth::requerir(['contador', 'administrador']);

$fm = new FacturaModel();

// ── Datos de cartera (idénticos al admin) ──────────────────────────────
$cartera      = $fm->getEstadisticasCartera();
$recaudado    = $fm->getRecaudadoMes();
$moraTotal    = $fm->getMoraTotal();
$moraPromedio = $fm->getMoraPromedio();
$mayorDeuda   = $fm->getMayorDeuda();
$torreMora    = $fm->getTorreConMayorMora();
$ultimoPago   = $fm->getUltimoPago();
$morosidad    = $fm->getMonitorMorosidad();

// ── Resumen global de facturas ─────────────────────────────────────────
$resumen = $fm->getResumenGlobal();
$stats   = ['pagado' => 0, 'pendiente' => 0, 'mora' => 0];
$montos  = ['pagado' => 0.0, 'pendiente' => 0.0, 'mora' => 0.0];
foreach ($resumen as $r) {
    $stats[$r['estado']]  = (int)$r['total'];
    $montos[$r['estado']] = (float)$r['monto_total'];
}
$totalFacturado = array_sum($montos);
$totalCobrado   = $montos['pagado'];
$porCobrar      = $montos['pendiente'] + $montos['mora'];

// ── Reporte por concepto (año en curso) ───────────────────────────────
$reporte      = $fm->getReporteFinanciero(date('Y-01-01'), date('Y-m-d'));
$totalReporte = array_sum(array_column($reporte, 'total_general'));


// ── Parámetros vigentes ────────────────────────────────────────────────
$cargoAdmin  = $fm->getParametro('cargo_administracion');
$tarifaCarro = $fm->getParametro('cargo_parqueadero_carro');
$tarifaMoto  = $fm->getParametro('cargo_parqueadero_moto');
$tarifaAmbos = $fm->getParametro('cargo_parqueadero_ambos');
$tasaMora    = $fm->getParametro('tasa_interes_mora');

// ── Datos para gráficas ────────────────────────────────────────────────
$mensual  = $fm->getReporteMensual((int)date('Y'));
$porTorre = $fm->getReportePorTorre(date('Y-01-01'), date('Y-m-d'));

$datCobrado = array_fill(0, 12, 0);
$datMora    = array_fill(0, 12, 0);
foreach ($mensual as $m) {
    $idx = (int)substr($m['mes'], 5) - 1;
    $datCobrado[$idx] = round((float)$m['cobrado'], 0);
    $datMora[$idx]    = round((float)$m['mora'],    0);
}
$jsonMeses     = json_encode(['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic']);
$jsonCobrado   = json_encode($datCobrado);
$jsonMora      = json_encode($datMora);
$jsonTorres    = json_encode(array_column($porTorre, 'torre'));
$jsonTorreCob  = json_encode(array_map(fn($r) => round((float)$r['cobrado'],    0), $porTorre));
$jsonTorreMora = json_encode(array_map(fn($r) => round((float)$r['mora'],       0), $porTorre));
$jsonTorrePend = json_encode(array_map(fn($r) => round((float)$r['por_cobrar'], 0), $porTorre));

$pageTitle = 'Panel Financiero – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-4 sm:p-6 min-h-screen">
    <?php include_once __DIR__ . '/../layouts/_logo_conjunto.php'; ?>

    <!-- ═══ HEADER ═══ -->
    <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Panel Financiero</h1>
            <p class="text-slate-500 text-sm mt-0.5">Resumen de cartera al <?= habbit_fecha_es('d \d\e F \d\e Y') ?></p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <a href="reporte.php"
               class="flex items-center gap-2 bg-white border border-slate-200 hover:border-primary text-slate-700 hover:text-primary px-4 py-2 rounded-xl text-sm font-medium transition shadow-sm">
                <i class="fa-solid fa-chart-bar text-primary"></i> Reportes detallados
            </a>
            <a href="exportar.php?format=excel&desde=<?= date('Y-01-01') ?>&hasta=<?= date('Y-m-d') ?>"
               class="flex items-center gap-2 bg-white border border-slate-200 hover:border-emerald-500 text-slate-700 hover:text-emerald-600 px-4 py-2 rounded-xl text-sm font-medium transition shadow-sm">
                <i class="fa-solid fa-file-excel text-emerald-600"></i> Exportar Excel
            </a>
            <a href="exportar.php?format=csv&desde=<?= date('Y-01-01') ?>&hasta=<?= date('Y-m-d') ?>"
               class="flex items-center gap-2 bg-white border border-slate-200 hover:border-success text-slate-700 hover:text-success px-4 py-2 rounded-xl text-sm font-medium transition shadow-sm">
                <i class="fa-solid fa-download text-success"></i> Exportar CSV
            </a>
        </div>
    </div>

    <!-- ═══ KPI CARDS (5) ═══ -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4 mb-6">

        <?php include_once __DIR__ . '/../layouts/_kpis_cartera.php'; ?>

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">Recaudado este mes</p>
                <div class="w-9 h-9 bg-blue-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-dollar-sign text-primary"></i>
                </div>
            </div>
            <p class="text-2xl font-black text-dark leading-none mb-1">$<?= number_format($recaudado, 0, ',', '.') ?></p>
            <p class="text-xs text-slate-400"><?= habbit_mes_label(date('Y-m-d')) ?></p>
        </div>

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">Mora total acumulada</p>
                <div class="w-9 h-9 bg-red-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-triangle-exclamation text-red-500"></i>
                </div>
            </div>
            <p class="text-2xl font-black text-red-600 leading-none mb-1">$<?= number_format($moraTotal, 0, ',', '.') ?></p>
            <p class="text-xs text-slate-400">acumulada</p>
        </div>
    </div>

    <!-- ═══ DONUT + RESUMEN MOROSIDAD ═══ -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-6">

        <?php include_once __DIR__ . '/../layouts/_estado_cartera.php'; ?>

        <?php include_once __DIR__ . '/../layouts/_resumen_morosidad.php'; ?>
    </div>

    <!-- ═══ GRÁFICAS ═══ -->
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-5 mb-6">

        <!-- Recaudo mensual -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
            <div class="flex items-center justify-between mb-5">
                <div>
                    <p class="font-bold text-dark">Recaudo mensual <?= date('Y') ?></p>
                    <p class="text-xs text-slate-400 mt-0.5">Cobrado vs mora acumulada por mes</p>
                </div>
                <div class="flex items-center gap-3 text-xs text-slate-500">
                    <span class="flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-sm inline-block" style="background:#38b6ff"></span> Cobrado
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-sm inline-block bg-red-400"></span> Mora
                    </span>
                </div>
            </div>
            <div class="h-56">
                <canvas id="chartMensual"></canvas>
            </div>
        </div>

        <!-- Mora por torre -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
            <div class="flex items-center justify-between mb-5">
                <div>
                    <p class="font-bold text-dark">Estado de cartera por torre</p>
                    <p class="text-xs text-slate-400 mt-0.5">Cobrado, pendiente y mora — año <?= date('Y') ?></p>
                </div>
                <div class="flex items-center gap-3 text-xs text-slate-500">
                    <span class="flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-sm inline-block bg-green-500"></span> Cobrado
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-sm inline-block bg-amber-400"></span> Pendiente
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-sm inline-block bg-red-400"></span> Mora
                    </span>
                </div>
            </div>
            <?php if (empty($porTorre)): ?>
            <div class="h-56 flex items-center justify-center">
                <p class="text-sm text-slate-400 italic">Sin datos para el período.</p>
            </div>
            <?php else: ?>
            <div class="h-56">
                <canvas id="chartTorres"></canvas>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ═══ TOTALES AÑO + DISTRIBUCIÓN POR ESTADO ═══ -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-6">

        <!-- Tarjetas resumen anual -->
        <div class="space-y-4">
            <div class="bg-gradient-to-br from-primary to-blue-600 text-white rounded-2xl p-5 shadow-lg shadow-primary/25">
                <p class="text-white/70 text-xs font-medium mb-1">Total facturado <?= date('Y') ?></p>
                <p class="text-3xl font-black leading-none">$<?= number_format($totalFacturado, 0, ',', '.') ?></p>
                <p class="text-white/60 text-xs mt-2">
                    <?= array_sum($stats) ?> facturas en el sistema
                </p>
            </div>
            <div class="bg-gradient-to-br from-success to-green-600 text-white rounded-2xl p-5 shadow-lg shadow-success/25">
                <p class="text-white/70 text-xs font-medium mb-1">Total cobrado</p>
                <p class="text-3xl font-black leading-none">$<?= number_format($totalCobrado, 0, ',', '.') ?></p>
                <p class="text-white/60 text-xs mt-2">
                    <?= $totalFacturado > 0 ? round($totalCobrado / $totalFacturado * 100, 1) : 0 ?>% del total facturado
                </p>
            </div>
            <div class="bg-gradient-to-br from-orange-500 to-red-500 text-white rounded-2xl p-5 shadow-lg shadow-orange-500/25">
                <p class="text-white/70 text-xs font-medium mb-1">Por cobrar</p>
                <p class="text-3xl font-black leading-none">$<?= number_format($porCobrar, 0, ',', '.') ?></p>
                <p class="text-white/60 text-xs mt-2">
                    Mora acumulada: $<?= number_format($montos['mora'], 0, ',', '.') ?>
                </p>
            </div>
        </div>

        <!-- Distribución por estado -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
            <h2 class="font-bold text-dark mb-5">Distribución de facturas</h2>
            <?php
            $distItems = [
                ['label'=>'Pagadas',    'count'=>$stats['pagado'],    'monto'=>$montos['pagado'],    'color'=>'bg-success',  'text'=>'text-success',  'bg'=>'bg-green-50',   'ring'=>'text-green-700'],
                ['label'=>'Pendientes', 'count'=>$stats['pendiente'], 'monto'=>$montos['pendiente'], 'color'=>'bg-warning',  'text'=>'text-warning',  'bg'=>'bg-yellow-50',  'ring'=>'text-yellow-700'],
                ['label'=>'En mora',    'count'=>$stats['mora'],      'monto'=>$montos['mora'],      'color'=>'bg-danger',   'text'=>'text-danger',   'bg'=>'bg-red-50',     'ring'=>'text-red-700'],
            ];
            $totalCount = array_sum(array_column($distItems, 'count'));
            foreach ($distItems as $item):
                $pct = $totalCount > 0 ? round($item['count'] / $totalCount * 100) : 0;
            ?>
            <div class="mb-5">
                <div class="flex items-center justify-between mb-1.5">
                    <div class="flex items-center gap-2">
                        <div class="w-2.5 h-2.5 rounded-full <?= $item['color'] ?>"></div>
                        <span class="text-sm text-slate-700"><?= $item['label'] ?></span>
                        <span class="<?= $item['bg'] ?> <?= $item['ring'] ?> text-xs font-bold px-1.5 py-0.5 rounded-full">
                            <?= $item['count'] ?>
                        </span>
                    </div>
                    <span class="text-sm font-bold <?= $item['text'] ?>">$<?= number_format($item['monto'], 0, ',', '.') ?></span>
                </div>
                <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                    <div class="h-full <?= $item['color'] ?> rounded-full transition-all" style="width:<?= $pct ?>%"></div>
                </div>
                <p class="text-xs text-slate-400 mt-0.5 text-right"><?= $pct ?>% del total</p>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Tarifas vigentes -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
            <h2 class="font-bold text-dark mb-5">Tarifas vigentes</h2>
            <div class="space-y-3">
                <?php
                $tarifas = [
                    ['icon'=>'fa-building',       'label'=>'Administración',    'value'=>$cargoAdmin,  'color'=>'text-primary',  'bg'=>'bg-blue-50'],
                    ['icon'=>'fa-car',             'label'=>'Parqueadero carro', 'value'=>$tarifaCarro, 'color'=>'text-slate-600','bg'=>'bg-slate-50'],
                    ['icon'=>'fa-motorcycle',      'label'=>'Parqueadero moto',  'value'=>$tarifaMoto,  'color'=>'text-slate-600','bg'=>'bg-slate-50'],
                    ['icon'=>'fa-square-parking',  'label'=>'Parqueadero mixto', 'value'=>$tarifaAmbos, 'color'=>'text-slate-600','bg'=>'bg-slate-50'],
                ];
                foreach ($tarifas as $t): ?>
                <div class="flex items-center justify-between p-3 <?= $t['bg'] ?> rounded-xl">
                    <div class="flex items-center gap-2.5">
                        <i class="fa-solid <?= $t['icon'] ?> <?= $t['color'] ?> w-4 text-center"></i>
                        <span class="text-sm text-slate-600"><?= $t['label'] ?></span>
                    </div>
                    <span class="text-sm font-bold text-dark">$<?= number_format($t['value'], 0, ',', '.') ?>/mes</span>
                </div>
                <?php endforeach; ?>
                <div class="flex items-center justify-between p-3 bg-orange-50 rounded-xl">
                    <div class="flex items-center gap-2.5">
                        <i class="fa-solid fa-percent text-warning w-4 text-center"></i>
                        <span class="text-sm text-slate-600">Tasa mora mensual</span>
                    </div>
                    <span class="text-sm font-bold text-warning"><?= number_format($tasaMora * 100, 2) ?>%</span>
                </div>
            </div>
        </div>
    </div>

    <!-- ═══ DESGLOSE POR CONCEPTO (año en curso) ═══ -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden mb-6">
        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100">
            <div>
                <h2 class="font-bold text-dark">Desglose por concepto</h2>
                <p class="text-xs text-slate-400 mt-0.5">Año <?= date('Y') ?> · 1 ene → <?= habbit_fecha_es('d M') ?></p>
            </div>
            <div class="flex gap-2">
                <a href="reporte.php"
                   class="text-xs px-3 py-1.5 rounded-lg bg-primary/10 text-primary hover:bg-primary/20 font-medium transition">
                    <i class="fa-solid fa-chart-bar mr-1"></i> Ver detalle
                </a>
                <a href="exportar.php?format=excel&desde=<?= date('Y-01-01') ?>&hasta=<?= date('Y-m-d') ?>"
                   class="text-xs px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100 font-medium transition">
                    <i class="fa-solid fa-file-excel mr-1"></i> Excel
                </a>
                <a href="exportar.php?format=csv&desde=<?= date('Y-01-01') ?>&hasta=<?= date('Y-m-d') ?>"
                   class="text-xs px-3 py-1.5 rounded-lg bg-success/10 text-success hover:bg-success/20 font-medium transition">
                    <i class="fa-solid fa-download mr-1"></i> CSV
                </a>
            </div>
        </div>

        <?php include_once __DIR__ . '/../layouts/_tabla_por_concepto.php';
        habbit_vista_tabla_por_concepto($reporte, (float) $totalReporte, 'TOTAL ' . date('Y')); ?>
    </div>

    <!-- ═══ ACCESOS RÁPIDOS ═══ -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <button type="button" onclick="toggleModal('modalMorosidad')"
                class="bg-white border border-slate-100 hover:border-danger rounded-2xl p-5 flex items-center gap-4 shadow-sm hover:shadow-md transition group text-left w-full">
            <div class="w-12 h-12 rounded-2xl bg-danger/10 flex items-center justify-center flex-shrink-0 group-hover:bg-danger/20 transition">
                <i class="fa-solid fa-chart-line text-danger text-lg"></i>
            </div>
            <div>
                <p class="font-semibold text-dark text-sm">Monitor de morosidad</p>
                <p class="text-xs text-slate-400 mt-0.5">Residentes con deudas</p>
            </div>
            <span class="bg-danger/10 text-danger text-sm font-bold px-3 py-1.5 rounded-full ml-auto">
                <?= count($morosidad) ?>
            </span>
        </button>
        <a href="reporte.php"
           class="bg-white border border-slate-100 hover:border-primary rounded-2xl p-5 flex items-center gap-4 shadow-sm hover:shadow-md transition group">
            <div class="w-12 h-12 rounded-2xl bg-primary/10 flex items-center justify-center flex-shrink-0 group-hover:bg-primary/20 transition">
                <i class="fa-solid fa-chart-bar text-primary text-lg"></i>
            </div>
            <div>
                <p class="font-semibold text-dark text-sm">Reportes financieros</p>
                <p class="text-xs text-slate-400 mt-0.5">Filtrar por período y exportar en CSV, PDF o Excel</p>
            </div>
            <i class="fa-solid fa-chevron-right text-slate-300 ml-auto group-hover:text-primary transition"></i>
        </a>
        <a href="exportar.php?format=pdf&desde=<?= date('Y-01-01') ?>&hasta=<?= date('Y-m-d') ?>"
           class="bg-white border border-slate-100 hover:border-danger rounded-2xl p-5 flex items-center gap-4 shadow-sm hover:shadow-md transition group">
            <div class="w-12 h-12 rounded-2xl bg-red-50 flex items-center justify-center flex-shrink-0 group-hover:bg-red-100 transition">
                <i class="fa-solid fa-file-pdf text-danger text-lg"></i>
            </div>
            <div>
                <p class="font-semibold text-dark text-sm">Generar PDF del año</p>
                <p class="text-xs text-slate-400 mt-0.5">Reporte <?= date('Y') ?> listo para imprimir</p>
            </div>
            <i class="fa-solid fa-chevron-right text-slate-300 ml-auto group-hover:text-danger transition"></i>
        </a>
        <a href="exportar.php?format=excel&desde=<?= date('Y-01-01') ?>&hasta=<?= date('Y-m-d') ?>"
           class="bg-white border border-slate-100 hover:border-emerald-500 rounded-2xl p-5 flex items-center gap-4 shadow-sm hover:shadow-md transition group">
            <div class="w-12 h-12 rounded-2xl bg-emerald-50 flex items-center justify-center flex-shrink-0 group-hover:bg-emerald-100 transition">
                <i class="fa-solid fa-file-excel text-emerald-600 text-lg"></i>
            </div>
            <div>
                <p class="font-semibold text-dark text-sm">Generar Excel del año</p>
                <p class="text-xs text-slate-400 mt-0.5">Datos <?= date('Y') ?> para analizar</p>
            </div>
            <i class="fa-solid fa-chevron-right text-slate-300 ml-auto group-hover:text-emerald-600 transition"></i>
        </a>
    </div>

</main>

<?php include_once __DIR__ . '/../layouts/_monitor_morosidad.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"
        integrity="sha384-NrKB+u6Ts6AtkIhwPixiKTzgSKNblyhlk0Sohlgar9UHUBzai/sgnNNWWd291xqt"
        crossorigin="anonymous"></script>
<script>
// Cerrar el monitor de morosidad al hacer clic fuera del recuadro
document.getElementById('modalMorosidad')?.addEventListener('click', e => {
    if (e.target === e.currentTarget) toggleModal('modalMorosidad');
});
(function () {
    Chart.defaults.font.family = 'Inter, system-ui, sans-serif';
    Chart.defaults.color       = '#94a3b8';

    const fmt = v => '$' + Number(v).toLocaleString('es-CO');

    // Las dos gráficas son barras con la misma configuración: solo cambian el lienzo, las
    // etiquetas y las series ([nombre, datos, color]).
    function graficaBarras(idLienzo, etiquetas, series) {
        const lienzo = document.getElementById(idLienzo);
        if (!lienzo) return;
        new Chart(lienzo, {
            type: 'bar',
            data: {
                labels: etiquetas,
                datasets: series.map(([label, data, backgroundColor]) => (
                    { label, data, backgroundColor, borderRadius: 4, borderSkipped: false }
                ))
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: { label: ctx => ' ' + ctx.dataset.label + ': ' + fmt(ctx.parsed.y) }
                    }
                },
                scales: {
                    x: { grid: { display: false }, border: { display: false } },
                    y: {
                        border: { display: false },
                        grid: { color: '#f1f5f9' },
                        ticks: { callback: v => '$' + (v >= 1e6 ? (v/1e6).toFixed(1)+'M' : (v/1e3).toFixed(0)+'k') }
                    }
                }
            }
        });
    }

    // ── Recaudo mensual ────────────────────────────────────────────
    graficaBarras('chartMensual', <?= $jsonMeses ?>, [
        ['Cobrado', <?= $jsonCobrado ?>, '#38b6ff'],
        ['Mora',    <?= $jsonMora ?>,    '#f87171'],
    ]);

    // ── Mora por torre ─────────────────────────────────────────────
    graficaBarras('chartTorres', <?= $jsonTorres ?>, [
        ['Cobrado',   <?= $jsonTorreCob ?>,  '#22c55e'],
        ['Pendiente', <?= $jsonTorrePend ?>, '#fbbf24'],
        ['Mora',      <?= $jsonTorreMora ?>, '#f87171'],
    ]);
})();
</script>

</div></body></html>
