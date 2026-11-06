<?php
/**
 * Estado de cuenta del titular en Excel (.xlsx).
 *
 * Mismo contenido que views/titular/estado_pdf.php: todas las facturas del usuario,
 * con base, mora, total y estado, más el resumen de pagado / pendiente. El PDF sigue
 * saliendo de estado_pdf.php (HTML imprimible).
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/FacturaModel.php';
require_once __DIR__ . '/../../services/XlsxWriter.php';

Auth::requerir('titular');

$fm = new FacturaModel();
$fm->actualizarMora();
$facturas = $fm->getByUsuario((int) $_SESSION['usuario_id']);

$nombre = trim(($_SESSION['usuario_nombre'] ?? '') . ' ' . ($_SESSION['usuario_apellido'] ?? ''));
$apto   = '';
if (!empty($facturas)) {
    $apto = trim((string) ($facturas[0]['torre'] ?? '') . ' – Apto ' . ($facturas[0]['apartamento'] ?? ''));
}

$totalDeuda = array_sum(array_map(
    fn($f) => $f['estado'] !== 'pagado' ? (float) $f['total'] : 0,
    $facturas
));
$totalPagado = array_sum(array_map(
    fn($f) => $f['estado'] === 'pagado' ? (float) $f['total'] : 0,
    $facturas
));

$xlsx = new XlsxWriter();
$xlsx->addSheet('Estado de cuenta');
$xlsx->setColumnTypes([
    'string', 'string', 'string', 'string', 'currency', 'currency', 'currency', 'string',
]);

$xlsx->addRow(['Estado de cuenta · ' . habbit_nombre_conjunto()], true);
$xlsx->addRow([$nombre . ($apto !== '' ? ' · ' . $apto : '')]);
$xlsx->addRow(['Generado: ' . date('d/m/Y H:i')]);
$xlsx->addRow([]);
$xlsx->addRow([
    'Período', 'Concepto', 'Vencimiento', 'Fecha de pago', 'Base', 'Mora', 'Total', 'Estado',
], true);

foreach ($facturas as $f) {
    $xlsx->addRow([
        habbit_fecha_es('M Y', $f['periodo']),
        (string) $f['concepto'],
        date('d/m/Y', strtotime($f['fecha_limite'])),
        !empty($f['fecha_pago']) ? date('d/m/Y', strtotime($f['fecha_pago'])) : '',
        (float) $f['monto_base'],
        (float) $f['mora_acumulada'],
        (float) $f['total'],
        ucfirst((string) $f['estado']),
    ]);
}

$xlsx->addRow([
    'TOTAL', '', '', '',
    (float) array_sum(array_column($facturas, 'monto_base')),
    (float) array_sum(array_column($facturas, 'mora_acumulada')),
    (float) array_sum(array_column($facturas, 'total')),
    '',
], true);

$xlsx->addRow([]);
$xlsx->addRow(['Resumen'], true);
$xlsx->addRow(['Total pagado', '', '', '', (float) $totalPagado]);
$xlsx->addRow(['Saldo pendiente', '', '', '', (float) $totalDeuda]);

$xlsx->download('estado_cuenta_' . date('Y-m-d') . '.xlsx');
