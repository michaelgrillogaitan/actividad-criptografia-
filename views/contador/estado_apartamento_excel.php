<?php
/**
 * Estado de cartera por apartamento en Excel (.xlsx).
 *
 * Mismo contenido y estructura que views/titular/estado_excel.php (el Estado de Cuenta
 * del titular), pero para el apartamento que el administrador elige en Cartera y Finanzas.
 * Respeta los interruptores «Incluir historial de pagos» e «Incluir cobros pendientes».
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/FacturaModel.php';
require_once __DIR__ . '/../../services/XlsxWriter.php';

Auth::requerir(['administrador', 'contador']);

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

$xlsx->download('estado_cuenta_apartamento_' . $aptoId . '_' . date('Y-m-d') . '.xlsx');
