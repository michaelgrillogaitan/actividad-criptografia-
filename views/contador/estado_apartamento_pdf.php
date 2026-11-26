<?php
/**
 * Estado de cartera por apartamento en PDF (HTML imprimible).
 *
 * Mismo formato que views/titular/estado_pdf.php (el Estado de Cuenta del titular),
 * pero para el apartamento que el administrador elige en Cartera y Finanzas.
 * Respeta los interruptores «Incluir historial de pagos» e «Incluir cobros pendientes».
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/FacturaModel.php';

Auth::requerir(['administrador', 'contador']);
session_write_close();

$aptoId     = (int) (filter_input(INPUT_GET, 'apartamento_id', FILTER_VALIDATE_INT) ?: 0);
$historial  = filter_input(INPUT_GET, 'historial', FILTER_VALIDATE_INT);
$pendientes = filter_input(INPUT_GET, 'pendientes', FILTER_VALIDATE_INT);
$historial  = $historial  === null ? true : (bool) $historial;
$pendientes = $pendientes === null ? true : (bool) $pendientes;

if ($aptoId <= 0) {
    http_response_code(400);
    exit('Selecciona un apartamento para generar el estado de cartera.');
}

$fm = new FacturaModel();
$fm->actualizarMora();

$unidad = $fm->getApartamentoConTitular($aptoId);
if (!$unidad) {
    http_response_code(404);
    exit('El apartamento seleccionado no existe.');
}

$facturas = $fm->getByApartamento($aptoId);

// Los dos interruptores de la tarjeta: si se apaga uno, se omiten esas facturas.
if (!$historial || !$pendientes) {
    $facturas = array_values(array_filter($facturas, function ($f) use ($historial, $pendientes) {
        return $f['estado'] === 'pagado' ? $historial : $pendientes;
    }));
}

$nombre = trim((string) ($unidad['nombre'] ?? '') . ' ' . (string) ($unidad['apellido'] ?? ''));
if ($nombre === '' && !empty($facturas)) {
    $nombre = trim((string) ($facturas[0]['nombre'] ?? '') . ' ' . (string) ($facturas[0]['apellido'] ?? ''));
}
if ($nombre === '') {
    $nombre = 'Sin titular asignado';
}
$apto = trim((string) ($unidad['torre'] ?? '') . ' – Apto ' . (string) ($unidad['apartamento'] ?? ''));

$totalDeuda = array_sum(array_map(
    fn($f) => $f['estado'] !== 'pagado' ? (float) $f['total'] : 0,
    $facturas
));
$totalPagado = array_sum(array_map(
    fn($f) => $f['estado'] === 'pagado' ? (float) $f['total'] : 0,
    $facturas
));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Estado de Cuenta – Habbit</title>
    <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/logos/FAVICON.png?v=3">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', sans-serif; font-size: 12px; color: #1e293b; padding: 30px; }
        .header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 2px solid #38b6ff; }
        .logo { font-size: 20px; font-weight: 900; color: #1e293b; }
        .logo span { color: #38b6ff; }
        .meta { text-align: right; color: #64748b; font-size: 11px; line-height: 1.6; }
        .kpi-row { display: grid; grid-template-columns: repeat(3,1fr); gap: 12px; margin-bottom: 20px; }
        .kpi { background: #f8fafc; border-radius: 10px; padding: 14px; border-left: 4px solid #38b6ff; }
        .kpi.green { border-color: #22c55e; }
        .kpi.red   { border-color: #ef4444; }
        .kpi p:first-child { font-size: 10px; color: #94a3b8; margin-bottom: 4px; text-transform: uppercase; letter-spacing: .04em; }
        .kpi p:last-child  { font-size: 18px; font-weight: 900; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th { background: #1e293b; color: white; padding: 8px 12px; text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .05em; }
        td { padding: 8px 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
        tr:nth-child(even) td { background: #f8fafc; }
        tfoot td { background: #f1f5f9; font-weight: 700; border-top: 2px solid #cbd5e1; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 20px; font-size: 10px; font-weight: 700; text-transform: capitalize; }
        .badge-pagado    { background: #dcfce7; color: #15803d; }
        .badge-pendiente { background: #fef9c3; color: #854d0e; }
        .badge-mora      { background: #fee2e2; color: #b91c1c; }
        .footer { margin-top: 24px; text-align: center; color: #94a3b8; font-size: 10px; border-top: 1px solid #e2e8f0; padding-top: 12px; }
        .no-print { margin-top: 24px; text-align: center; }
        .btn-print { background: #38b6ff; color: white; border: none; padding: 10px 28px; border-radius: 10px; font-size: 14px; cursor: pointer; font-weight: 700; margin-right: 12px; }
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
            <p><strong>Estado de Cuenta</strong></p>
            <?php if ($apto !== ''): ?><p><?= htmlspecialchars($apto) ?></p><?php endif; ?>
            <p><?= htmlspecialchars($nombre) ?></p>
            <p>Generado: <?= date('d/m/Y H:i') ?></p>
        </div>
    </div>

    <div class="kpi-row">
        <div class="kpi">
            <p>Total facturas</p>
            <p><?= count($facturas) ?></p>
        </div>
        <div class="kpi green">
            <p>Total pagado</p>
            <p>$<?= number_format($totalPagado, 0, ',', '.') ?></p>
        </div>
        <div class="kpi red">
            <p>Saldo pendiente</p>
            <p>$<?= number_format($totalDeuda, 0, ',', '.') ?></p>
        </div>
    </div>

    <?php if (empty($facturas)): ?>
    <p style="text-align:center;color:#94a3b8;padding:40px 0">No hay facturas registradas para este apartamento.</p>
    <?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Período</th>
                <th>Concepto</th>
                <th>Vencimiento</th>
                <th>Fecha de pago</th>
                <th style="text-align:right">Base</th>
                <th style="text-align:right">Mora</th>
                <th style="text-align:right">Total</th>
                <th style="text-align:center">Estado</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($facturas as $f):
                $cls = match($f['estado']) {
                    'pagado'  => 'badge-pagado',
                    'mora'    => 'badge-mora',
                    default   => 'badge-pendiente',
                };
            ?>
            <tr>
                <td><?= habbit_fecha_es('M Y', $f['periodo']) ?></td>
                <td><?= htmlspecialchars($f['concepto']) ?></td>
                <td><?= date('d/m/Y', strtotime($f['fecha_limite'])) ?></td>
                <td><?= !empty($f['fecha_pago']) ? date('d/m/Y', strtotime($f['fecha_pago'])) : '—' ?></td>
                <td style="text-align:right">$<?= number_format($f['monto_base'],    0, ',', '.') ?></td>
                <td style="text-align:right;<?= $f['mora_acumulada'] > 0 ? 'color:#ef4444' : 'color:#cbd5e1' ?>">
                    $<?= number_format($f['mora_acumulada'], 0, ',', '.') ?>
                </td>
                <td style="text-align:right;font-weight:700">$<?= number_format($f['total'],        0, ',', '.') ?></td>
                <td style="text-align:center">
                    <span class="badge <?= $cls ?>"><?= $f['estado'] ?></span>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4">TOTAL</td>
                <td style="text-align:right">$<?= number_format(array_sum(array_column($facturas,'monto_base')),    0, ',', '.') ?></td>
                <td style="text-align:right;color:#ef4444">$<?= number_format(array_sum(array_column($facturas,'mora_acumulada')), 0, ',', '.') ?></td>
                <td style="text-align:right">$<?= number_format(array_sum(array_column($facturas,'total')),         0, ',', '.') ?></td>
                <td></td>
            </tr>
        </tfoot>
    </table>
    <?php endif; ?>

    <div class="footer">Habbit © <?= date('Y') ?> · Documento generado automáticamente · <?= htmlspecialchars($nombre) ?></div>

    <div class="no-print">
        <button class="btn-print" onclick="window.print()">Imprimir / Guardar PDF</button>
        <a href="<?= BASE_URL ?>views/administrador/facturas.php" style="color:#64748b;font-size:13px;">← Volver a Cartera y Finanzas</a>
    </div>

    <script>
        if (window.history.length > 1) {
            setTimeout(() => window.print(), 500);
        }
    </script>
</body>
</html>
