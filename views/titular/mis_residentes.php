<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/UsuarioModel.php';

Auth::requerir('titular');

$um          = new UsuarioModel();
$titular_id  = (int) $_SESSION['usuario_id'];
$apartamento = $um->getApartamentoTitular($titular_id);
$residentes  = $apartamento ? $um->getResidentesHogar($titular_id) : [];

$pageTitle = 'Mis Residentes – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-dark">Mis Residentes</h1>
        <p class="text-slate-500">Registra las personas que viven en tu apartamento.</p>
    </div>

    <!-- Apartamento actual -->
    <?php if ($apartamento): ?>
    <div class="bg-primary/10 border border-primary/20 rounded-2xl px-5 py-4 mb-6 flex items-center gap-4">
        <div class="w-10 h-10 rounded-xl bg-primary/20 flex items-center justify-center flex-shrink-0">
            <i class="fa-solid fa-building text-primary"></i>
        </div>
        <div>
            <p class="text-xs text-slate-500">Tu apartamento</p>
            <p class="font-bold text-dark"><?= htmlspecialchars($apartamento['torre'] . ' – Apto ' . $apartamento['numero']) ?></p>
        </div>
    </div>
    <?php else: ?>
    <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 mb-6 flex items-center gap-2">
        <i class="fa-solid fa-circle-exclamation"></i>
        No tienes un apartamento asignado. Contacta al administrador.
    </div>
    <?php endif; ?>

    <!-- Alertas de sesión -->
    <?php foreach (['success' => 'green', 'error' => 'red'] as $key => $color): ?>
    <?php if (!empty($_SESSION[$key])): ?>
    <div class="bg-<?= $color ?>-50 border border-<?= $color ?>-200 text-<?= $color ?>-700 rounded-xl px-4 py-3 mb-5 flex items-center gap-2">
        <i class="fa-solid fa-<?= $color === 'green' ? 'circle-check' : 'circle-exclamation' ?>"></i>
        <?= htmlspecialchars($_SESSION[$key]); unset($_SESSION[$key]); ?>
    </div>
    <?php endif; ?>
    <?php endforeach; ?>

    <!-- Advertencia: sin residentes registrados -->
    <?php if ($apartamento && empty($residentes)): ?>
    <div class="bg-amber-50 border border-amber-300 rounded-2xl px-5 py-4 mb-6 flex items-start gap-4">
        <div class="w-10 h-10 rounded-xl bg-amber-100 flex items-center justify-center flex-shrink-0 mt-0.5">
            <i class="fa-solid fa-triangle-exclamation text-amber-500 text-lg"></i>
        </div>
        <div>
            <p class="font-bold text-amber-800 text-sm mb-0.5">Aún no has registrado los residentes de tu hogar</p>
            <p class="text-xs text-amber-700 leading-relaxed">
                Es importante que registres a todas las personas que viven en tu apartamento.
                Esta información es requerida por la administración para el control de acceso y la gestión del conjunto.
                Usa el formulario de la derecha para agregar a cada habitante.
            </p>
        </div>
    </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- Lista de residentes -->
        <div class="lg:col-span-2">
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="font-semibold text-dark">Personas que residen en el apartamento</h2>
                    <span class="text-xs bg-slate-100 text-slate-500 px-2.5 py-1 rounded-full"><?= count($residentes) ?> residente(s)</span>
                </div>
                <?php if (empty($residentes)): ?>
                <div class="p-10 text-center">
                    <i class="fa-solid fa-users text-slate-200 text-5xl mb-3"></i>
                    <p class="text-slate-500 text-sm font-medium">No hay residentes registrados aún.</p>
                    <p class="text-slate-400 text-xs mt-1">Usa el formulario para agregar a las personas de tu hogar.</p>
                </div>
                <?php else: ?>
                <div class="divide-y divide-slate-50">
                    <?php foreach ($residentes as $r): ?>
                    <div class="px-5 py-4 flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-full bg-primary/10 flex items-center justify-center text-primary font-bold text-sm flex-shrink-0">
                                <?= strtoupper(substr($r['nombre'], 0, 1) . substr($r['apellido'], 0, 1)) ?>
                            </div>
                            <div>
                                <p class="font-medium text-dark text-sm"><?= htmlspecialchars($r['nombre'] . ' ' . $r['apellido']) ?></p>
                                <p class="text-xs text-slate-400">
                                    Doc: <?= htmlspecialchars($r['documento_identidad']) ?>
                                    <?= $r['telefono'] ? ' · ' . htmlspecialchars($r['telefono']) : '' ?>
                                </p>
                            </div>
                        </div>
                        <form method="POST" action="<?= BASE_URL ?>routes/titular.php"
                              onsubmit="return confirm('¿Eliminar a <?= htmlspecialchars(addslashes($r['nombre'])) ?> del registro?')">
                            <input type="hidden" name="action" value="eliminar_residente">
                            <input type="hidden" name="id"     value="<?= $r['id'] ?>">
                            <?= Auth::campoCsrf() ?>
                            <button type="submit"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-red-500 hover:bg-red-50 transition"
                                    title="Eliminar">
                                <i class="fa-solid fa-trash-can"></i>
                            </button>
                        </form>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Formulario para agregar residente -->
        <?php if ($apartamento): ?>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6">
            <div class="flex items-start gap-2 bg-blue-50 border border-blue-200 text-blue-800 rounded-xl px-3 py-2.5 mb-4 text-xs leading-relaxed">
                <i class="fa-solid fa-circle-info mt-0.5"></i>
                <p>Si tu habitas en el apartamento, por favor diligencia tus datos como residente.</p>
            </div>
            <div class="flex items-center gap-3 mb-5">
                <div class="w-10 h-10 rounded-xl bg-primary/10 flex items-center justify-center">
                    <i class="fa-solid fa-user-plus text-primary"></i>
                </div>
                <div>
                    <h2 class="font-semibold text-dark text-sm">Agregar residente</h2>
                    <p class="text-xs text-slate-400">Datos del nuevo habitante</p>
                </div>
            </div>
            <form method="POST" action="<?= BASE_URL ?>routes/titular.php" class="space-y-4">
                <input type="hidden" name="action" value="agregar_residente">
                <?= Auth::campoCsrf() ?>

                <div>
                    <label for="residenteNombre" class="block text-xs font-medium text-slate-600 mb-1">Nombre *</label>
                    <input id="residenteNombre" type="text" name="nombre" required maxlength="80"
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
                <div>
                    <label for="residenteApellido" class="block text-xs font-medium text-slate-600 mb-1">Apellido *</label>
                    <input id="residenteApellido" type="text" name="apellido" required maxlength="80"
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
                <div>
                    <label for="residenteDocumento" class="block text-xs font-medium text-slate-600 mb-1">Documento de identidad *</label>
                    <input id="residenteDocumento" type="text" name="documento_identidad" required maxlength="20"
                           placeholder="Cédula o pasaporte"
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
                <div>
                    <label for="residenteTelefono" class="block text-xs font-medium text-slate-600 mb-1">Teléfono</label>
                    <input id="residenteTelefono" type="tel" name="telefono" maxlength="20"
                           placeholder="Ej: 3001234567"
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>

                <button type="submit"
                        class="w-full py-2.5 rounded-xl bg-primary hover:bg-blue-500 text-white font-semibold text-sm transition">
                    <i class="fa-solid fa-user-plus mr-2"></i>Registrar residente
                </button>
            </form>
        </div>
        <?php endif; ?>

    </div>
</main>

</div></body></html>
