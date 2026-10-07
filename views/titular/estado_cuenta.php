<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/FacturaModel.php';
require_once __DIR__ . '/../../services/WompiService.php';

Auth::requerir('titular');
habbit_cerrar_sesion_con_avisos();

// Pago en línea (Wompi). Si el titular tiene pagos sin confirmar, se le pregunta a Wompi
// cómo quedaron antes de listar las facturas: así una factura que pagó y de la que Habbit
// no se enteró (cerró la pestaña del banco) aparece ya pagada al abrir esta página.
$wompiActivo    = WompiService::activo();
$pagosEnProceso = [];
if ($wompiActivo) {
    try {
        (new WompiService())->revisarAbiertas((int) $_SESSION['usuario_id'], 3);
        $pagosEnProceso = (new TransaccionWompiModel())->getEnProcesoDeUsuario((int) $_SESSION['usuario_id']);
    } catch (\Throwable $e) {
        error_log('[Wompi] Estado de cuenta: ' . $e->getMessage());
    }
}

$fm       = new FacturaModel();
$fm->actualizarMora();
// El aviso de mora por correo NO se envía aquí: lo despacha cron/diario.php.
// Enviarlo en la carga de la página dejaba al usuario esperando un lote de
// cientos de correos ajenos, y un corte a mitad provocaba reenvíos.
$facturas = $fm->getByUsuario($_SESSION['usuario_id']);

require_once __DIR__ . '/../../models/UsuarioModel.php';
$titular  = (new UsuarioModel())->getById($_SESSION['usuario_id']) ?: [];
$conjunto = habbit_datos_conjunto();
$logoUrl  = habbit_logo_conjunto();
$montosPagados = $fm->getMontosPagados(array_column(
    array_filter($facturas, fn($f) => $f['estado'] === 'pagado'), 'id'
));

// Costo de transacción que se cobró en las facturas pagadas en línea: [factura_id => pesos]
$costosPagados = [];
try {
    $costosPagados = (new TransaccionWompiModel())->getCostosPagados(array_keys($montosPagados));
} catch (\Throwable $e) {
    error_log('[Wompi] Costos pagados: ' . $e->getMessage());
}

$diasDescuento  = (int) $fm->getParametro('dias_descuento_puntual');
$montoDescuento = $fm->getParametro('descuento_puntual');

