<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/FacturaModel.php';

Auth::requerir('contador');

$fm     = new FacturaModel();
$desde  = filter_input(INPUT_GET, 'desde', FILTER_SANITIZE_SPECIAL_CHARS) ?? date('Y-01-01');
$hasta  = filter_input(INPUT_GET, 'hasta', FILTER_SANITIZE_SPECIAL_CHARS) ?? date('Y-m-d');
$format = filter_input(INPUT_GET, 'format', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'csv';
$datos  = $fm->getReporteFinanciero($desde, $hasta);

// ── CSV ─────────────────────────────────────────────────────────────
if ($format === 'csv') {
    $filename = 'reporte_habbit_' . $desde . '_' . $hasta . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');

    $out = fopen('php://output', 'w');
    if ($out === false) { exit; }
    // BOM para Excel en español
    fputs($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Concepto', 'Tipo', 'Facturas', 'Base ($)', 'Mora ($)', 'Total ($)'], ';');

    $sumBase = $sumMora = $sumTotal = 0;
    foreach ($datos as $row) {
        fputcsv($out, [
            $row['concepto'],
            $row['tipo'],
            $row['cantidad'],
            number_format($row['base'],         2, ',', '.'),
            number_format($row['mora'],         2, ',', '.'),
            number_format($row['total_general'],2, ',', '.'),
        ], ';');
        $sumBase  += $row['base'];
        $sumMora  += $row['mora'];
        $sumTotal += $row['total_general'];
    }
    fputcsv($out, ['TOTAL', '', '', number_format($sumBase,2,',','.'), number_format($sumMora,2,',','.'), number_format($sumTotal,2,',','.')], ';');
    fclose($out);
    exit;
}

// ── PDF (HTML imprimible con window.print) ─────────────────────────
if ($format === 'pdf') {
    $totalGeneral = array_sum(array_column($datos, 'total_general'));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte Habbit</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', sans-serif; font-size: 12px; color: #1e293b; padding: 30px; }
        .header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 2px solid #38b6ff; }
        .logo { font-size: 20px; font-weight: 900; color: #1e293b; }
        .logo span { color: #38b6ff; }
        .meta { text-align: right; color: #64748b; font-size: 11px; }
        .kpi-row { display: grid; grid-template-columns: repeat(3,1fr); gap: 12px; margin-bottom: 20px; }
        .kpi { background: #f8fafc; border-radius: 10px; padding: 14px; border-left: 4px solid #38b6ff; }
        .kpi.green { border-color: #3bc155; }
        .kpi.red   { border-color: #ef4444; }
        .kpi p:first-child { font-size: 10px; color: #94a3b8; margin-bottom: 4px; }
        .kpi p:last-child  { font-size: 18px; font-weight: 900; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th { background: #1e293b; color: white; padding: 8px 12px; text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .05em; }
        td { padding: 8px 12px; border-bottom: 1px solid #f1f5f9; }
        tr:hover td { background: #f8fafc; }
        tfoot td { background: #f1f5f9; font-weight: 700; border-top: 2px solid #cbd5e1; }
        .footer { margin-top: 24px; text-align: center; color: #94a3b8; font-size: 10px; }
        @media print {
            body { padding: 15px; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="logo">Habbit <span>· Gestión Residencial</span></div>
        <div class="meta">
            <p><strong>Reporte Financiero</strong></p>
            <p>Período: <?= date('d/m/Y', strtotime($desde)) ?> – <?= date('d/m/Y', strtotime($hasta)) ?></p>
            <p>Generado: <?= date('d/m/Y H:i') ?></p>
        </div>
    </div>

    <div class="kpi-row">
        <div class="kpi">
            <p>Total facturado</p>
            <p>$<?= number_format($totalGeneral, 0, ',', '.') ?></p>
        </div>
        <div class="kpi green">
            <p>Conceptos</p>
            <p><?= count($datos) ?></p>
        </div>
        <div class="kpi red">
            <p>Mora total</p>
            <p>$<?= number_format(array_sum(array_column($datos, 'mora')), 0, ',', '.') ?></p>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Concepto</th>
                <th>Tipo</th>
                <th style="text-align:center">Facturas</th>
                <th style="text-align:right">Base</th>
                <th style="text-align:right">Mora</th>
                <th style="text-align:right">Total</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($datos as $r): ?>
            <tr>
                <td><?= htmlspecialchars($r['concepto']) ?></td>
                <td><?= htmlspecialchars($r['tipo']) ?></td>
                <td style="text-align:center"><?= $r['cantidad'] ?></td>
                <td style="text-align:right">$<?= number_format($r['base'],         0, ',', '.') ?></td>
                <td style="text-align:right;color:#ef4444">$<?= number_format($r['mora'],         0, ',', '.') ?></td>
                <td style="text-align:right;font-weight:700">$<?= number_format($r['total_general'],0, ',', '.') ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3">TOTAL</td>
                <td style="text-align:right">$<?= number_format(array_sum(array_column($datos,'base')),         0, ',', '.') ?></td>
                <td style="text-align:right">$<?= number_format(array_sum(array_column($datos,'mora')),         0, ',', '.') ?></td>
                <td style="text-align:right">$<?= number_format($totalGeneral,                                   0, ',', '.') ?></td>
            </tr>
        </tfoot>
    </table>

    <div class="footer">Habbit © <?= date('Y') ?> · Documento generado automáticamente</div>

    <div class="no-print" style="margin-top:20px; text-align:center;">
        <button onclick="window.print()"
                style="background:#38b6ff;color:white;border:none;padding:10px 24px;border-radius:10px;font-size:14px;cursor:pointer;font-weight:600;">
            🖨️ Imprimir / Guardar PDF
        </button>
        <a href="reporte.php" style="margin-left:12px;color:#64748b;font-size:13px;">← Volver</a>
    </div>

    <script>
        // Auto-abre el diálogo de impresión si viene de un botón
        if (window.history.length > 1) {
            setTimeout(() => window.print(), 500);
        }
    </script>
</body>
</html>
<?php
    exit;
}

// Si format no es válido, redirige al reporte
header('Location: ' . BASE_URL . 'views/contador/reporte.php');
exit;
