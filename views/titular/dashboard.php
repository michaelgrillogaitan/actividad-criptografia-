<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/UsuarioModel.php';
require_once __DIR__ . '/../../models/LlamadoAtencionModel.php';

Auth::requerir('titular');

$um         = new UsuarioModel();
$lam        = new LlamadoAtencionModel();
$residentes = $um->getResidentesHogar($_SESSION['usuario_id']);
$llamados   = $lam->getActivosPorUsuario((int) $_SESSION['usuario_id']);
$ubicacion  = $um->getApartamentoTitular((int) $_SESSION['usuario_id']);

$usuarioActual = $um->getById($_SESSION['usuario_id']);
$sinPlaca      = ($usuarioActual['tipo_vehiculo'] ?? 'ninguno') !== 'ninguno'
                 && empty($usuarioActual['placa_vehiculo']);

$hayLlamados = !empty($llamados);
$pageTitle   = 'Mi Dashboard – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <?php include_once __DIR__ . '/../layouts/_logo_conjunto.php'; ?>

    <div class="flex flex-wrap items-start justify-between gap-4 mb-8">
        <div>
            <h1 class="text-2xl font-bold text-dark">
                Hola, <?= htmlspecialchars($_SESSION['usuario_nombre']) ?> 👋
            </h1>
            <p class="text-slate-500">Aquí tienes el resumen de tu hogar.</p>
        </div>

        <?php if ($ubicacion): ?>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 px-5 py-3 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-primary/10 flex items-center justify-center">
                <i class="fa-solid fa-building text-primary"></i>
            </div>
            <div>
                <p class="text-[11px] uppercase tracking-wide text-slate-400 font-semibold">Tu unidad</p>
                <p class="text-sm font-bold text-dark">
                    <?= htmlspecialchars($ubicacion['torre']) ?> · Apto <?= htmlspecialchars($ubicacion['numero']) ?>
                </p>
            </div>
        </div>
        <?php else: ?>
        <div class="bg-amber-50 border border-amber-200 rounded-2xl px-5 py-3 flex items-center gap-3">
            <i class="fa-solid fa-circle-info text-amber-500"></i>
            <p class="text-xs text-amber-700">Aún no tienes un apartamento asignado. Contacta a la administración.</p>
        </div>
        <?php endif; ?>
    </div>

    <?php include_once __DIR__ . '/../layouts/_alert.php'; ?>

    <?php if (empty($residentes)): ?>
    <div class="bg-amber-50 border border-amber-300 rounded-2xl px-5 py-4 mb-6 flex items-start gap-4">
        <div class="w-10 h-10 rounded-xl bg-amber-100 flex items-center justify-center flex-shrink-0 mt-0.5">
            <i class="fa-solid fa-triangle-exclamation text-amber-500 text-lg"></i>
        </div>
        <div class="flex-1">
            <p class="font-bold text-amber-800 text-sm mb-0.5">Aún no has registrado los residentes de tu hogar</p>
            <p class="text-xs text-amber-700 leading-relaxed">
                Registra a todas las personas que viven en tu apartamento para el control de acceso del conjunto.
            </p>
        </div>
        <a href="mis_residentes.php"
           class="flex-shrink-0 bg-amber-500 hover:bg-amber-600 text-white text-xs font-semibold px-4 py-2 rounded-xl transition whitespace-nowrap">
            Registrar ahora
        </a>
    </div>
    <?php endif; ?>

    <?php if ($sinPlaca): ?>
    <div class="bg-amber-50 border border-amber-300 rounded-2xl px-5 py-4 mb-6 flex items-start gap-4">
        <div class="w-10 h-10 rounded-xl bg-amber-100 flex items-center justify-center flex-shrink-0 mt-0.5">
            <i class="fa-solid fa-car text-amber-500 text-lg"></i>
        </div>
        <div class="flex-1">
            <p class="font-bold text-amber-800 text-sm mb-0.5">Tienes un vehículo sin placa registrada</p>
            <p class="text-xs text-amber-700 leading-relaxed">
                Registra la placa de tu vehículo para que la administración pueda identificarlo en los accesos del conjunto.
            </p>
        </div>
        <a href="<?= BASE_URL ?>views/perfil.php"
           class="flex-shrink-0 bg-amber-500 hover:bg-amber-600 text-white text-xs font-semibold px-4 py-2 rounded-xl transition whitespace-nowrap">
            Registrar placa
        </a>
    </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-8">
        <a href="mis_llamados.php"
           class="bg-white rounded-2xl p-5 shadow-sm border <?= $hayLlamados ? 'border-red-200' : 'border-slate-100' ?> flex items-center gap-4 hover:shadow-md transition">
            <div class="w-12 h-12 rounded-xl <?= $hayLlamados ? 'bg-danger/15' : 'bg-success/15' ?> flex items-center justify-center">
                <i class="fa-solid <?= $hayLlamados ? 'fa-triangle-exclamation text-danger' : 'fa-shield-halved text-success' ?> text-xl"></i>
            </div>
            <div>
                <p class="text-2xl font-bold text-dark"><?= count($llamados) ?></p>
                <p class="text-sm text-slate-500">Llamados de atención</p>
            </div>
        </a>

        <a href="mis_residentes.php"
           class="bg-white rounded-2xl p-5 shadow-sm border border-slate-100 flex items-center gap-4 hover:shadow-md transition">
            <div class="w-12 h-12 rounded-xl bg-primary/10 flex items-center justify-center">
                <i class="fa-solid fa-users text-primary text-xl"></i>
            </div>
            <div>
                <p class="text-2xl font-bold text-dark"><?= count($residentes) ?></p>
                <p class="text-sm text-slate-500">Residentes registrados</p>
            </div>
        </a>

        <a href="reservas.php"
           class="bg-white rounded-2xl p-5 shadow-sm border border-slate-100 flex items-center gap-4 hover:shadow-md transition">
            <div class="w-12 h-12 rounded-xl bg-primary/10 flex items-center justify-center">
                <i class="fa-solid fa-calendar-check text-primary text-xl"></i>
            </div>
            <div>
                <p class="text-sm font-bold text-dark">Reservas</p>
                <p class="text-xs text-slate-500">Espacios comunes</p>
            </div>
        </a>

        <a href="encuestas.php"
           class="bg-white rounded-2xl p-5 shadow-sm border border-slate-100 flex items-center gap-4 hover:shadow-md transition">
            <div class="w-12 h-12 rounded-xl bg-primary/10 flex items-center justify-center">
                <i class="fa-solid fa-square-poll-vertical text-primary text-xl"></i>
            </div>
            <div>
                <p class="text-sm font-bold text-dark">Encuestas</p>
                <p class="text-xs text-slate-500">Comparte tu opinión</p>
            </div>
        </a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-bold text-dark">Tus datos</h2>
                <a href="<?= BASE_URL ?>views/perfil.php" class="text-primary text-sm hover:underline">Editar</a>
            </div>
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-400">Correo</dt>
                    <dd class="text-dark font-medium text-right break-all"><?= htmlspecialchars($usuarioActual['email'] ?? '') ?></dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-400">Teléfono</dt>
                    <dd class="text-dark font-medium text-right"><?= htmlspecialchars($usuarioActual['telefono'] ?? '—') ?></dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-400">Documento</dt>
                    <dd class="text-dark font-medium text-right"><?= htmlspecialchars($usuarioActual['documento_identidad'] ?? '—') ?></dd>
                </div>
            </dl>
        </div>

        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-bold text-dark">Llamados de atención</h2>
                <a href="mis_llamados.php" class="text-primary text-sm hover:underline">Ver todos</a>
            </div>
            <?php if (empty($llamados)): ?>
            <div class="text-center py-6">
                <i class="fa-solid fa-shield-halved text-success text-4xl mb-2"></i>
                <p class="text-slate-400 text-sm">No tienes llamados de atención activos.</p>
            </div>
            <?php else: ?>
            <div class="space-y-3">
                <?php foreach (array_slice($llamados, 0, 4) as $l): ?>
                <div class="py-2 border-b border-slate-50 last:border-0">
                    <p class="text-sm font-medium text-dark"><?= htmlspecialchars($l['motivo']) ?></p>
                    <p class="text-xs text-slate-400"><?= date('d/m/Y', strtotime($l['creado_en'])) ?></p>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</main>

</div><!-- cierre ml-64 del sidebar -->
</body>
</html>