$pageTitle = 'Estado de Cuenta – Habbit';
$filtro    = filter_input(INPUT_GET, 'estado', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'todos';

$facturasFiltradas = $filtro === 'todos'
    ? $facturas
    : array_filter($facturas, fn($f) => $f['estado'] === $filtro);

// Orden del listado (selector «Ordenar por»). Lo que llega por la URL solo elige una de estas
// opciones fijas; un valor desconocido cae en la de siempre. Las fechas vienen como AAAA-MM-DD,
// así que comparadas como texto quedan en orden; la fecha de creación y el id desempatan.
$ordenes = [
    ''             => 'Más recientes',
    'antiguas'     => 'Más antiguas',
    'vence_pronto' => 'Vencimiento más próximo',
    'vence_tarde'  => 'Vencimiento más lejano',
];
$orden = (string) (filter_input(INPUT_GET, 'orden', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
if (!isset($ordenes[$orden])) {
    $orden = '';
}
$porFactura = fn ($f) => [$f['periodo'], $f['creado_en'], $f['id']];
$porLimite  = fn ($f) => [$f['fecha_limite'], $f['id']];
usort($facturasFiltradas, match ($orden) {
    'antiguas'     => fn ($a, $b) => $porFactura($a) <=> $porFactura($b),
    'vence_pronto' => fn ($a, $b) => $porLimite($a)  <=> $porLimite($b),
    'vence_tarde'  => fn ($a, $b) => $porLimite($b)  <=> $porLimite($a),
    default        => fn ($a, $b) => $porFactura($b) <=> $porFactura($a),
});

$totalDeuda = array_sum(array_map(
    fn($f) => $f['estado'] !== 'pagado' ? (float)$f['total'] : 0,
    $facturas
));
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Estado de Cuenta</h1>
            <p class="text-slate-500">Gestiona y paga tus obligaciones pendientes.</p>
        </div>
        <a href="<?= BASE_URL ?>views/titular/estado_pdf.php"
           target="_blank"
           class="flex items-center gap-2 bg-white border border-slate-200 hover:border-danger text-slate-700 hover:text-danger px-4 py-2 rounded-xl text-sm font-medium transition shadow-sm">
            <i class="fa-solid fa-file-pdf text-danger"></i> Descargar Estado
        </a>
    </div>

    <?php include_once __DIR__ . '/../layouts/_alert.php'; ?>

    <!-- Pagos en línea que el banco todavía no confirma -->
    <?php foreach ($pagosEnProceso as $p): ?>
    <div class="bg-blue-50 border border-blue-200 text-blue-700 rounded-xl px-4 py-3 mb-5 flex items-center gap-2 text-sm">
        <i class="fa-solid fa-spinner fa-spin"></i>
        <span>
            Tienes un pago en proceso de <b>$<?= number_format($p['monto_centavos'] / 100, 0, ',', '.') ?></b>
            (<?= htmlspecialchars($p['concepto']) ?>). Se aplicará solo cuando el banco lo confirme:
            no hace falta pagarlo de nuevo.
        </span>
    </div>
    <?php endforeach; ?>

    <!-- Banner de deuda -->
    <?php if ($totalDeuda > 0): ?>
    <div class="bg-gradient-to-r from-red-500 to-red-600 text-white rounded-2xl p-5 mb-6 flex items-center justify-between shadow-lg">
        <div>
            <p class="text-red-100 text-sm">Saldo pendiente total</p>
            <p class="text-3xl font-black">$<?= number_format($totalDeuda, 0, ',', '.') ?></p>
        </div>
        <i class="fa-solid fa-triangle-exclamation text-red-200 text-5xl"></i>
    </div>
    <?php else: ?>
    <div class="bg-gradient-to-r from-green-500 to-green-600 text-white rounded-2xl p-5 mb-6 flex items-center gap-4 shadow-lg">
        <i class="fa-solid fa-circle-check text-4xl text-green-200"></i>
        <div>
            <p class="font-bold text-lg">¡Estás al día!</p>
            <p class="text-green-100 text-sm">No tienes pagos pendientes.</p>
        </div>
    </div>
    <?php endif; ?>

    <!-- Filtros semáforo + orden del listado -->
    <div class="flex flex-wrap items-center justify-between gap-x-4">
    <div class="flex flex-wrap gap-2 mb-5">
        <?php
        $filtros = [
            'todos'     => ['label' => 'Todos',    'color' => 'bg-slate-100 text-slate-600'],
            'pagado'    => ['label' => 'Pagados',   'color' => 'bg-green-100 text-green-700'],
            'pendiente' => ['label' => 'Pendientes','color' => 'bg-yellow-100 text-yellow-700'],
            'mora'      => ['label' => 'En mora',   'color' => 'bg-red-100 text-red-700'],
        ];
        foreach ($filtros as $val => $f):
            $active = $filtro === $val ? 'ring-2 ring-offset-1 ring-slate-400' : '';
        ?>
        <a href="?estado=<?= $val ?><?= $orden !== '' ? '&amp;orden=' . $orden : '' ?>"
           class="px-4 py-1.5 rounded-full text-sm font-medium <?= $f['color'] ?> <?= $active ?> transition">
            <?= $f['label'] ?>
        </a>
        <?php endforeach; ?>
    </div>
    <?php // Orden: se aplica al elegirlo y conserva el filtro de estado (y los filtros, el orden). ?>
    <form method="GET" class="flex items-center gap-2 mb-5">
        <input type="hidden" name="estado" value="<?= htmlspecialchars($filtro) ?>">
        <label for="ordenFacturas" class="text-sm text-slate-500 whitespace-nowrap">Ordenar por</label>
        <select id="ordenFacturas" name="orden" onchange="this.form.submit()"
                class="px-3 py-2 border border-slate-200 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary/40">
            <?php foreach ($ordenes as $v => $l): ?>
            <option value="<?= $v ?>" <?= $orden === $v ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    </div>

    <!-- Tabla de facturas. Celdas angostas (px-3) y la columna Descuento solo cuando el
         descuento por pago puntual está encendido: así la columna Acción cabe sin deslizar. -->
    <?php $hayDescuento = $diasDescuento > 0 && $montoDescuento > 0; ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-3 py-3 whitespace-nowrap text-left font-medium">Estado</th>
                        <th class="px-3 py-3 whitespace-nowrap text-left font-medium">Concepto</th>
                        <th class="px-3 py-3 whitespace-nowrap text-left font-medium hidden xl:table-cell">Período</th>
                        <th class="px-3 py-3 whitespace-nowrap text-left font-medium">Vencimiento</th>
                        <th class="px-3 py-3 whitespace-nowrap text-left font-medium">Fecha de pago</th>
                        <th class="px-3 py-3 whitespace-nowrap text-right font-medium">Base</th>
                        <th class="px-3 py-3 whitespace-nowrap text-right font-medium">Mora</th>
                        <th class="px-3 py-3 whitespace-nowrap text-right font-medium">Total</th>
                        <?php if ($hayDescuento): ?>
                        <th class="px-3 py-3 whitespace-nowrap text-right font-medium text-green-600">Descuento</th>
                        <?php endif; ?>
                        <th class="px-3 py-3 whitespace-nowrap text-center font-medium sticky right-0 bg-slate-50">Acción</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    <?php if (empty($facturasFiltradas)): ?>
                    <tr>
                        <td colspan="<?= $hayDescuento ? 10 : 9 ?>" class="px-3 py-12 text-center text-slate-400">
                            <i class="fa-solid fa-inbox text-3xl mb-2 block"></i>
                            No hay facturas para este filtro.
                        </td>
                    </tr>
                    <?php endif; ?>

                    <?php foreach ($facturasFiltradas as $f): ?>
                    <?php
                    $badge = match($f['estado']) {
                        'pagado'    => 'bg-green-100 text-green-700',
                        'mora'      => 'bg-red-100 text-red-700',
                        default     => 'bg-yellow-100 text-yellow-700',
                    };
                    $dot = match($f['semaforo']) {
                        'verde'    => 'semaforo-verde',
                        'rojo'     => 'semaforo-rojo',
                        default    => 'semaforo-amarillo',
                    };
                    $descuento = 0.0;
                    if ($f['estado'] === 'pendiente' && $diasDescuento > 0 && $montoDescuento > 0) {
                        $limDesc = strtotime("+{$diasDescuento} days", strtotime($f['creado_en']));
                        if (time() <= $limDesc) {
                            $descuento = min($montoDescuento, (float)$f['total']);
                        }
                    }
                    $totalConDescuento = (float)$f['total'] - $descuento;
                    ?>
                    <tr class="hover:bg-slate-50 transition">
                        <td class="px-3 py-4 whitespace-nowrap">
                            <div class="flex items-center gap-2">
                                <div class="w-2.5 h-2.5 rounded-full <?= $dot ?>"></div>
                                <span class="<?= $badge ?> text-xs font-medium px-2 py-0.5 rounded-full capitalize">
                                    <?= $f['estado'] ?>
                                </span>
                            </div>
                        </td>
                        <td class="px-3 py-4 font-medium text-dark"><?= htmlspecialchars($f['concepto']) ?></td>
                        <td class="px-3 py-4 whitespace-nowrap text-slate-500 hidden xl:table-cell"><?= habbit_fecha_es('M Y', $f['periodo']) ?></td>
                        <td class="px-3 py-4 whitespace-nowrap text-slate-500"><?= date('d/m/Y', strtotime($f['fecha_limite'])) ?></td>
                        <td class="px-3 py-4 whitespace-nowrap <?= !empty($f['fecha_pago']) ? 'text-green-600 font-medium' : 'text-slate-300' ?>"><?= !empty($f['fecha_pago']) ? date('d/m/Y', strtotime($f['fecha_pago'])) : '—' ?></td>
                        <td class="px-3 py-4 whitespace-nowrap text-right">$<?= number_format($f['monto_base'], 0, ',', '.') ?></td>
                        <td class="px-3 py-4 whitespace-nowrap text-right <?= $f['mora_acumulada'] > 0 ? 'text-red-600 font-medium' : 'text-slate-400' ?>">
                            $<?= number_format($f['mora_acumulada'], 0, ',', '.') ?>
                        </td>
                        <td class="px-3 py-4 whitespace-nowrap text-right font-bold text-dark">$<?= number_format($f['total'], 0, ',', '.') ?></td>
                        <?php if ($hayDescuento): ?>
                        <td class="px-3 py-4 whitespace-nowrap text-right">
                            <?php if ($descuento > 0): ?>
                            <span class="text-green-600 font-semibold text-sm">-$<?= number_format($descuento, 0, ',', '.') ?></span>
                            <?php else: ?>
                            <span class="text-slate-300 text-xs">—</span>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
                        <td class="px-3 py-4 whitespace-nowrap text-center sticky right-0 bg-white">
                            <?php if ($f['estado'] !== 'pagado'): ?>
                            <button onclick="abrirFactura(<?= (int) $f['id'] ?>)"
                                    class="bg-primary hover:bg-blue-500 text-white text-xs font-medium px-3 py-1.5 rounded-lg transition whitespace-nowrap">
                                <?= $wompiActivo ? 'Pagar' : 'Ver factura' ?>
                            </button>
                            <?php else: ?>
                            <button onclick="abrirFactura(<?= (int) $f['id'] ?>)"
                                    class="bg-green-500 hover:bg-green-600 text-white text-xs font-medium px-3 py-1.5 rounded-lg transition whitespace-nowrap">
                                Ver factura
                            </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<!-- Factura de pago: se proyecta al pulsar «Pagar». Tiene estilos propios (.fac-*) y no
     clases bg-white/bg-slate de Tailwind, para que se vea como documento en papel
     también en modo oscuro (dark.css repinta esas clases) y al imprimir. -->
<style>
    .fac-doc { background:#fff; color:#111827; font-size:14px; line-height:1.45; }
    .fac-doc * { color:inherit; }
    .fac-brand { color:#0b4ea2 !important; }
    .fac-gris { background:#e2e2e2; }
    .fac-verde { background:#c2ff73; }
    .fac-borde { border:2px solid #e2e2e2; }
    .fac-estado { background:#a50711; color:#fff !important; }
    .fac-estado.fac-mora { background:#7a0610; }
    .fac-estado.fac-pagado { background:#00bf63; }
    .fac-pse { background:linear-gradient(135deg,#0d3b8c,#1d5fd1); color:#fff !important; }
    .fac-pse:hover { filter:brightness(1.08); }
    .fac-pse-logo { background:#0a2a66; border:2px solid #4f86e8; color:#fff !important; }
    .fac-pse-amarillo { color:#ffd21f !important; }
    .fac-instante { color:#0b7a3b !important; }
    .fac-doc table { border-collapse:separate; border-spacing:0; width:100%; }
    .fac-doc td, .fac-doc th { padding:.7rem 1rem; }
    .fac-sep td, .fac-sep th { border-top:3px solid #fff; }
    .fac-sep th + td { border-left:3px solid #fff; }
    @media print {
        body * { visibility:hidden !important; }
        #modalPago, #modalPago .fac-doc:not(.hidden), #modalPago .fac-doc:not(.hidden) * { visibility:visible !important; }
        #modalPago { position:absolute !important; inset:0 !important; background:#fff !important; padding:0 !important; display:block !important; }
        #modalPago .fac-panel { box-shadow:none !important; max-height:none !important; overflow:visible !important; }
        .fac-no-print { display:none !important; }
        .fac-doc { -webkit-print-color-adjust:exact; print-color-adjust:exact; }
    }
</style>

<?php
$mesesFac = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
             'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$fmtFac   = fn($v) => '$' . number_format((float) $v, 0, ',', '.');
$nombreTitular = trim(($titular['nombre'] ?? '') . ' ' . ($titular['apellido'] ?? ''));
?>

<div id="modalPago" class="fixed inset-0 bg-black/60 z-50 hidden flex items-start sm:items-center justify-center p-2 sm:p-4">
    <div class="fac-panel w-full max-w-3xl max-h-[95vh] overflow-y-auto rounded-2xl shadow-2xl">

        <div class="fac-no-print flex items-center justify-between gap-2 px-4 py-3 bg-slate-800 text-white rounded-t-2xl sticky top-0 z-10">
            <p class="font-semibold text-sm"><i class="fa-solid fa-file-invoice-dollar mr-2"></i>Factura</p>
            <div class="flex items-center gap-1">
                <button type="button" onclick="window.print()" class="px-3 py-1.5 rounded-lg text-xs hover:bg-white/10 transition">
                    <i class="fa-solid fa-print mr-1"></i>Imprimir
                </button>
                <button type="button" onclick="cerrarModal()" class="px-2 py-1 rounded-lg hover:bg-white/10 transition" aria-label="Cerrar">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
        </div>

        <?php foreach ($facturas as $f):
            $pagada    = $f['estado'] === 'pagado';
            $moraFac   = (float) $f['mora_acumulada'];
            $totalFac  = (float) $f['total'];
            $infoDesc  = $fm->getDescuentoPuntual($f);
            $descFac   = ($infoDesc && time() <= $infoDesc['hasta']) ? (float) $infoDesc['monto'] : 0.0;
            $montoPagado = $totalFac;
            if ($pagada) {
                // marcarPagado() deja la mora en 0: lo pagado sale de la tabla pagos. Si se pagó
                // más que el total actual, la diferencia fue mora; si menos, descuento puntual.
                // Sin fila en pagos (la marcó el admin a mano) se toma el total.
                $montoPagado = (float) ($montosPagados[$f['id']] ?? $totalFac);
                $descFac     = max(0.0, $totalFac - $montoPagado);
                $moraFac    += max(0.0, $montoPagado - $totalFac);
                $totalFac   += max(0.0, $montoPagado - $totalFac);
                $infoDesc    = null;
            }
            $subtotal  = (float) $f['monto_base'] + $moraFac;
            $esMora    = $f['estado'] === 'mora';
            // Costo de transacción: lo que cobra la pasarela (Wompi), que paga el titular encima
            // de la factura. En una pagada es el que de verdad se cobró (0 si no se pagó en
            // línea); en una por pagar, el que se cobrará por lo que hoy hay que pagar. Con la
            // pasarela apagada no hay pago en línea y el renglón no se pinta.
            $costoTx = $pagada
                ? (float) ($costosPagados[$f['id']] ?? 0)
                : ($wompiActivo ? (float) WompiService::costoTransaccion($totalFac - $descFac) : 0.0);
        ?>
        <div class="fac-doc hidden px-5 sm:px-10 py-8" data-factura="<?= (int) $f['id'] ?>"
             data-pagada="<?= $pagada ? 1 : 0 ?>" data-monto="<?= $totalFac - $descFac + $costoTx ?>">

            <!-- Encabezado: logo + estado + PSE -->
            <div class="flex flex-wrap items-start justify-between gap-6 mb-6">
                <div class="flex items-center gap-4 min-w-0">
                    <?php if ($logoUrl): ?>
                    <img src="<?= htmlspecialchars($logoUrl) ?>" alt="Logo del conjunto" class="h-20 max-w-[160px] object-contain">
                    <?php else: ?>
                    <i class="fa-solid fa-building fac-brand text-6xl"></i>
                    <?php endif; ?>
                </div>
                <div class="flex flex-col items-stretch gap-2 w-full sm:w-72">
                    <?php if ($pagada): ?>
                    <p class="fac-estado fac-pagado text-center font-black text-2xl sm:text-3xl py-2 rounded-lg">Pagado</p>
                    <div class="text-sm">
                        <?php if (!empty($f['fecha_pago'])): ?>
                        <p>Pago realizado el <?= date('d/m/Y', strtotime($f['fecha_pago'])) ?></p>
                        <?php endif; ?>
                        <p>Por valor de: <b><?= $fmtFac($montoPagado + $costoTx) ?></b></p>
                    </div>
                    <?php else: ?>
                    <p class="fac-estado <?= $esMora ? 'fac-mora' : '' ?> text-center font-black text-2xl sm:text-3xl py-2 rounded-lg">
                        <?= $esMora ? 'En Mora' : 'No Pagado' ?>
                    </p>
                    <?php // El botón PSE lleva a pagar en Wompi: sin la pasarela encendida no se pinta. ?>
                    <?php if ($wompiActivo): ?>
                    <button type="button" onclick="pagarPse()"
                            class="fac-no-print fac-pse flex items-center gap-3 px-3 py-2 rounded-full shadow-lg transition text-left">
                        <span class="fac-pse-logo w-12 h-12 rounded-full flex items-center justify-center italic font-semibold text-lg shrink-0">pse</span>
                        <span class="flex-1 leading-tight">
                            <span class="block font-extrabold text-[15px]">Paga Aquí por <span class="fac-pse-amarillo">PSE</span></span>
                            <span class="block text-xs opacity-90"><i class="fa-solid fa-circle-check text-green-400 mr-1"></i>Pago seguro</span>
                        </span>
                        <i class="fa-solid fa-chevron-right opacity-80 mr-1"></i>
                    </button>
                    <p class="fac-no-print fac-instante text-center font-bold italic text-sm">Tu pago se aplica al instante</p>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Datos del conjunto -->
            <div class="mb-6">
                <p class="font-extrabold text-lg uppercase"><?= htmlspecialchars(habbit_nombre_conjunto()) ?></p>
                <?php foreach (['nit' => 'NIT', 'direccion' => 'DIRECCIÓN', 'telefono' => 'TELÉFONO', 'email' => 'EMAIL'] as $k => $lbl):
                    if ($conjunto[$k] === '') continue; ?>
                <p><b><?= $lbl ?>:</b> <?= htmlspecialchars($conjunto[$k]) ?></p>
                <?php endforeach; ?>
            </div>

            <!-- Orden y fechas -->
            <div class="fac-gris rounded-xl px-6 py-4 mb-6">
                <p class="font-extrabold text-2xl mb-2">ORDEN # <span class="fac-brand"><?= str_pad((string) $f['id'], 6, '0', STR_PAD_LEFT) ?></span></p>
                <p class="text-base">Fecha de la factura: <b><?= date('d/m/Y', strtotime($f['creado_en'])) ?></b></p>
                <p class="text-base">Fecha de vencimiento: <b><?= date('d/m/Y', strtotime($f['fecha_limite'])) ?></b></p>
            </div>

            <!-- Inmueble -->
            <div class="mb-6">
                <p class="font-bold">Datos del Inmueble:</p>
                <p class="uppercase">TITULAR - <?= htmlspecialchars($nombreTitular) ?></p>
                <p><?= htmlspecialchars($f['torre']) ?> - Apartamento <?= htmlspecialchars($f['apartamento']) ?></p>
                <?php if ($conjunto['direccion'] !== ''): ?>
                <p>Dirección - <?= htmlspecialchars($conjunto['direccion']) ?></p>
                <?php endif; ?>
                <?php if (!empty($titular['documento_identidad'])): ?>
                <p>Número Documento: <?= htmlspecialchars($titular['documento_identidad']) ?></p>
                <?php endif; ?>
                <p>Período: <?= $mesesFac[(int) date('n', strtotime($f['periodo']))] ?> de <?= date('Y', strtotime($f['periodo'])) ?></p>
            </div>

            <!-- Conceptos -->
            <table class="fac-borde mb-0">
                <thead>
                    <tr class="fac-gris">
                        <th class="text-left font-bold text-base">Descripción - Concepto</th>
                        <th class="text-center font-bold text-base w-40">Valor</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="tracking-wide border-t-2 border-r-2" style="border-color:#e2e2e2"><?= htmlspecialchars($f['concepto']) ?></td>
                        <td class="text-center border-t-2" style="border-color:#e2e2e2"><?= $fmtFac($f['monto_base']) ?></td>
                    </tr>
                    <tr>
                        <td class="tracking-wide border-t-2 border-r-2" style="border-color:#e2e2e2">Intereses de Mora</td>
                        <td class="text-center border-t-2" style="border-color:#e2e2e2"><?= $fmtFac($moraFac) ?></td>
                    </tr>
                </tbody>
            </table>

            <!-- Totales -->
            <div class="grid sm:grid-cols-[1fr_minmax(0,26rem)] gap-4 items-start">
                <p class="text-sm sm:pt-12 order-2 sm:order-1">
                    * Gestión administrativa de la Plataforma Habbit ante el banco para facilitar la gestión
                    de pago, permitiendo al usuario visualizar el estado de su cuenta en tiempo real para
                    evitar reprocesos, reclamos, documentación y filas innecesarias.
                    <?php if ($costoTx > 0): ?>
                    <span class="block mt-2">** Valor que cobra la pasarela de pagos (Wompi) por procesar el pago en línea.</span>
                    <?php endif; ?>
                </p>
                <?php // Totales: cada fila lleva su rótulo como encabezado de fila (<th scope="row">).
                      // El «Cargo de Gestión de Sistema» es facturas.cargo_gestion (lo fija el ingeniero);
                      // el «Costo de Transacción» es lo que cobra Wompi y solo sale si hay pago en línea. ?>
                <table class="order-1 sm:order-2">
                    <tr class="fac-gris fac-sep"><th scope="row" class="text-center font-bold">Subtotal</th><td class="text-center font-bold w-40"><?= $fmtFac($subtotal) ?></td></tr>
                    <tr class="fac-gris fac-sep"><th scope="row" class="text-center font-normal">*Cargo de Gestión de Sistema</th><td class="text-center"><?= $fmtFac($f['cargo_gestion']) ?></td></tr>
                    <?php if ($costoTx > 0): ?>
                    <tr class="fac-gris fac-sep"><th scope="row" class="text-center font-normal">**Costo de Transacción</th><td class="text-center"><?= $fmtFac($costoTx) ?></td></tr>
                    <?php endif; ?>
                    <tr class="fac-gris fac-sep"><th scope="row" class="text-center font-bold">Total</th><td class="text-center font-bold"><?= $fmtFac($totalFac + $costoTx) ?></td></tr>
                    <?php if ($descFac > 0): ?>
                    <tr class="fac-verde fac-sep"><th scope="row" class="text-center font-bold">Total con descuento por pronto pago</th><td class="text-center font-bold"><?= $fmtFac($totalFac - $descFac + $costoTx) ?></td></tr>
                    <?php endif; ?>
                </table>
            </div>
            <?php if ($descFac > 0 && $pagada): ?>
            <p class="font-extrabold italic text-lg mt-3">Se aplicó el beneficio de descuento por pronto pago (<?= $fmtFac($descFac) ?>)</p>
            <?php elseif ($descFac > 0): ?>
            <p class="font-extrabold italic text-lg mt-3">
                Beneficio de descuento por pronto pago (<?= $fmtFac($descFac) ?>) antes del
                <?= date('j', $infoDesc['hasta']) ?> de <?= $mesesFac[(int) date('n', $infoDesc['hasta'])] ?>
                de <?= date('Y', $infoDesc['hasta']) ?> a las <?= date('g:i a', $infoDesc['hasta']) ?>
            </p>
            <?php endif; ?>

            <?php if ($conjunto['info_legal'] !== ''): ?>
            <div class="mt-8">
                <p class="font-bold mb-3">Información Legal:</p>
                <p class="text-sm whitespace-pre-line"><?= htmlspecialchars($conjunto['info_legal']) ?></p>
            </div>
            <?php endif; ?>

            <!-- Pieza informativa de Habbit al pie de toda factura (pagada o no) -->
            <img src="<?= BASE_URL ?>assets/img/servicios_habbit.jpg" loading="lazy"
                 alt="Todo lo que Habbit aporta a tu conjunto" class="block w-full h-auto mt-8 rounded-lg">
        </div>
        <?php endforeach; ?>

        <!-- Pago de la factura -->
        <?php // El titular solo paga por la pasarela (Wompi): el POST va a routes/wompi.php, que lo lleva
              // a la página de pago. Aquí no hay método ni referencia escritos a mano. Sin las llaves de
              // Wompi ($wompiActivo = false) no hay botón de pago: lo que se pague por fuera lo registra
              // la administración con «marcar como pagada». ?>
        <form id="formPago" method="POST" action="<?= BASE_URL ?>routes/wompi.php"
              class="fac-no-print bg-white border-t border-slate-200 px-5 sm:px-10 py-5 rounded-b-2xl">
            <input type="hidden" name="action"     value="iniciar">
            <input type="hidden" name="factura_id" id="modalFacturaId">
            <input type="hidden" name="monto"      id="modalMonto">
            <?= Auth::campoCsrf() ?>

            <?php if ($wompiActivo): ?>
            <p class="text-sm text-slate-600">
                <i class="fa-solid fa-lock text-green-600 mr-1"></i>
                El pago se hace en <b>Wompi</b>, la pasarela de pagos del Grupo Bancolombia: PSE, tarjetas,
                Nequi, Bancolombia y más. Habbit no recibe ni guarda los datos de tu banco o de tu tarjeta.
            </p>
            <?php if (WompiService::esPruebas()): ?>
            <p class="text-xs text-yellow-700 bg-yellow-50 border border-yellow-200 rounded-lg px-3 py-2 mt-3">
                <i class="fa-solid fa-flask mr-1"></i>
                Pasarela en modo de pruebas: los pagos son simulados y no mueven dinero.
            </p>
            <?php endif; ?>
            <?php // En un equipo local (XAMPP) Wompi no puede devolver al titular: ver WompiService::urlRetorno() ?>
            <?php if (WompiService::urlRetorno() === null): ?>
            <p class="text-xs text-yellow-700 bg-yellow-50 border border-yellow-200 rounded-lg px-3 py-2 mt-3">
                <i class="fa-solid fa-rotate-left mr-1"></i>
                Habbit está abierto en una dirección local: al terminar el pago, Wompi no puede traerte de vuelta.
                Regresa a esta página y recárgala; el pago se aplica solo.
            </p>
            <?php endif; ?>
            <?php else: ?>
            <p class="text-sm text-slate-600">
                <i class="fa-solid fa-circle-info text-slate-400 mr-1"></i>
                El pago en línea todavía no está disponible. Para pagar esta factura comunícate con la
                administración del conjunto.
            </p>
            <?php endif; ?>

            <div class="flex gap-3 mt-5">
                <button type="button" onclick="cerrarModal()"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50 transition">
                    <?= $wompiActivo ? 'Cancelar' : 'Cerrar' ?>
                </button>
                <?php if ($wompiActivo): ?>
                <button type="submit" id="btnConfirmarPago"
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition shadow-lg shadow-primary/30 disabled:opacity-60 disabled:cursor-wait">
                    Pagar en línea · <span id="modalTotal"></span>
                </button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<script>
function abrirFactura(id) {
    let monto = null, pagada = false;
    document.querySelectorAll('#modalPago .fac-doc').forEach(doc => {
        const esta = doc.dataset.factura === String(id);
        doc.classList.toggle('hidden', !esta);
        if (esta) { monto = Number(doc.dataset.monto); pagada = doc.dataset.pagada === '1'; }
    });
    if (monto === null) return;
    // Una factura pagada solo se consulta: sin formulario de pago.
    document.getElementById('formPago').classList.toggle('hidden', pagada);
    document.getElementById('modalFacturaId').value = id;
    document.getElementById('modalMonto').value     = monto;
    // El botón de pago (y su total) solo existe con la pasarela encendida.
    const total = document.getElementById('modalTotal');
    if (total) total.textContent = '$' + monto.toLocaleString('es-CO');
    const modal = document.getElementById('modalPago');
    modal.classList.remove('hidden');
    modal.querySelector('.fac-panel').scrollTop = 0;
    document.body.style.overflow = 'hidden';
}
// El botón PSE de la factura (solo se pinta con la pasarela encendida): envía el formulario,
// que lleva al titular a pagar en Wompi. El titular no tiene otra forma de pagar desde aquí.
function pagarPse() {
    document.getElementById('formPago').requestSubmit();
}
// Al enviar se apaga el botón de pago, para que un doble clic no abra dos pagos de la misma
// factura. Si el titular vuelve con «Atrás» desde Wompi, el botón se enciende otra vez.
function encenderBotonPago(encendido) {
    const btn = document.getElementById('btnConfirmarPago');
    if (btn) btn.disabled = !encendido;
}
document.getElementById('formPago').addEventListener('submit', () => encenderBotonPago(false));
window.addEventListener('pageshow', () => encenderBotonPago(true));
function cerrarModal() {
    document.getElementById('modalPago')?.classList.add('hidden');
    document.body.style.overflow = '';
}
document.getElementById('modalPago')?.addEventListener('click', function(e) {
    if (e.target === this) cerrarModal();
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') cerrarModal(); });
</script>

</div></body></html>
