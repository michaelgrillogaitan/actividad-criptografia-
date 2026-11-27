<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/FacturaModel.php';
require_once __DIR__ . '/../../services/XlsxWriter.php';

Auth::requerir(['contador', 'administrador']);

$fm     = new FacturaModel();
$desde  = filter_input(INPUT_GET, 'desde', FILTER_SANITIZE_SPECIAL_CHARS) ?? date('Y-01-01');
$hasta  = filter_input(INPUT_GET, 'hasta', FILTER_SANITIZE_SPECIAL_CHARS) ?? date('Y-m-d');
$format = filter_input(INPUT_GET, 'format', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'csv';
$tab    = filter_input(INPUT_GET, 'tab',    FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
$estado = filter_input(INPUT_GET, 'estado', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
// Tab válido: concepto | torre | detalle. Vacío => reporte completo (todas las secciones).

if (!in_array($estado, ['', 'pagado', 'pendiente', 'mora'], true)) $estado = '';

$porConcepto = $fm->getReporteFinanciero($desde, $hasta);
$porTorre    = $fm->getReportePorTorre($desde, $hasta);
$detalle     = $fm->getFacturasDetallePeriodo($desde, $hasta, $estado);
$resumen     = $fm->getReporteResumenPeriodo($desde, $hasta);

$periodoLabel = date('d/m/Y', strtotime($desde)) . ' – ' . date('d/m/Y', strtotime($hasta));
$fileBase     = 'reporte_habbit_' . $desde . '_' . $hasta;

// ── Excel (.xlsx — 3 hojas) ──────────────────────────────────────────
if ($format === 'excel') {
    $xlsx = new XlsxWriter();

    $exportarTodo = !in_array($tab, ['concepto', 'torre', 'detalle'], true);

    // Hoja 1: Por Concepto
    if ($exportarTodo || $tab === 'concepto') {
        $xlsx->addSheet('Por Concepto');
        $xlsx->setColumnTypes(['string', 'string', 'number', 'currency', 'currency', 'currency']);
        $xlsx->addRow(['Reporte Financiero – Habbit'], bold: true);
        $xlsx->addRow(['Período: ' . $periodoLabel]);
        $xlsx->addRow([]);
        $xlsx->addRow(['Concepto', 'Tipo', 'Facturas', 'Base ($)', 'Mora ($)', 'Total ($)'], bold: true);

        $sBase = $sMora = $sTotal = 0;
        foreach ($porConcepto as $r) {
            $xlsx->addRow([
                $r['concepto'],
                $r['tipo'],
                (int)   $r['cantidad'],
                (float) $r['base'],
                (float) $r['mora'],
                (float) $r['total_general'],
            ]);
            $sBase  += $r['base'];
            $sMora  += $r['mora'];
            $sTotal += $r['total_general'];
        }
        $xlsx->addRow(['TOTAL', '', '', (float)$sBase, (float)$sMora, (float)$sTotal], bold: true);
    }

    // Hoja 2: Por Torre
    if ($exportarTodo || $tab === 'torre') {
        $xlsx->addSheet('Por Torre');
        $xlsx->setColumnTypes(['string', 'number', 'number', 'currency', 'currency', 'currency', 'currency']);
        $xlsx->addRow(['Torre', 'Aptos', 'Facturas', 'Facturado ($)', 'Cobrado ($)', 'Por Cobrar ($)', 'Mora ($)'], bold: true);

        $tAptos = $tFacts = $tFacturado = $tCob = $tPorC = $tMora2 = 0;
        foreach ($porTorre as $t) {
            $xlsx->addRow([
                $t['torre'],
                (int)   $t['aptos'],
                (int)   ($t['facturas'] ?: 0),
                (float) $t['total_facturado'],
                (float) $t['cobrado'],
                (float) $t['por_cobrar'],
                (float) $t['mora'],
            ]);
            $tAptos     += (int)   $t['aptos'];
            $tFacts     += (int)   ($t['facturas'] ?: 0);
            $tFacturado += (float) $t['total_facturado'];
            $tCob       += (float) $t['cobrado'];
            $tPorC      += (float) $t['por_cobrar'];
            $tMora2     += (float) $t['mora'];
        }
        $xlsx->addRow(['TOTAL', $tAptos, $tFacts, (float)$tFacturado, (float)$tCob, (float)$tPorC, (float)$tMora2], bold: true);
    }

    // Hoja 3: Facturas individuales
    if ($exportarTodo || $tab === 'detalle') {
        $xlsx->addSheet('Detalle Facturas');
        $xlsx->setColumnTypes(['string', 'string', 'string', 'string', 'string', 'string', 'string', 'currency', 'currency', 'string']);
        $xlsx->addRow(['Residente', 'Torre', 'Apto', 'Concepto', 'Período', 'Vence', 'Pagada', 'Total ($)', 'Mora ($)', 'Estado'], bold: true);

        foreach ($detalle as $f) {
            $xlsx->addRow([
                $f['nombre'] . ' ' . $f['apellido'],
                $f['torre'],
                $f['apartamento'],
                $f['concepto'],
                date('m/Y', strtotime($f['periodo'])),
                date('d/m/Y', strtotime($f['fecha_limite'])),
                !empty($f['fecha_pago']) ? date('d/m/Y', strtotime($f['fecha_pago'])) : '',
                (float) $f['total'],
                (float) $f['mora_acumulada'],
                ucfirst($f['estado']),
            ]);
        }
        if (!empty($detalle)) {
            $xlsx->addRow([
                'TOTAL (' . count($detalle) . ' registros)',
                '', '', '', '', '', '',
                (float) array_sum(array_column($detalle, 'total')),
                (float) array_sum(array_column($detalle, 'mora_acumulada')),
                '',
            ], bold: true);
        }
    }

    $xlsx->download($fileBase . '.xlsx');
}

// ── CSV (respeta el tab activo) ──────────────────────────────────────
if ($format === 'csv') {
    $tabCsv  = in_array($tab, ['torre', 'detalle'], true) ? $tab : 'concepto';
    $filename = $fileBase . '_' . $tabCsv . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');

    $out = fopen('php://output', 'w');
    if ($out === false) { exit; }
    fputs($out, "\xEF\xBB\xBF"); // BOM para Excel en español

    if ($tabCsv === 'torre') {
        fputcsv($out, ['Torre', 'Aptos', 'Facturas', 'Facturado ($)', 'Cobrado ($)', 'Por Cobrar ($)', 'Mora ($)', '% Cobrado'], ';');
        $totT = $totC = $totP = $totM = 0;
        foreach ($porTorre as $t) {
            $pct = (float)$t['total_facturado'] > 0
                ? round((float)$t['cobrado'] / (float)$t['total_facturado'] * 100, 1)
                : 0;
            fputcsv($out, [
                $t['torre'],
                $t['aptos'],
                $t['facturas'] ?: 0,
                number_format($t['total_facturado'], 2, ',', '.'),
                number_format($t['cobrado'],         2, ',', '.'),
                number_format($t['por_cobrar'],      2, ',', '.'),
                number_format($t['mora'],            2, ',', '.'),
                $pct . '%',
            ], ';');
            $totT += $t['total_facturado'];
            $totC += $t['cobrado'];
            $totP += $t['por_cobrar'];
            $totM += $t['mora'];
        }
        fputcsv($out, ['TOTAL', '', '', number_format($totT,2,',','.'), number_format($totC,2,',','.'), number_format($totP,2,',','.'), number_format($totM,2,',','.'), ''], ';');

    } elseif ($tabCsv === 'detalle') {
        fputcsv($out, ['Residente', 'Torre', 'Apto', 'Concepto', 'Período', 'Vence', 'Pagada', 'Total ($)', 'Mora ($)', 'Estado'], ';');
        foreach ($detalle as $f) {
            fputcsv($out, [
                $f['nombre'] . ' ' . $f['apellido'],
                $f['torre'],
                $f['apartamento'],
                $f['concepto'],
                date('m/Y', strtotime($f['periodo'])),
                date('d/m/Y', strtotime($f['fecha_limite'])),
                !empty($f['fecha_pago']) ? date('d/m/Y', strtotime($f['fecha_pago'])) : '',
                number_format($f['total'],          2, ',', '.'),
                number_format($f['mora_acumulada'], 2, ',', '.'),
                $f['estado'],
            ], ';');
        }
        if (!empty($detalle)) {
            fputcsv($out, [
                'TOTAL (' . count($detalle) . ')', '', '', '', '', '', '',
                number_format(array_sum(array_column($detalle, 'total')),          2, ',', '.'),
                number_format(array_sum(array_column($detalle, 'mora_acumulada')), 2, ',', '.'),
                '',
            ], ';');
        }

    } else {
        // Tab concepto (por defecto)
        fputcsv($out, ['Concepto', 'Tipo', 'Facturas', 'Base ($)', 'Mora ($)', 'Total ($)'], ';');
        $sumBase = $sumMora = $sumTotal = 0;
        foreach ($porConcepto as $row) {
            fputcsv($out, [
                $row['concepto'],
                $row['tipo'],
                $row['cantidad'],
                number_format($row['base'],          2, ',', '.'),
                number_format($row['mora'],          2, ',', '.'),
                number_format($row['total_general'], 2, ',', '.'),
            ], ';');
            $sumBase  += $row['base'];
            $sumMora  += $row['mora'];
            $sumTotal += $row['total_general'];
        }
        fputcsv($out, ['TOTAL', '', '', number_format($sumBase,2,',','.'), number_format($sumMora,2,',','.'), number_format($sumTotal,2,',','.')], ';');
    }

    fclose($out);
    exit;
}

// ── PDF (HTML imprimible con window.print) ─────────────────────────
if ($format === 'pdf') {
    $totalGeneral  = (float)($resumen['total_facturado'] ?? 0);
    $totalCobrado  = (float)($resumen['total_cobrado']   ?? 0);
    $porCobrar     = (float)($resumen['por_cobrar']      ?? 0);
    $moraTotal     = (float)($resumen['mora_total']       ?? 0);
    $cantFacturas  = (int)  ($resumen['total_facturas']   ?? 0);
    $pctCobrado    = $totalGeneral > 0 ? round($totalCobrado / $totalGeneral * 100, 1) : 0;
    $exportarTodo  = !in_array($tab, ['concepto', 'torre', 'detalle'], true);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte Financiero – Habbit</title>
    <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/logos/FAVICON.png?v=3">
    <style>
        * { margin:0; padding:0; box-sizing:border-box; }
        body { font-family:'Segoe UI',Arial,sans-serif; font-size:12px; color:#1e293b; padding:28px; }
        /* Header */
        .header { display:flex; align-items:center; justify-content:space-between; margin-bottom:20px; padding-bottom:14px; border-bottom:2px solid #38b6ff; }
        .logo { font-size:18px; font-weight:900; color:#1e293b; }
        .logo span { color:#38b6ff; }
        .meta { text-align:right; color:#64748b; font-size:10px; line-height:1.6; }
        /* KPIs */
        .kpi-row { display:grid; grid-template-columns:repeat(4,1fr); gap:10px; margin-bottom:18px; }
        .kpi { background:#f8fafc; border-radius:8px; padding:12px 14px; border-left:3px solid #38b6ff; }
        .kpi.green { border-color:#3bc155; }
        .kpi.yellow { border-color:#f59e0b; }
        .kpi.red { border-color:#ef4444; }
        .kpi-label { font-size:9px; color:#94a3b8; text-transform:uppercase; letter-spacing:.04em; margin-bottom:4px; }
        .kpi-value { font-size:16px; font-weight:900; color:#1e293b; }
        .kpi.green .kpi-value { color:#16a34a; }
        .kpi.yellow .kpi-value { color:#d97706; }
        .kpi.red .kpi-value { color:#dc2626; }
        /* Tables */
        .section-title { font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:#64748b; margin:18px 0 8px; padding-bottom:4px; border-bottom:1px solid #e2e8f0; }
        table { width:100%; border-collapse:collapse; margin-bottom:8px; font-size:11px; }
        th { background:#1e293b; color:#fff; padding:7px 10px; text-align:left; font-size:10px; text-transform:uppercase; letter-spacing:.04em; white-space:nowrap; }
        th.r, td.r { text-align:right; }
        th.c, td.c { text-align:center; }
        td { padding:7px 10px; border-bottom:1px solid #f1f5f9; }
        tbody tr:nth-child(even) td { background:#f8fafc; }
        tfoot td { background:#f1f5f9; font-weight:700; border-top:2px solid #cbd5e1; }
        .badge { display:inline-block; padding:1px 6px; border-radius:99px; font-size:9px; font-weight:600; }
        .b-pagado    { background:#dcfce7; color:#16a34a; }
        .b-pendiente { background:#fef9c3; color:#ca8a04; }
        .b-mora      { background:#fee2e2; color:#dc2626; }
        .b-multa     { background:#fef3c7; color:#d97706; }
        .b-parq      { background:#ede9fe; color:#7c3aed; }
        .b-other     { background:#f1f5f9; color:#64748b; }
        /* Footer */
        .footer { margin-top:20px; text-align:center; color:#94a3b8; font-size:9px; }
        .no-print { margin-top:18px; text-align:center; }
        @media print { .no-print { display:none; } body { padding:12px; } }
    </style>
</head>
<body>

<div class="header">
    <div class="logo">Habbit <span>· Gestión Residencial</span></div>
    <div class="meta">
        <strong>Reporte Financiero</strong><br>
        Período: <?= $periodoLabel ?><br>
        Generado: <?= date('d/m/Y H:i') ?> · <?= $cantFacturas ?> facturas
    </div>
</div>

<!-- KPIs -->
<div class="kpi-row">
    <div class="kpi">
        <div class="kpi-label">Total facturado</div>
        <div class="kpi-value">$<?= number_format($totalGeneral, 0, ',', '.') ?></div>
    </div>
    <div class="kpi green">
        <div class="kpi-label">Cobrado (<?= $pctCobrado ?>%)</div>
        <div class="kpi-value">$<?= number_format($totalCobrado, 0, ',', '.') ?></div>
    </div>
    <div class="kpi yellow">
        <div class="kpi-label">Por cobrar</div>
        <div class="kpi-value">$<?= number_format($porCobrar, 0, ',', '.') ?></div>
    </div>
    <div class="kpi red">
        <div class="kpi-label">Mora acumulada</div>
        <div class="kpi-value">$<?= number_format($moraTotal, 0, ',', '.') ?></div>
    </div>
</div>

<!-- Por Concepto -->
<?php if (($exportarTodo || $tab === 'concepto') && !empty($porConcepto)): ?>
<p class="section-title">Desglose por Concepto</p>
<table>
    <thead>
        <tr>
            <th>Concepto</th>
            <th>Tipo</th>
            <th class="c">Facturas</th>
            <th class="r">Base</th>
            <th class="r">Mora</th>
            <th class="r">Total</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($porConcepto as $r):
            $tipoBadge = match($r['tipo']) {
                'multa'       => 'b-multa',
                'parqueadero' => 'b-parq',
                default       => 'b-other',
            };
        ?>
        <tr>
            <td><?= htmlspecialchars($r['concepto']) ?></td>
            <td><span class="badge <?= $tipoBadge ?>"><?= htmlspecialchars($r['tipo']) ?></span></td>
            <td class="c"><?= $r['cantidad'] ?></td>
            <td class="r">$<?= number_format($r['base'],0,',','.') ?></td>
            <td class="r" style="color:<?= $r['mora']>0?'#dc2626':'#94a3b8' ?>">$<?= number_format($r['mora'],0,',','.') ?></td>
            <td class="r"><strong>$<?= number_format($r['total_general'],0,',','.') ?></strong></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
    <tfoot>
        <tr>
            <td colspan="3">TOTAL</td>
            <td class="r">$<?= number_format(array_sum(array_column($porConcepto,'base')),0,',','.') ?></td>
            <td class="r" style="color:#dc2626">$<?= number_format(array_sum(array_column($porConcepto,'mora')),0,',','.') ?></td>
            <td class="r">$<?= number_format($totalGeneral,0,',','.') ?></td>
        </tr>
    </tfoot>
</table>
<?php endif; ?>

<!-- Por Torre -->
<?php if (($exportarTodo || $tab === 'torre') && !empty($porTorre)): ?>
<p class="section-title">Desglose por Torre</p>
<table>
    <thead>
        <tr>
            <th>Torre</th>
            <th class="c">Aptos</th>
            <th class="c">Facturas</th>
            <th class="r">Facturado</th>
            <th class="r">Cobrado</th>
            <th class="r">Por Cobrar</th>
            <th class="r">Mora</th>
            <th class="r">% Cob.</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($porTorre as $t):
            $pctCob = (float)$t['total_facturado']>0
                ? round((float)$t['cobrado']/(float)$t['total_facturado']*100)
                : 0;
        ?>
        <tr>
            <td><strong><?= htmlspecialchars($t['torre']) ?></strong></td>
            <td class="c"><?= $t['aptos'] ?></td>
            <td class="c"><?= $t['facturas'] ?: '–' ?></td>
            <td class="r">$<?= number_format($t['total_facturado'],0,',','.') ?></td>
            <td class="r" style="color:#16a34a">$<?= number_format($t['cobrado'],0,',','.') ?></td>
            <td class="r" style="color:<?= $t['por_cobrar']>0?'#d97706':'#94a3b8' ?>">$<?= number_format($t['por_cobrar'],0,',','.') ?></td>
            <td class="r" style="color:<?= $t['mora']>0?'#dc2626':'#94a3b8' ?>">$<?= number_format($t['mora'],0,',','.') ?></td>
            <td class="r"><?= $pctCob ?>%</td>
        </tr>
        <?php endforeach; ?>
    </tbody>
    <tfoot>
        <?php
        $ttFact = array_sum(array_column($porTorre,'total_facturado'));
        $ttCob  = array_sum(array_column($porTorre,'cobrado'));
        $ttPor  = array_sum(array_column($porTorre,'por_cobrar'));
        $ttMor  = array_sum(array_column($porTorre,'mora'));
        $ttPct  = $ttFact>0 ? round($ttCob/$ttFact*100) : 0;
        ?>
        <tr>
            <td colspan="3">TOTAL</td>
            <td class="r">$<?= number_format($ttFact,0,',','.') ?></td>
            <td class="r" style="color:#16a34a">$<?= number_format($ttCob,0,',','.') ?></td>
            <td class="r" style="color:#d97706">$<?= number_format($ttPor,0,',','.') ?></td>
            <td class="r" style="color:#dc2626">$<?= number_format($ttMor,0,',','.') ?></td>
            <td class="r"><?= $ttPct ?>%</td>
        </tr>
    </tfoot>
</table>
<?php endif; ?>

<?php if ($tab === 'detalle'): ?>
<p class="section-title">Facturas individuales <?= $estado ? '(' . htmlspecialchars($estado) . ')' : '' ?></p>
<table>
    <thead>
        <tr>
            <th>Residente</th>
            <th>Unidad</th>
            <th>Concepto</th>
            <th>Período</th>
            <th>Vence</th>
            <th>Pagada</th>
            <th class="r">Total</th>
            <th class="r">Mora</th>
            <th class="c">Estado</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($detalle as $f):
            $badge = match($f['estado']) {
                'pagado'  => 'b-pagado',
                'mora'    => 'b-mora',
                default   => 'b-pendiente',
            };
        ?>
        <tr>
            <td><?= htmlspecialchars($f['nombre'] . ' ' . $f['apellido']) ?></td>
            <td><?= htmlspecialchars($f['torre'] . ' – ' . $f['apartamento']) ?></td>
            <td><?= htmlspecialchars($f['concepto']) ?></td>
            <td><?= date('m/Y', strtotime($f['periodo'])) ?></td>
            <td><?= date('d/m/Y', strtotime($f['fecha_limite'])) ?></td>
            <td><?= !empty($f['fecha_pago']) ? date('d/m/Y', strtotime($f['fecha_pago'])) : '—' ?></td>
            <td class="r">$<?= number_format($f['total'], 0, ',', '.') ?></td>
            <td class="r" style="color:<?= $f['mora_acumulada']>0?'#dc2626':'#94a3b8' ?>">$<?= number_format($f['mora_acumulada'], 0, ',', '.') ?></td>
            <td class="c"><span class="badge <?= $badge ?>"><?= htmlspecialchars($f['estado']) ?></span></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
    <tfoot>
        <tr>
            <td colspan="6">TOTAL (<?= count($detalle) ?> registros)</td>
            <td class="r">$<?= number_format(array_sum(array_column($detalle, 'total')), 0, ',', '.') ?></td>
            <td class="r" style="color:#dc2626">$<?= number_format(array_sum(array_column($detalle, 'mora_acumulada')), 0, ',', '.') ?></td>
            <td></td>
        </tr>
    </tfoot>
</table>
<?php endif; ?>
<div class="footer">Habbit &copy; <?= date('Y') ?> &middot; Reporte generado automáticamente</div>

<div class="no-print">
    <button onclick="window.print()"
            style="background:#38b6ff;color:white;border:none;padding:9px 22px;border-radius:8px;font-size:13px;cursor:pointer;font-weight:600;">
        Imprimir / Guardar PDF
    </button>
    <a href="reporte.php" style="margin-left:12px;color:#64748b;font-size:12px;">← Volver</a>
</div>

<script>
    if (window.history.length > 1) { setTimeout(() => window.print(), 500); }
</script>
</body>
</html>
<?php
    exit;
}

// Si format no es reconocido, redirige
header('Location: ' . BASE_URL . 'views/contador/reporte.php');
exit;
