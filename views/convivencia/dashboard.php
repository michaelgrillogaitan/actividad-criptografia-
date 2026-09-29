<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/TicketModel.php';

Auth::requerir('convivencia');

$tm   = new TicketModel();
$todos = $tm->getParaConvivencia([]);

$abiertos  = count(array_filter($todos, fn($t) => $t['estado'] === 'abierto'));
$enProceso = count(array_filter($todos, fn($t) => $t['estado'] === 'en_proceso'));
$cerrados  = count(array_filter($todos, fn($t) => $t['estado'] === 'cerrado'));
$total     = count($todos);

// Últimas 5 solicitudes sin importar estado
$recientes = array_slice($todos, 0, 5);

$prioridadClases = [
    'urgente' => 'bg-red-100 text-red-700',
    'media'   => 'bg-yellow-100 text-yellow-700',
    'baja'    => 'bg-green-100 text-green-700',
];
$estadoClases = [
    'abierto'    => 'bg-blue-100 text-blue-700',
    'en_proceso' => 'bg-yellow-100 text-yellow-700',
    'cerrado'    => 'bg-green-100 text-green-700',
];

$pageTitle = 'Dashboard – Convivencia';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-4 sm:p-6 min-h-screen">
    <?php include_once __DIR__ . '/../layouts/_logo_conjunto.php'; ?>
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-dark">Hola, <?= htmlspecialchars($_SESSION['usuario_nombre']) ?></h1>
        <p class="text-slate-500 text-sm">Panel de gestión de convivencia</p>
    </div>

    <!-- KPIs -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">Total asignadas</p>
                <div class="w-9 h-9 bg-blue-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-handshake text-primary"></i>
                </div>
            </div>
            <p class="text-3xl font-black text-dark leading-none"><?= $total ?></p>
        </div>

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">Abiertas</p>
                <div class="w-9 h-9 bg-blue-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-circle-exclamation text-blue-500"></i>
                </div>
            </div>
            <p class="text-3xl font-black text-blue-600 leading-none"><?= $abiertos ?></p>
        </div>

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">En proceso</p>
                <div class="w-9 h-9 bg-yellow-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-clock text-warning"></i>
                </div>
            </div>
            <p class="text-3xl font-black text-warning leading-none"><?= $enProceso ?></p>
        </div>

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">Cerradas</p>
                <div class="w-9 h-9 bg-green-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-circle-check text-success"></i>
                </div>
            </div>
            <p class="text-3xl font-black text-success leading-none"><?= $cerrados ?></p>
        </div>
    </div>

    <!-- Solicitudes recientes + Acceso rápido -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

        <!-- Solicitudes recientes -->
        <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
            <div class="flex items-center justify-between mb-4">
                <p class="font-bold text-dark">Solicitudes recientes</p>
                <a href="tickets.php" class="text-sm text-primary font-medium hover:underline">Ver todas</a>
            </div>

            <?php if (empty($recientes)): ?>
                <div class="text-center py-10 text-slate-400">
                    <i class="fa-solid fa-inbox text-3xl mb-2"></i>
                    <p class="text-sm">No tienes solicitudes asignadas</p>
                </div>
            <?php else: ?>
                <div class="space-y-3">
                    <?php foreach ($recientes as $t): ?>
                    <a href="tickets.php" class="flex items-start gap-3 p-3 rounded-xl hover:bg-slate-50 transition group">
                        <div class="w-9 h-9 rounded-xl bg-slate-100 flex items-center justify-center shrink-0 mt-0.5">
                            <i class="fa-solid fa-handshake text-slate-500 text-sm"></i>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-semibold text-dark truncate group-hover:text-primary transition">
                                #<?= $t['id'] ?> – <?= htmlspecialchars($t['titulo']) ?>
                            </p>
                            <p class="text-xs text-slate-400 mt-0.5">
                                <?= htmlspecialchars($t['creador_nombre'] ?? '') ?>
                                · <?= substr($t['creado_en'], 0, 10) ?>
                            </p>
                        </div>
                        <div class="flex flex-col items-end gap-1 shrink-0">
                            <span class="text-xs px-2 py-0.5 rounded-full font-medium <?= $estadoClases[$t['estado']] ?? 'bg-slate-100 text-slate-600' ?>">
                                <?= ucfirst(str_replace('_', ' ', $t['estado'])) ?>
                            </span>
                            <span class="text-xs px-2 py-0.5 rounded-full font-medium <?= $prioridadClases[$t['prioridad']] ?? 'bg-slate-100 text-slate-500' ?>">
                                <?= ucfirst($t['prioridad'] ?? 'media') ?>
                            </span>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Acceso rápido -->
        <div class="space-y-4">
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
                <p class="font-bold text-dark mb-4">Acceso rápido</p>
                <div class="space-y-2">
                    <a href="tickets.php"
                       class="flex items-center gap-3 p-3 rounded-xl bg-slate-50 hover:bg-primary/10 hover:text-primary transition text-sm font-medium text-slate-700">
                        <i class="fa-solid fa-handshake w-5 text-center"></i>
                        Solicitudes asignadas
                    </a>
                    <a href="tickets.php?estado=abierto"
                       class="flex items-center gap-3 p-3 rounded-xl bg-slate-50 hover:bg-blue-50 hover:text-blue-600 transition text-sm font-medium text-slate-700">
                        <i class="fa-solid fa-circle-exclamation w-5 text-center text-blue-500"></i>
                        Solo abiertas (<?= $abiertos ?>)
                    </a>
                    <a href="tickets.php?estado=en_proceso"
                       class="flex items-center gap-3 p-3 rounded-xl bg-slate-50 hover:bg-yellow-50 hover:text-yellow-600 transition text-sm font-medium text-slate-700">
                        <i class="fa-solid fa-clock w-5 text-center text-warning"></i>
                        En proceso (<?= $enProceso ?>)
                    </a>
                </div>
            </div>

            <?php if ($total > 0): ?>
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
                <p class="font-bold text-dark mb-3">Progreso</p>
                <?php $pctCerradas = $total > 0 ? round($cerrados / $total * 100) : 0; ?>
                <div class="flex items-center justify-between mb-1.5">
                    <p class="text-xs text-slate-500">Casos cerrados</p>
                    <p class="text-xs font-bold text-success"><?= $pctCerradas ?>%</p>
                </div>
                <div class="w-full bg-slate-100 rounded-full h-2">
                    <div class="bg-success h-2 rounded-full transition-all" style="width:<?= $pctCerradas ?>%"></div>
                </div>
                <p class="text-xs text-slate-400 mt-2"><?= $cerrados ?> de <?= $total ?> solicitudes resueltas</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<?php include_once __DIR__ . '/../layouts/chatbot_widget.php'; ?>
