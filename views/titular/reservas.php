<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/BaseModel.php';
require_once __DIR__ . '/../../models/ReservaModel.php';

Auth::requerir('titular');

$model       = new ReservaModel();
// Cancela las reservas que pasaron su límite de pago antes de listar, para que el
// horario quede libre y nadie vea como vigente algo ya vencido. Solo toca la BD:
// el correo de aviso lo manda cron/diario.php.
$model->cancelarVencidas();
$espacios    = $model->getEspaciosActivos();
$misReservas = $model->getMisReservas((int) $_SESSION['usuario_id']);
$pageTitle   = 'Mis Reservas – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">

    <div class="mb-6">
        <h1 class="text-2xl font-bold text-dark">Reservas de Espacios</h1>
        <p class="text-slate-500">Reserva los espacios comunes del conjunto.</p>
    </div>

    <?php include_once __DIR__ . '/../layouts/_alert.php'; ?>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- ── Formulario de reserva ───────────────────────────────── -->
        <div class="lg:col-span-1">
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
                <h2 class="font-bold text-dark mb-4 flex items-center gap-2">
                    <i class="fa-solid fa-calendar-plus text-primary"></i> Nueva reserva
                </h2>

                <?php if (empty($espacios)): ?>
                <div class="text-center py-6 text-slate-400">
                    <i class="fa-solid fa-door-open text-3xl mb-2 text-slate-200"></i>
                    <p class="text-sm">No hay espacios disponibles en este momento.</p>
                </div>
                <?php else: ?>
                <form method="POST" action="<?= BASE_URL ?>routes/reservas.php" class="space-y-4">
                    <?= Auth::campoCsrf() ?>
                    <input type="hidden" name="action" value="crear_reserva">

                    <div>
                        <label for="resEspacio" class="block text-sm font-medium text-slate-700 mb-1.5">Espacio *</label>
                        <select id="resEspacio" name="espacio_id" required onchange="calcularTotal()"
                                class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40 bg-white">
                            <option value="">Selecciona un espacio…</option>
                            <?php foreach ($espacios as $e): ?>
                            <option value="<?= $e['id'] ?>" data-precio="<?= (float)($e['precio_hora'] ?? 0) ?>">
                                <?= htmlspecialchars($e['nombre']) ?> — $<?= number_format((float)($e['precio_hora'] ?? 0), 0, ',', '.') ?>/hora
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="resFecha" class="block text-sm font-medium text-slate-700 mb-1.5">Fecha *</label>
                        <input id="resFecha" type="date" name="fecha" required
                               min="<?= date('Y-m-d') ?>"
                               class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="resHoraInicio" class="block text-sm font-medium text-slate-700 mb-1.5">Hora inicio *</label>
                            <input id="resHoraInicio" type="time" name="hora_inicio" required onchange="calcularTotal()"
                                   class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                        </div>
                        <div>
                            <label for="resHoraFin" class="block text-sm font-medium text-slate-700 mb-1.5">Hora fin *</label>
                            <input id="resHoraFin" type="time" name="hora_fin" required onchange="calcularTotal()"
                                   class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                        </div>
                    </div>

                    <div id="resumenCosto" class="hidden bg-primary/5 border border-primary/10 rounded-xl px-4 py-3">
                        <div class="flex items-center justify-between text-sm">
                            <span class="text-slate-600" id="resumenDetalle"></span>
                            <span class="font-bold text-primary" id="resumenTotal"></span>
                        </div>
                        <p class="text-xs text-slate-400 mt-1">
                            Se generará un recibo de pago; la reserva se confirma al pagarlo.
                            Tienes <strong><?= ReservaModel::HORAS_LIMITE_PAGO ?> horas</strong> para pagarlo
                            (o hasta el inicio de la reserva, lo que ocurra primero) o se cancelará sola.
                        </p>
                    </div>

                    <button type="submit"
                            class="w-full py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition shadow-lg shadow-primary/20">
                        <i class="fa-solid fa-calendar-check mr-1.5"></i>Reservar y generar recibo
                    </button>
                </form>
                <?php endif; ?>
            </div>

            <!-- Espacios disponibles -->
            <?php if (!empty($espacios)): ?>
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5 mt-4">
                <h3 class="font-semibold text-dark text-sm mb-3 flex items-center gap-2">
                    <i class="fa-solid fa-door-open text-slate-400"></i> Espacios disponibles
                </h3>
                <ul class="space-y-2">
                    <?php foreach ($espacios as $e): ?>
                    <li class="flex items-start gap-2.5">
                        <div class="w-7 h-7 rounded-lg bg-primary/10 flex items-center justify-center shrink-0 mt-0.5">
                            <i class="fa-solid fa-building-columns text-primary text-xs"></i>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-dark"><?= htmlspecialchars($e['nombre']) ?></p>
                            <p class="text-xs text-primary font-semibold">
                                $<?= number_format((float)($e['precio_hora'] ?? 0), 0, ',', '.') ?> por hora
                            </p>
                            <?php if (!empty($e['descripcion'])): ?>
                            <p class="text-xs text-slate-400 leading-relaxed"><?= htmlspecialchars($e['descripcion']) ?></p>
                            <?php endif; ?>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
        </div>

        <!-- ── Mis reservas ────────────────────────────────────────── -->
        <div class="lg:col-span-2">
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100">
                    <h2 class="font-bold text-dark flex items-center gap-2">
                        <i class="fa-solid fa-list-check text-primary"></i> Mis reservas
                    </h2>
                </div>

                <?php if (empty($misReservas)): ?>
                <div class="p-12 text-center">
                    <i class="fa-solid fa-calendar-xmark text-slate-200 text-5xl mb-3"></i>
                    <p class="text-slate-500">Aún no tienes reservas.</p>
                </div>
                <?php else: ?>
                <div class="divide-y divide-slate-100">
                    <?php foreach ($misReservas as $r): ?>
                    <?php
                        $pasada    = $r['fecha_reserva'] < date('Y-m-d');
                        $cancelada = $r['estado'] === 'cancelada';
                        $pendiente = $r['estado'] === 'pendiente_pago';
                        $vigente   = !$cancelada && !$pasada;

                        [$badgeClase, $badgeTexto] = match (true) {
                            $cancelada            => ['bg-slate-100 text-slate-500',   'Cancelada'],
                            $pendiente && $pasada => ['bg-red-100 text-red-700',       'Vencida sin pago'],
                            $pendiente            => ['bg-yellow-100 text-yellow-700', 'Pendiente de pago'],
                            $pasada               => ['bg-slate-100 text-slate-500',   'Finalizada'],
                            default               => ['bg-green-100 text-green-700',   'Confirmada'],
                        };
                    ?>
                    <div class="flex items-start gap-4 px-5 py-4 hover:bg-slate-50 transition">
                        <!-- Icono fecha -->
                        <div class="w-12 h-12 rounded-xl bg-primary/10 flex flex-col items-center justify-center shrink-0 text-primary">
                            <span class="text-xs font-bold leading-none"><?= habbit_fecha_es('M', $r['fecha_reserva']) ?></span>
                            <span class="text-lg font-extrabold leading-none"><?= date('d', strtotime($r['fecha_reserva'])) ?></span>
                        </div>

                        <div class="flex-1 min-w-0">
                            <p class="font-semibold text-dark text-sm truncate"><?= htmlspecialchars($r['espacio']) ?></p>
                            <p class="text-xs text-slate-500 mt-0.5">
                                <?= date('d/m/Y', strtotime($r['fecha_reserva'])) ?>
                                &nbsp;·&nbsp;
                                <?= substr($r['hora_inicio'], 0, 5) ?> – <?= substr($r['hora_fin'], 0, 5) ?>
                                &nbsp;·&nbsp;
                                $<?= number_format((float)($r['precio_total'] ?? 0), 0, ',', '.') ?>
                            </p>

                            <?php if ($pendiente && !empty($r['limite_pago'])): ?>
                            <p class="text-[11px] text-amber-600 font-semibold mt-1.5">
                                <i class="fa-solid fa-hourglass-half"></i>
                                Paga antes del <?= date('d/m/Y \a \l\a\s H:i', strtotime($r['limite_pago'])) ?>
                                o la reserva se cancelará sola.
                            </p>
                            <?php endif; ?>

                            <?php if (!$cancelada && !empty($r['codigo_confirmacion'])): ?>
                            <div class="mt-2 inline-flex items-center gap-2 bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-1.5">
                                <span class="text-[10px] uppercase tracking-wide text-slate-400 font-semibold">Código</span>
                                <span class="font-mono text-sm font-bold text-dark tracking-widest"><?= htmlspecialchars($r['codigo_confirmacion']) ?></span>
                            </div>
                            <p class="text-[11px] text-slate-400 mt-1">
                                <?php if (!empty($r['codigo_verificado_en'])): ?>
                                <i class="fa-solid fa-circle-check text-green-500"></i>
                                Verificado en portería el <?= date('d/m/Y H:i', strtotime($r['codigo_verificado_en'])) ?>
                                <?php else: ?>
                                Muéstralo al administrador o al celador el día de tu reserva.
                                <?php endif; ?>
                            </p>
                            <?php endif; ?>
                        </div>

                        <div class="flex flex-col items-end gap-2 shrink-0">
                            <span class="<?= $badgeClase ?> text-xs px-2.5 py-1 rounded-full font-medium">
                                <?= $badgeTexto ?>
                            </span>

                            <?php if ($pendiente && !$pasada): ?>
                            <a href="<?= BASE_URL ?>views/titular/estado_cuenta.php"
                               class="text-xs px-3 py-1.5 rounded-lg bg-primary text-white hover:bg-blue-500 transition font-medium">
                                <i class="fa-solid fa-credit-card mr-1"></i>Ir a pagar
                            </a>
                            <?php endif; ?>

                            <?php if ($vigente): ?>
                            <form method="POST" action="<?= BASE_URL ?>routes/reservas.php"
                                  onsubmit="return confirm('¿Cancelar esta reserva?')">
                                <?= Auth::campoCsrf() ?>
                                <input type="hidden" name="action" value="cancelar_reserva">
                                <input type="hidden" name="id"     value="<?= $r['id'] ?>">
                                <button class="text-xs px-3 py-1.5 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 transition">
                                    Cancelar
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

</main>

<script>
function calcularTotal() {
    const sel     = document.getElementById('resEspacio');
    const inicio  = document.getElementById('resHoraInicio')?.value;
    const fin     = document.getElementById('resHoraFin')?.value;
    const caja    = document.getElementById('resumenCosto');
    if (!sel || !caja) return;

    const precio = Number.parseFloat(sel.selectedOptions[0]?.dataset.precio || 0);
    if (!precio || !inicio || !fin || fin <= inicio) {
        caja.classList.add('hidden');
        return;
    }

    const [hi, mi] = inicio.split(':').map(Number);
    const [hf, mf] = fin.split(':').map(Number);
    const horas    = ((hf * 60 + mf) - (hi * 60 + mi)) / 60;
    const horasTxt = Number.isInteger(horas) ? horas : horas.toFixed(1).replace('.', ',');

    setTxt('resumenDetalle', `${horasTxt} h × $${precio.toLocaleString('es-CO')}`);
    setTxt('resumenTotal',   '$' + Math.round(horas * precio).toLocaleString('es-CO'));
    caja.classList.remove('hidden');
}
</script>

</div></body></html>
