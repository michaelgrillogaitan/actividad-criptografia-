<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/TicketModel.php';

Auth::requerir('celador');

$tm     = new TicketModel();
$misTickets = $tm->getByUsuario($_SESSION['usuario_id']);

$abiertos   = count(array_filter($misTickets, fn($t) => $t['estado'] === 'abierto'));
$enProceso  = count(array_filter($misTickets, fn($t) => $t['estado'] === 'en_proceso'));
$cerrados   = count(array_filter($misTickets, fn($t) => $t['estado'] === 'cerrado'));

$pageTitle = 'Dashboard Celador – Kabash Retail';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-4 sm:p-6 min-h-screen">
    <!-- Encabezado móvil-first -->
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-dark">Hola, <?= htmlspecialchars($_SESSION['usuario_nombre']) ?></h1>
        <p class="text-slate-500 text-sm">Panel de reporte de incidencias</p>
    </div>

    <!-- Botón principal — CTA grande para móvil -->
    <a href="crear_ticket.php"
       class="flex items-center justify-center gap-3 bg-primary hover:bg-blue-500 text-white font-bold py-5 rounded-2xl mb-6 shadow-xl shadow-primary/30 transition text-lg">
        <i class="fa-solid fa-camera text-2xl"></i>
        Reportar incidencia
    </a>

    <!-- Stats compactos -->
    <div class="grid grid-cols-3 gap-3 mb-6">
        <div class="bg-white rounded-xl p-4 shadow-sm border border-slate-100 text-center">
            <p class="text-2xl font-black text-blue-600"><?= $abiertos ?></p>
            <p class="text-xs text-slate-500 mt-0.5">Abiertos</p>
        </div>
        <div class="bg-white rounded-xl p-4 shadow-sm border border-slate-100 text-center">
            <p class="text-2xl font-black text-yellow-500"><?= $enProceso ?></p>
            <p class="text-xs text-slate-500 mt-0.5">En proceso</p>
        </div>
        <div class="bg-white rounded-xl p-4 shadow-sm border border-slate-100 text-center">
            <p class="text-2xl font-black text-green-500"><?= $cerrados ?></p>
            <p class="text-xs text-slate-500 mt-0.5">Cerrados</p>
        </div>
    </div>

    <!-- Últimos tickets -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-bold text-dark">Mis últimos reportes</h2>
            <a href="mis_tickets.php" class="text-primary text-sm hover:underline">Ver todos</a>
        </div>

        <?php if (empty($misTickets)): ?>
        <div class="text-center py-8">
            <i class="fa-solid fa-clipboard-list text-slate-200 text-5xl mb-3"></i>
            <p class="text-slate-400 text-sm">Aún no has reportado ninguna incidencia.</p>
        </div>
        <?php else: ?>
        <div class="space-y-3">
            <?php foreach (array_slice($misTickets, 0, 5) as $t):
                $dot = match($t['estado']) {
                    'abierto'    => 'bg-blue-500',
                    'en_proceso' => 'bg-yellow-400',
                    'cerrado'    => 'bg-green-500',
                    default      => 'bg-slate-300',
                };
            ?>
            <div class="flex items-start gap-3 py-2.5 border-b border-slate-50 last:border-0">
                <div class="w-2.5 h-2.5 rounded-full <?= $dot ?> mt-1.5 flex-shrink-0"></div>
                <div class="flex-1 min-w-0">
                    <p class="font-medium text-dark text-sm truncate"><?= htmlspecialchars($t['titulo']) ?></p>
                    <p class="text-xs text-slate-400"><?= htmlspecialchars($t['categoria']) ?> · <?= date('d/m/Y', strtotime($t['creado_en'])) ?></p>
                </div>
                <?php if ($t['prioridad'] === 'alta'): ?>
                <span class="bg-red-100 text-red-600 text-xs font-medium px-2 py-0.5 rounded-full flex-shrink-0">Alta</span>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Tips rápidos -->
    <div class="mt-5 bg-primary/5 border border-primary/20 rounded-2xl p-4">
        <p class="text-primary font-semibold text-sm mb-2"><i class="fa-solid fa-lightbulb mr-1.5"></i>Consejos para un buen reporte</p>
        <ul class="text-slate-600 text-xs space-y-1">
            <li><i class="fa-solid fa-check text-success mr-1.5"></i>Toma una foto clara de la incidencia</li>
            <li><i class="fa-solid fa-check text-success mr-1.5"></i>Describe la ubicación exacta</li>
            <li><i class="fa-solid fa-check text-success mr-1.5"></i>Marca la prioridad correcta</li>
        </ul>
    </div>
</main>

</div></body></html>
