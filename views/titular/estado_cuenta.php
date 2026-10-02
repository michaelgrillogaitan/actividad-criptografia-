<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/FacturaModel.php';

Auth::requerir('titular');
session_write_close();

$fm       = new FacturaModel();
$fm->actualizarMora();
// El aviso de mora por correo NO se envía aquí: lo despacha cron/diario.php.
// Enviarlo en la carga de la página dejaba al usuario esperando un lote de
// cientos de correos ajenos, y un corte a mitad provocaba reenvíos.
$facturas = $fm->getByUsuario($_SESSION['usuario_id']);

$diasDescuento  = (int) $fm->getParametro('dias_descuento_puntual');
$montoDescuento = $fm->getParametro('descuento_puntual');

$pageTitle = 'Estado de Cuenta – Habbit';
$filtro    = filter_input(INPUT_GET, 'estado', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'todos';

$facturasFiltradas = $filtro === 'todos'
    ? $facturas
    : array_filter($facturas, fn($f) => $f['estado'] === $filtro);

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

    <!-- Filtros semáforo -->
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
        <a href="?estado=<?= $val ?>"
           class="px-4 py-1.5 rounded-full text-sm font-medium <?= $f['color'] ?> <?= $active ?> transition">
            <?= $f['label'] ?>
        </a>
        <?php endforeach; ?>
    </div>

    <!-- Tabla de facturas -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-5 py-3 text-left font-medium">Estado</th>
                        <th class="px-5 py-3 text-left font-medium">Concepto</th>
                        <th class="px-5 py-3 text-left font-medium">Período</th>
                        <th class="px-5 py-3 text-left font-medium">Vencimiento</th>
                        <th class="px-5 py-3 text-left font-medium">Fecha de pago</th>
                        <th class="px-5 py-3 text-right font-medium">Base</th>
                        <th class="px-5 py-3 text-right font-medium">Mora</th>
                        <th class="px-5 py-3 text-right font-medium">Total</th>
                        <th class="px-5 py-3 text-right font-medium text-green-600">Descuento</th>
                        <th class="px-5 py-3 text-center font-medium">Acción</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    <?php if (empty($facturasFiltradas)): ?>
                    <tr>
                        <td colspan="10" class="px-5 py-12 text-center text-slate-400">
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
                        <td class="px-5 py-4">
                            <div class="flex items-center gap-2">
                                <div class="w-2.5 h-2.5 rounded-full <?= $dot ?>"></div>
                                <span class="<?= $badge ?> text-xs font-medium px-2 py-0.5 rounded-full capitalize">
                                    <?= $f['estado'] ?>
                                </span>
                            </div>
                        </td>
                        <td class="px-5 py-4 font-medium text-dark"><?= htmlspecialchars($f['concepto']) ?></td>
                        <td class="px-5 py-4 text-slate-500"><?= date('M Y', strtotime($f['periodo'])) ?></td>
                        <td class="px-5 py-4 text-slate-500"><?= date('d/m/Y', strtotime($f['fecha_limite'])) ?></td>
                        <td class="px-5 py-4 <?= !empty($f['fecha_pago']) ? 'text-green-600 font-medium' : 'text-slate-300' ?>"><?= !empty($f['fecha_pago']) ? date('d/m/Y', strtotime($f['fecha_pago'])) : '—' ?></td>
                        <td class="px-5 py-4 text-right">$<?= number_format($f['monto_base'], 0, ',', '.') ?></td>
                        <td class="px-5 py-4 text-right <?= $f['mora_acumulada'] > 0 ? 'text-red-600 font-medium' : 'text-slate-400' ?>">
                            $<?= number_format($f['mora_acumulada'], 0, ',', '.') ?>
                        </td>
                        <td class="px-5 py-4 text-right font-bold text-dark">$<?= number_format($f['total'], 0, ',', '.') ?></td>
                        <td class="px-5 py-4 text-right">
                            <?php if ($descuento > 0): ?>
                            <span class="text-green-600 font-semibold text-sm">-$<?= number_format($descuento, 0, ',', '.') ?></span>
                            <?php else: ?>
                            <span class="text-slate-300 text-xs">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-4 text-center">
                            <?php if ($f['estado'] !== 'pagado'): ?>
                            <button onclick="abrirModal(<?= $f['id'] ?>, <?= $f['total'] ?>, '<?= htmlspecialchars($f['concepto']) ?>', <?= $descuento ?>)"
                                    class="bg-primary hover:bg-blue-500 text-white text-xs font-medium px-3 py-1.5 rounded-lg transition">
                                Pagar
                            </button>
                            <?php else: ?>
                            <span class="text-slate-300 text-xs">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<!-- Modal de pago -->
<div id="modalPago" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">Registrar pago</h3>
            <button onclick="cerrarModal()" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>

        <form method="POST" action="<?= BASE_URL ?>routes/facturas.php">
            <input type="hidden" name="action"     value="pagar">
            <input type="hidden" name="factura_id" id="modalFacturaId">
            <?= Auth::campoCsrf() ?>

            <div class="bg-slate-50 rounded-xl p-4 mb-5">
                <p class="text-slate-500 text-sm">Concepto</p>
                <p id="modalConcepto" class="font-bold text-dark"></p>
                <div id="modalDescuentoBox" class="hidden mt-2 bg-green-50 border border-green-200 rounded-lg px-3 py-2 flex items-center justify-between">
                    <span class="text-xs text-green-700"><i class="fa-solid fa-tag mr-1"></i>Descuento por pago puntual</span>
                    <span id="modalDescuentoMonto" class="text-sm font-bold text-green-700"></span>
                </div>
                <p class="text-slate-500 text-sm mt-2">Total a pagar</p>
                <p id="modalTotal" class="font-black text-2xl text-dark"></p>
                <p id="modalTotalOriginal" class="hidden text-xs text-slate-400 line-through mt-0.5"></p>
            </div>

            <div class="space-y-4">
                <div>
                    <label for="pagoMetodo" class="block text-sm font-medium text-slate-700 mb-1.5">Método de pago</label>
                    <select id="pagoMetodo" name="metodo" required
                            class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                        <option value="transferencia">Transferencia bancaria</option>
                        <option value="efectivo">Efectivo</option>
                        <option value="pasarela">Pasarela de pagos</option>
                    </select>
                </div>

                <div>
                    <label for="pagoReferencia" class="block text-sm font-medium text-slate-700 mb-1.5">Número de referencia</label>
                    <input id="pagoReferencia" type="text" name="referencia" maxlength="100"
                           placeholder="Ej: TXN-2025-001234"
                           class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>

                <input type="hidden" name="monto" id="modalMonto">
            </div>

            <div class="flex gap-3 mt-6">
                <button type="button" onclick="cerrarModal()"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50 transition">
                    Cancelar
                </button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition shadow-lg shadow-primary/30">
                    Confirmar pago
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function abrirModal(id, total, concepto, descuento = 0) {
    const montoPagar = total - descuento;
    const el = document.getElementById('modalFacturaId');
    if (!el) return;
    el.value = id;
    setVal('modalMonto',   montoPagar);
    setTxt('modalConcepto', concepto);
    setTxt('modalTotal',    '$' + montoPagar.toLocaleString('es-CO'));

    const descBox      = document.getElementById('modalDescuentoBox');
    const descMonto    = document.getElementById('modalDescuentoMonto');
    const totalOrigEl  = document.getElementById('modalTotalOriginal');

    if (descuento > 0 && descMonto && totalOrigEl && descBox) {
        descMonto.textContent   = '-$' + descuento.toLocaleString('es-CO');
        totalOrigEl.textContent = 'Precio original: $' + total.toLocaleString('es-CO');
        descBox.classList.remove('hidden');
        totalOrigEl.classList.remove('hidden');
    } else if (descBox && totalOrigEl) {
        descBox.classList.add('hidden');
        totalOrigEl.classList.add('hidden');
    }

    document.getElementById('modalPago')?.classList.remove('hidden');
}
function cerrarModal() {
    document.getElementById('modalPago')?.classList.add('hidden');
}
document.getElementById('modalPago')?.addEventListener('click', function(e) {
    if (e.target === this) cerrarModal();
});
</script>

</div></body></html>
