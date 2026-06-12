<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/TicketModel.php';

Auth::requerir(['celador','titular']);

$tm      = new TicketModel();
$tickets = $tm->getByUsuario($_SESSION['usuario_id']);
$pageTitle = 'Mis Reportes – Kabash Retail';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-4 sm:p-6 min-h-screen">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Mis reportes</h1>
            <p class="text-slate-500 text-sm"><?= count($tickets) ?> total(es)</p>
        </div>
        <a href="crear_ticket.php"
           class="bg-primary hover:bg-blue-500 text-white px-4 py-2.5 rounded-xl text-sm font-medium transition shadow-lg shadow-primary/30 flex items-center gap-2">
            <i class="fa-solid fa-plus"></i> Nuevo
        </a>
    </div>

    <?php if (!empty($_SESSION['success'])): ?>
    <div class="bg-green-50 border border-green-200 text-green-700 rounded-xl px-4 py-3 mb-4 flex items-center gap-2">
        <i class="fa-solid fa-circle-check"></i>
        <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
    </div>
    <?php endif; ?>

    <?php if (empty($tickets)): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-12 text-center">
        <i class="fa-solid fa-clipboard-list text-slate-200 text-6xl mb-4"></i>
        <p class="text-slate-500 font-medium">Sin reportes aún</p>
        <a href="crear_ticket.php" class="mt-3 inline-block text-primary text-sm hover:underline">
            Reportar primera incidencia →
        </a>
    </div>
    <?php else: ?>
    <div class="space-y-3">
        <?php foreach ($tickets as $t):
            $estadoConf = [
                'abierto'    => ['bg' => 'bg-blue-100',   'text' => 'text-blue-700',   'label' => 'Abierto'],
                'en_proceso' => ['bg' => 'bg-yellow-100', 'text' => 'text-yellow-700', 'label' => 'En proceso'],
                'cerrado'    => ['bg' => 'bg-green-100',  'text' => 'text-green-700',  'label' => 'Cerrado'],
            ];
            $ec = $estadoConf[$t['estado']] ?? $estadoConf['abierto'];
        ?>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-4 flex gap-4">
            <?php if ($t['evidencia_url'] && in_array(pathinfo($t['evidencia_url'], PATHINFO_EXTENSION), ['jpg','jpeg','png','webp'])): ?>
            <img src="<?= BASE_URL . htmlspecialchars($t['evidencia_url']) ?>"
                 class="w-16 h-16 rounded-xl object-cover flex-shrink-0">
            <?php else: ?>
            <div class="w-16 h-16 rounded-xl bg-slate-100 flex items-center justify-center flex-shrink-0">
                <i class="fa-solid fa-file-lines text-slate-300 text-2xl"></i>
            </div>
            <?php endif; ?>

            <div class="flex-1 min-w-0">
                <div class="flex items-start justify-between gap-2 mb-1">
                    <p class="font-semibold text-dark text-sm"><?= htmlspecialchars($t['titulo']) ?></p>
                    <span class="<?= $ec['bg'] ?> <?= $ec['text'] ?> text-xs font-medium px-2 py-0.5 rounded-full flex-shrink-0">
                        <?= $ec['label'] ?>
                    </span>
                </div>
                <p class="text-xs text-slate-400 mb-1"><?= htmlspecialchars($t['categoria']) ?></p>
                <p class="text-xs text-slate-500 line-clamp-2"><?= htmlspecialchars($t['descripcion']) ?></p>
                <div class="flex items-center justify-between mt-2">
                    <span class="text-xs text-slate-400"><?= date('d/m/Y H:i', strtotime($t['creado_en'])) ?></span>
                    <?php if ($t['asignado_nombre']): ?>
                    <span class="text-xs text-primary flex items-center gap-1">
                        <i class="fa-solid fa-user-shield text-xs"></i>
                        <?= htmlspecialchars($t['asignado_nombre']) ?>
                    </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</main>

</div></body></html>
