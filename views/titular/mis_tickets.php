<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/TicketModel.php';

Auth::requerir('titular');

$tm      = new TicketModel();
$filtros = [
    'estado'      => filter_input(INPUT_GET, 'estado',      FILTER_SANITIZE_SPECIAL_CHARS) ?? '',
    'categoria_id'=> filter_input(INPUT_GET, 'categoria_id', FILTER_SANITIZE_SPECIAL_CHARS) ?? '',
];
$categorias  = $tm->getCategorias('titular');
$tickets     = $tm->getByUsuario($_SESSION['usuario_id'], $filtros);
$ticketIds   = array_column($tickets, 'id');
$comentarios = $tm->getComentariosPorTickets($ticketIds);
$pageTitle = 'Mis Solicitudes – Kabash Retail';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Mis Solicitudes</h1>
            <p class="text-slate-500">Seguimiento de tus reportes e incidencias.</p>
        </div>
        <a href="<?= BASE_URL ?>views/celador/crear_ticket.php"
           class="bg-primary hover:bg-blue-500 text-white px-4 py-2.5 rounded-xl text-sm font-medium transition shadow-lg shadow-primary/30 flex items-center gap-2">
            <i class="fa-solid fa-plus"></i> Nueva solicitud
        </a>
    </div>

    <?php if (!empty($_SESSION['success'])): ?>
    <div class="bg-green-50 border border-green-200 text-green-700 rounded-xl px-4 py-3 mb-5 flex items-center gap-2">
        <i class="fa-solid fa-circle-check"></i>
        <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
    </div>
    <?php endif; ?>

    <!-- Filtros -->
    <form method="GET" class="bg-white rounded-2xl shadow-sm border border-slate-100 p-4 mb-5 flex flex-wrap gap-3 items-end">
        <div>
            <label class="block text-xs font-medium text-slate-500 mb-1">Estado</label>
            <select name="estado" class="px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <option value="">Todos</option>
                <?php foreach (['abierto' => 'Abierto', 'en_proceso' => 'En proceso', 'cerrado' => 'Cerrado'] as $val => $lbl): ?>
                <option value="<?= $val ?>" <?= $filtros['estado'] === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-500 mb-1">Categoría</label>
            <select name="categoria_id" class="px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <option value="">Todas</option>
                <?php foreach ($categorias as $cat): ?>
                <?php if (strtolower($cat['nombre']) === 'otros') continue; ?>
                <option value="<?= $cat['id'] ?>" <?= $filtros['categoria_id'] == $cat['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($cat['nombre']) ?>
                </option>
                <?php endforeach; ?>
                <option value="otros" <?= $filtros['categoria_id'] === 'otros' ? 'selected' : '' ?>>Otros</option>
            </select>
        </div>
        <button type="submit" class="bg-primary text-white px-4 py-2 rounded-xl text-sm hover:bg-blue-500 transition">
            <i class="fa-solid fa-filter mr-1.5"></i>Filtrar
        </button>
        <a href="mis_tickets.php" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50 transition">
            Limpiar
        </a>
        <span class="ml-auto text-sm text-slate-400"><?= count($tickets) ?> resultado(s)</span>
    </form>

    <?php if (empty($tickets)): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-12 text-center">
        <i class="fa-solid fa-ticket text-slate-200 text-6xl mb-4"></i>
        <p class="text-slate-500 font-medium">No tienes solicitudes registradas</p>
        <p class="text-slate-400 text-sm mb-5">Reporta una incidencia usando el botón de arriba.</p>
    </div>
    <?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        <?php foreach ($tickets as $t): ?>
        <?php
        $estadoConfig = [
            'abierto'    => ['bg' => 'bg-blue-100',   'text' => 'text-blue-700',   'dot' => 'bg-blue-500',   'label' => 'Abierto'],
            'en_proceso' => ['bg' => 'bg-yellow-100', 'text' => 'text-yellow-700', 'dot' => 'bg-yellow-500', 'label' => 'En proceso'],
            'cerrado'    => ['bg' => 'bg-green-100',  'text' => 'text-green-700',  'dot' => 'bg-green-500',  'label' => 'Cerrado'],
        ];
        $prioConfig = [
            'alta'  => ['color' => 'text-red-600',    'icon' => 'fa-arrow-up',    'label' => 'Alta'],
            'media' => ['color' => 'text-yellow-600', 'icon' => 'fa-minus',       'label' => 'Media'],
            'baja'  => ['color' => 'text-green-600',  'icon' => 'fa-arrow-down',  'label' => 'Baja'],
        ];
        $ec = $estadoConfig[$t['estado']]   ?? $estadoConfig['abierto'];
        $pc = $prioConfig[$t['prioridad']]  ?? $prioConfig['media'];
        ?>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5 flex flex-col gap-3">
            <!-- Cabecera -->
            <div class="flex items-start justify-between gap-2">
                <span class="<?= $ec['bg'] ?> <?= $ec['text'] ?> text-xs font-medium px-2.5 py-1 rounded-full flex items-center gap-1.5">
                    <span class="w-1.5 h-1.5 rounded-full <?= $ec['dot'] ?>"></span>
                    <?= $ec['label'] ?>
                </span>
                <span class="<?= $pc['color'] ?> text-xs font-medium flex items-center gap-1">
                    <i class="fa-solid <?= $pc['icon'] ?> text-xs"></i>
                    <?= $pc['label'] ?>
                </span>
            </div>

            <!-- Contenido -->
            <div>
                <p class="font-semibold text-dark"><?= htmlspecialchars($t['titulo']) ?></p>
                <p class="text-slate-400 text-xs mt-0.5"><?= htmlspecialchars($t['categoria']) ?></p>
                <p class="text-slate-500 text-sm mt-2 line-clamp-2"><?= htmlspecialchars($t['descripcion']) ?></p>
            </div>

            <!-- Evidencia -->
            <?php if ($t['evidencia_url']): ?>
            <a href="<?= BASE_URL . htmlspecialchars($t['evidencia_url']) ?>" target="_blank"
               class="flex items-center gap-2 text-primary text-xs hover:underline">
                <i class="fa-solid fa-paperclip"></i> Ver evidencia adjunta
            </a>
            <?php endif; ?>

            <!-- Footer -->
            <div class="flex items-center justify-between text-xs text-slate-400 pt-2 border-t border-slate-50">
                <span><?= date('d/m/Y H:i', strtotime($t['creado_en'])) ?></span>
                <?php if ($t['asignado_nombre']): ?>
                <span class="flex items-center gap-1">
                    <i class="fa-solid fa-user-shield"></i>
                    <?= htmlspecialchars($t['asignado_nombre']) ?>
                </span>
                <?php endif; ?>
            </div>

            <!-- Respuestas -->
            <?php $coments = $comentarios[$t['id']] ?? []; ?>
            <div class="border-t border-slate-100 pt-3">
                <p class="text-xs font-semibold text-slate-500 mb-2 flex items-center gap-1.5">
                    <i class="fa-solid fa-comments"></i>
                    Respuestas
                    <?php if ($coments): ?>
                    <span class="bg-primary text-white text-[10px] px-1.5 py-0.5 rounded-full"><?= count($coments) ?></span>
                    <?php endif; ?>
                </p>

                <?php if (empty($coments)): ?>
                <p class="text-xs text-slate-400 italic mb-3">Sin respuestas aún.</p>
                <?php else: ?>
                <div class="space-y-2 mb-3 max-h-40 overflow-y-auto pr-1">
                    <?php foreach ($coments as $c): ?>
                    <div class="bg-blue-50 rounded-xl px-3 py-2">
                        <div class="flex justify-between items-center mb-0.5">
                            <span class="text-xs font-semibold text-blue-700">
                                <?= htmlspecialchars($c['nombre'] . ' ' . $c['apellido']) ?>
                            </span>
                            <span class="text-[10px] text-slate-400">
                                <?= date('d/m/Y H:i', strtotime($c['creado_en'])) ?>
                            </span>
                        </div>
                        <p class="text-sm text-slate-600"><?= nl2br(htmlspecialchars($c['comentario'])) ?></p>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <?php if ($t['estado'] !== 'cerrado'): ?>
                <form method="POST" action="<?= BASE_URL ?>routes/tickets.php?action=responder" class="flex gap-2">
                    <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                    <?= Auth::campoCsrf() ?>
                    <input type="text" name="comentario" placeholder="Escribe tu respuesta..."
                           class="flex-1 px-3 py-1.5 text-sm border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-primary/40"
                           required maxlength="500">
                    <button type="submit"
                            class="bg-primary hover:bg-blue-500 text-white px-3 py-1.5 rounded-xl text-sm transition">
                        <i class="fa-solid fa-paper-plane"></i>
                    </button>
                </form>
                <?php else: ?>
                <p class="text-xs text-slate-400 italic">Este ticket está cerrado.</p>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</main>

</div></body></html>
