<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/BaseModel.php';
require_once __DIR__ . '/../../models/ReservaModel.php';

Auth::requerir('administrador');

$model    = new ReservaModel();
$espacios = $model->getTodosEspacios();
$reservas = $model->getTodasReservas();
$tab      = filter_input(INPUT_GET, 'tab', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'espacios';
$pageTitle = 'Reservas – Kabash Retail';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">

    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Reservas de Espacios</h1>
            <p class="text-slate-500">Gestiona los espacios disponibles y las reservas del conjunto.</p>
        </div>
        <?php if ($tab === 'espacios'): ?>
        <button onclick="document.getElementById('modalCrearEspacio').classList.remove('hidden')"
                class="bg-primary hover:bg-blue-500 text-white px-4 py-2.5 rounded-xl text-sm font-medium transition shadow-lg shadow-primary/30 flex items-center gap-2">
            <i class="fa-solid fa-plus"></i> Nuevo espacio
        </button>
        <?php endif; ?>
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

    <!-- Tabs -->
    <div class="flex gap-1 bg-slate-100 p-1 rounded-xl w-fit mb-6">
        <a href="?tab=espacios"
           class="px-5 py-2 rounded-lg text-sm font-medium transition <?= $tab === 'espacios' ? 'bg-white text-dark shadow-sm' : 'text-slate-500 hover:text-dark' ?>">
            <i class="fa-solid fa-door-open mr-1.5"></i>Espacios
        </a>
        <a href="?tab=reservas"
           class="px-5 py-2 rounded-lg text-sm font-medium transition <?= $tab === 'reservas' ? 'bg-white text-dark shadow-sm' : 'text-slate-500 hover:text-dark' ?>">
            <i class="fa-solid fa-calendar-check mr-1.5"></i>Reservas
            <?php $activas = count(array_filter($reservas, fn($r) => $r['estado'] === 'activa')); ?>
            <?php if ($activas > 0): ?>
            <span class="ml-1 bg-primary text-white text-xs px-1.5 py-0.5 rounded-full"><?= $activas ?></span>
            <?php endif; ?>
        </a>
    </div>

    <!-- ── TAB: ESPACIOS ─────────────────────────────────────────── -->
    <?php if ($tab === 'espacios'): ?>

    <?php if (empty($espacios)): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-12 text-center">
        <i class="fa-solid fa-door-open text-slate-200 text-6xl mb-4"></i>
        <p class="text-slate-500 font-medium">Sin espacios registrados</p>
        <p class="text-slate-400 text-sm">Crea el primer espacio para que los titulares puedan reservar.</p>
    </div>
    <?php else: ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <?php foreach ($espacios as $e): ?>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5 flex flex-col gap-3">
            <div class="flex items-start justify-between gap-2">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-10 h-10 rounded-xl bg-primary/10 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-door-open text-primary"></i>
                    </div>
                    <div class="min-w-0">
                        <p class="font-semibold text-dark text-sm truncate"><?= htmlspecialchars($e['nombre']) ?></p>
                        <span class="<?= $e['activo'] ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-500' ?> text-xs px-2 py-0.5 rounded-full font-medium">
                            <?= $e['activo'] ? 'Activo' : 'Inactivo' ?>
                        </span>
                    </div>
                </div>
                <span class="text-xs text-slate-400 shrink-0"><?= (int)$e['reservas_activas'] ?> reservas</span>
            </div>

            <?php if (!empty($e['descripcion'])): ?>
            <p class="text-xs text-slate-500 leading-relaxed"><?= htmlspecialchars($e['descripcion']) ?></p>
            <?php endif; ?>

            <div class="flex gap-2 mt-auto pt-1">
                <!-- Editar -->
                <button onclick="abrirEditar(<?= $e['id'] ?>, '<?= htmlspecialchars(addslashes($e['nombre'])) ?>', '<?= htmlspecialchars(addslashes($e['descripcion'] ?? '')) ?>')"
                        class="flex-1 text-xs py-1.5 rounded-lg bg-slate-50 text-slate-600 hover:bg-slate-100 transition font-medium">
                    <i class="fa-solid fa-pen mr-1"></i>Editar
                </button>
                <!-- Toggle activo -->
                <form method="POST" action="<?= BASE_URL ?>routes/reservas.php">
                    <?= Auth::campoCsrf() ?>
                    <input type="hidden" name="action" value="toggle_espacio">
                    <input type="hidden" name="id"     value="<?= $e['id'] ?>">
                    <button class="text-xs py-1.5 px-3 rounded-lg <?= $e['activo'] ? 'bg-yellow-50 text-yellow-700 hover:bg-yellow-100' : 'bg-green-50 text-green-700 hover:bg-green-100' ?> transition font-medium">
                        <?= $e['activo'] ? 'Deshabilitar' : 'Habilitar' ?>
                    </button>
                </form>
                <!-- Eliminar -->
                <?php if ((int)$e['reservas_activas'] === 0): ?>
                <form method="POST" action="<?= BASE_URL ?>routes/reservas.php"
                      onsubmit="return confirm('¿Eliminar este espacio?')">
                    <?= Auth::campoCsrf() ?>
                    <input type="hidden" name="action" value="eliminar_espacio">
                    <input type="hidden" name="id"     value="<?= $e['id'] ?>">
                    <button class="text-xs py-1.5 px-3 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 transition">
                        <i class="fa-solid fa-trash"></i>
                    </button>
                </form>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- ── TAB: RESERVAS ─────────────────────────────────────────── -->
    <?php elseif ($tab === 'reservas'): ?>

    <?php if (empty($reservas)): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-12 text-center">
        <i class="fa-solid fa-calendar-xmark text-slate-200 text-6xl mb-4"></i>
        <p class="text-slate-500 font-medium">Sin reservas registradas</p>
    </div>
    <?php else: ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-100">
                    <tr>
                        <th class="text-left px-5 py-3 font-semibold text-slate-600">Espacio</th>
                        <th class="text-left px-5 py-3 font-semibold text-slate-600">Titular</th>
                        <th class="text-left px-5 py-3 font-semibold text-slate-600">Apto</th>
                        <th class="text-left px-5 py-3 font-semibold text-slate-600">Fecha</th>
                        <th class="text-left px-5 py-3 font-semibold text-slate-600">Horario</th>
                        <th class="text-left px-5 py-3 font-semibold text-slate-600">Estado</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($reservas as $r): ?>
                    <tr class="hover:bg-slate-50 transition">
                        <td class="px-5 py-3.5 font-medium text-dark"><?= htmlspecialchars($r['espacio']) ?></td>
                        <td class="px-5 py-3.5 text-slate-600">
                            <?= htmlspecialchars($r['residente_nombre'] . ' ' . $r['residente_apellido']) ?>
                        </td>
                        <td class="px-5 py-3.5 text-slate-500">
                            <?php if ($r['torre'] && $r['apartamento']): ?>
                                <?= htmlspecialchars($r['torre']) ?> – <?= htmlspecialchars($r['apartamento']) ?>
                            <?php else: ?>
                                <span class="text-slate-300">–</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3.5 text-slate-600">
                            <?= date('d/m/Y', strtotime($r['fecha_reserva'])) ?>
                        </td>
                        <td class="px-5 py-3.5 text-slate-600">
                            <?= substr($r['hora_inicio'], 0, 5) ?> – <?= substr($r['hora_fin'], 0, 5) ?>
                        </td>
                        <td class="px-5 py-3.5">
                            <span class="<?= $r['estado'] === 'activa' ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-500' ?> text-xs px-2.5 py-1 rounded-full font-medium capitalize">
                                <?= $r['estado'] ?>
                            </span>
                        </td>
                        <td class="px-5 py-3.5 text-right">
                            <?php if ($r['estado'] === 'activa'): ?>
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
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>

</main>

<!-- Modal: Crear espacio -->
<div id="modalCrearEspacio" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">Nuevo espacio</h3>
            <button onclick="document.getElementById('modalCrearEspacio').classList.add('hidden')"
                    class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form method="POST" action="<?= BASE_URL ?>routes/reservas.php" class="space-y-4">
            <?= Auth::campoCsrf() ?>
            <input type="hidden" name="action" value="crear_espacio">
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1.5">Nombre *</label>
                <input type="text" name="nombre" required maxlength="100"
                       placeholder="Ej: Salón de Eventos, Zona BBQ…"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1.5">Descripción <span class="text-slate-400 font-normal">(opcional)</span></label>
                <textarea name="descripcion" rows="3" maxlength="500"
                          placeholder="Capacidad, normas de uso…"
                          class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40 resize-none"></textarea>
            </div>
            <div class="flex gap-3 pt-1">
                <button type="button" onclick="document.getElementById('modalCrearEspacio').classList.add('hidden')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50">Cancelar</button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition">Crear</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Editar espacio -->
<div id="modalEditarEspacio" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">Editar espacio</h3>
            <button onclick="document.getElementById('modalEditarEspacio').classList.add('hidden')"
                    class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form method="POST" action="<?= BASE_URL ?>routes/reservas.php" class="space-y-4">
            <?= Auth::campoCsrf() ?>
            <input type="hidden" name="action" value="actualizar_espacio">
            <input type="hidden" name="id"     id="editId">
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1.5">Nombre *</label>
                <input type="text" name="nombre" id="editNombre" required maxlength="100"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1.5">Descripción</label>
                <textarea name="descripcion" id="editDescripcion" rows="3" maxlength="500"
                          class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40 resize-none"></textarea>
            </div>
            <div class="flex gap-3 pt-1">
                <button type="button" onclick="document.getElementById('modalEditarEspacio').classList.add('hidden')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50">Cancelar</button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition">Guardar</button>
            </div>
        </form>
    </div>
</div>

<script>
function abrirEditar(id, nombre, descripcion) {
    document.getElementById('editId').value          = id;
    document.getElementById('editNombre').value      = nombre;
    document.getElementById('editDescripcion').value = descripcion;
    document.getElementById('modalEditarEspacio').classList.remove('hidden');
}
</script>

</div></body></html>
