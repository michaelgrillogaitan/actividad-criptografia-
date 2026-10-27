<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/BaseModel.php';
require_once __DIR__ . '/../../models/ReservaModel.php';

Auth::requerir('celador');

$model    = new ReservaModel();
// Cancela las reservas que pasaron su límite de pago antes de listar, para que el
// horario quede libre y nadie vea como vigente algo ya vencido. Solo toca la BD:
// el correo de aviso lo manda cron/diario.php.
$model->cancelarVencidas();
$hoy      = date('Y-m-d');
$reservas = $model->getReservasDelDia($hoy);

$pageTitle = 'Reservas y Autorizaciones – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-4 sm:p-6 min-h-screen">

    <div class="mb-6">
        <h1 class="text-2xl font-bold text-dark">Reservas y Autorizaciones</h1>
        <p class="text-slate-500 text-sm">Verifica los códigos de reservas y de ingreso de trasteo antes de dar acceso.</p>
    </div>

    <?php include_once __DIR__ . '/../layouts/_alert.php'; ?>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- ── Verificar código ──────────────────────────────────── -->
        <div class="lg:col-span-1">
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
                <h2 class="font-bold text-dark mb-1 flex items-center gap-2">
                    <i class="fa-solid fa-qrcode text-primary"></i> Confirmar código
                </h2>
                <p class="text-xs text-slate-400 mb-4">
                    Ingresa el código de confirmación de la reserva tal como lo muestra el residente.
                </p>

                <form method="POST" action="<?= BASE_URL ?>routes/reservas.php" class="space-y-4">
                    <?= Auth::campoCsrf() ?>
                    <input type="hidden" name="action" value="confirmar_codigo">

                    <div>
                        <label for="codigoReserva" class="block text-sm font-medium text-slate-700 mb-1.5">Código *</label>
                        <input type="text" id="codigoReserva" name="codigo" required maxlength="10" autocomplete="off"
                               placeholder="Ej: A1B2C3"
                               oninput="this.value = this.value.toUpperCase()"
                               class="w-full px-4 py-3 border border-slate-200 rounded-xl text-center font-mono text-lg font-bold tracking-widest uppercase focus:outline-none focus:ring-2 focus:ring-primary/40">
                    </div>

                    <button type="submit"
                            class="w-full py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition shadow-lg shadow-primary/20">
                        <i class="fa-solid fa-circle-check mr-1.5"></i>Confirmar código
                    </button>
                </form>
            </div>

            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5 mt-4">
                <h3 class="font-semibold text-dark text-sm mb-2 flex items-center gap-2">
                    <i class="fa-solid fa-circle-info text-slate-400"></i> Ten en cuenta
                </h3>
                <ul class="text-xs text-slate-500 space-y-1.5 list-disc list-inside leading-relaxed">
                    <li>Solo son válidas las reservas <strong>pagadas</strong> (confirmadas).</li>
                    <li>El código únicamente sirve el día de la reserva.</li>
                    <li>Cada código se verifica una sola vez; si ya fue usado, el sistema lo indicará.</li>
                </ul>
            </div>

            <!-- ── Autorización de ingreso de trasteo ───────────────── -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5 mt-4">
                <h2 class="font-bold text-dark mb-1 flex items-center gap-2">
                    <i class="fa-solid fa-truck-moving text-primary"></i> Autorización de trasteo
                </h2>
                <p class="text-xs text-slate-400 mb-4">
                    Ingresa el código que el titular recibió cuando la administración autorizó su trasteo.
                </p>

                <form method="POST" action="<?= BASE_URL ?>routes/trasteos.php" class="space-y-4">
                    <?= Auth::campoCsrf() ?>
                    <input type="hidden" name="action" value="confirmar_codigo">

                    <div>
                        <label for="codigoTrasteo" class="block text-sm font-medium text-slate-700 mb-1.5">Código de trasteo *</label>
                        <input type="text" id="codigoTrasteo" name="codigo" required maxlength="10" autocomplete="off"
                               placeholder="Ej: A1B2C3"
                               oninput="this.value = this.value.toUpperCase()"
                               class="w-full px-4 py-3 border border-slate-200 rounded-xl text-center font-mono text-lg font-bold tracking-widest uppercase focus:outline-none focus:ring-2 focus:ring-primary/40">
                    </div>

                    <button type="submit"
                            class="w-full py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition shadow-lg shadow-primary/20">
                        <i class="fa-solid fa-truck-ramp-box mr-1.5"></i>Validar código
                    </button>
                </form>
            </div>
        </div>

        <!-- ── Reservas de hoy ───────────────────────────────────── -->
        <div class="lg:col-span-2">
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="font-bold text-dark flex items-center gap-2">
                        <i class="fa-solid fa-calendar-day text-primary"></i> Reservas confirmadas de hoy
                    </h2>
                    <span class="text-xs text-slate-400"><?= date('d/m/Y') ?></span>
                </div>

                <?php if (empty($reservas)): ?>
                <div class="p-12 text-center">
                    <i class="fa-solid fa-calendar-xmark text-slate-200 text-5xl mb-3"></i>
                    <p class="text-slate-500">No hay reservas confirmadas para hoy.</p>
                </div>
                <?php else: ?>
                <div class="divide-y divide-slate-100">
                    <?php foreach ($reservas as $r): ?>
                    <?php $verificada = !empty($r['codigo_verificado_en']); ?>
                    <div class="flex items-center gap-4 px-5 py-4">
                        <div class="w-12 h-12 rounded-xl <?= $verificada ? 'bg-green-100 text-green-600' : 'bg-primary/10 text-primary' ?> flex items-center justify-center shrink-0">
                            <i class="fa-solid <?= $verificada ? 'fa-circle-check' : 'fa-door-open' ?>"></i>
                        </div>

                        <div class="flex-1 min-w-0">
                            <p class="font-semibold text-dark text-sm truncate"><?= htmlspecialchars($r['espacio']) ?></p>
                            <p class="text-xs text-slate-500 mt-0.5">
                                <?= substr($r['hora_inicio'], 0, 5) ?> – <?= substr($r['hora_fin'], 0, 5) ?>
                                &nbsp;·&nbsp;
                                <?= htmlspecialchars($r['residente_nombre'] . ' ' . $r['residente_apellido']) ?>
                                <?php if ($r['torre'] && $r['apartamento']): ?>
                                &nbsp;·&nbsp;<?= htmlspecialchars($r['torre'] . ' – ' . $r['apartamento']) ?>
                                <?php endif; ?>
                            </p>
                        </div>

                        <div class="text-right shrink-0">
                            <?php if ($verificada): ?>
                            <span class="bg-green-100 text-green-700 text-xs px-2.5 py-1 rounded-full font-medium">Verificada</span>
                            <p class="text-[11px] text-slate-400 mt-1"><?= date('H:i', strtotime($r['codigo_verificado_en'])) ?></p>
                            <?php else: ?>
                            <span class="bg-slate-100 text-slate-500 text-xs px-2.5 py-1 rounded-full font-medium">Sin verificar</span>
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

</div></body></html>
