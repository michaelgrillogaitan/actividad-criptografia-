<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/BaseModel.php';
require_once __DIR__ . '/../../models/ReservaModel.php';

Auth::requerir('titular');

$model       = new ReservaModel();
$espacios    = $model->getEspaciosActivos();
$misReservas = $model->getMisReservas((int) $_SESSION['usuario_id']);
$pageTitle   = 'Mis Reservas – Kabash Retail';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">

    <div class="mb-6">
        <h1 class="text-2xl font-bold text-dark">Reservas de Espacios</h1>
        <p class="text-slate-500">Reserva los espacios comunes del conjunto.</p>
    </div>

    <?php if (!empty($_SESSION['success'])): ?>
    <div class="bg-green-50 border border-green-200 text-green-700 rounded-xl px-4 py-3 mb-5 flex items-center gap-2">
        <i class="fa-solid fa-circle-check"></i>
        <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
    </div>
    <?php endif; ?>
    <?php if (!empty($_SESSION['error'])): ?>
    <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 mb-5 flex items-center gap-2">
        <i class="fa-solid fa-circle-exclamation"></i>
        <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
    </div>
    <?php endif; ?>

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
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Espacio *</label>
                        <select name="espacio_id" required
                                class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40 bg-white">
                            <option value="">Selecciona un espacio…</option>
                            <?php foreach ($espacios as $e): ?>
                            <option value="<?= $e['id'] ?>"><?= htmlspecialchars($e['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Fecha *</label>
                        <input type="date" name="fecha" required
                               min="<?= date('Y-m-d') ?>"
                               class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-sm font-medium text-slate-700 mb-1.5">Hora inicio *</label>
                            <input type="time" name="hora_inicio" required
                                   class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 mb-1.5">Hora fin *</label>
                            <input type="time" name="hora_fin" required
                                   class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                        </div>
                    </div>

                    <button type="submit"
                            class="w-full py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition shadow-lg shadow-primary/20">
                        <i class="fa-solid fa-calendar-check mr-1.5"></i>Confirmar reserva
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
                        $pasada  = $r['fecha_reserva'] < date('Y-m-d');
                        $activa  = $r['estado'] === 'activa';
                    ?>
                    <div class="flex items-center gap-4 px-5 py-4 hover:bg-slate-50 transition">
                        <!-- Icono fecha -->
                        <div class="w-12 h-12 rounded-xl bg-primary/10 flex flex-col items-center justify-center shrink-0 text-primary">
                            <span class="text-xs font-bold leading-none"><?= date('M', strtotime($r['fecha_reserva'])) ?></span>
                            <span class="text-lg font-extrabold leading-none"><?= date('d', strtotime($r['fecha_reserva'])) ?></span>
                        </div>

                        <div class="flex-1 min-w-0">
                            <p class="font-semibold text-dark text-sm truncate"><?= htmlspecialchars($r['espacio']) ?></p>
                            <p class="text-xs text-slate-500 mt-0.5">
                                <?= date('d/m/Y', strtotime($r['fecha_reserva'])) ?>
                                &nbsp;·&nbsp;
                                <?= substr($r['hora_inicio'], 0, 5) ?> – <?= substr($r['hora_fin'], 0, 5) ?>
                            </p>
                        </div>

                        <div class="flex items-center gap-3 shrink-0">
                            <span class="<?= $activa && !$pasada ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-500' ?> text-xs px-2.5 py-1 rounded-full font-medium capitalize">
                                <?php if ($r['estado'] === 'cancelada'): ?>Cancelada
                                <?php elseif ($pasada): ?>Finalizada
                                <?php else: ?>Activa
                                <?php endif; ?>
                            </span>

                            <?php if ($activa && !$pasada): ?>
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

</div></body></html>
