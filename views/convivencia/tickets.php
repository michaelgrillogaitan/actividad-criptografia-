<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/TicketModel.php';

Auth::requerir('convivencia');

$tm      = new TicketModel();
$filtros = [
    'estado'      => filter_input(INPUT_GET, 'estado',       FILTER_SANITIZE_SPECIAL_CHARS) ?? '',
    'prioridad'   => filter_input(INPUT_GET, 'prioridad',    FILTER_SANITIZE_SPECIAL_CHARS) ?? '',
    'categoria_id'=> filter_input(INPUT_GET, 'categoria_id', FILTER_SANITIZE_NUMBER_INT)    ?? '',
];
$categorias     = $tm->getCategorias();
$tickets        = $tm->getConvivencia($filtros);
$comentariosMap = $tm->getComentariosPorTickets(array_column($tickets, 'id'));
$pageTitle = 'Solicitudes – Convivencia';
?>
<?php include __DIR__ . '/../layouts/head.php'; ?>
<?php include __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-dark">Solicitudes asignadas a Convivencia</h1>
        <p class="text-slate-500">Solicitudes reenviadas por el administrador para gestión de convivencia.</p>
    </div>

    <!-- Filtros -->
    <form method="GET" class="bg-white rounded-2xl shadow-sm border border-slate-100 p-4 mb-5 flex flex-wrap gap-3 items-end">
        <div>
            <label class="block text-xs font-medium text-slate-500 mb-1">Estado</label>
            <select name="estado" class="px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <option value="">Todos</option>
                <?php foreach (['abierto','en_proceso','cerrado'] as $e): ?>
                <option value="<?= $e ?>" <?= $filtros['estado'] === $e ? 'selected' : '' ?>><?= ucfirst(str_replace('_',' ',$e)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-500 mb-1">Prioridad</label>
            <select name="prioridad" class="px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <option value="">Todas</option>
                <?php foreach (['alta','media','baja'] as $p): ?>
                <option value="<?= $p ?>" <?= $filtros['prioridad'] === $p ? 'selected' : '' ?>><?= ucfirst($p) ?></option>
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
        <a href="tickets.php" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50 transition">
            Limpiar
        </a>
        <span class="ml-auto text-sm text-slate-400"><?= count($tickets) ?> solicitud(es)</span>
    </form>

    <!-- Alertas -->
    <?php if (!empty($_SESSION['success'])): ?>
    <div class="bg-green-50 border border-green-200 text-green-700 rounded-xl px-4 py-3 mb-4 flex items-center gap-2">
        <i class="fa-solid fa-circle-check"></i>
        <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
    </div>
    <?php endif; ?>

    <!-- Kanban -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <?php
        $columnas = [
            'abierto'    => ['label' => 'Abiertos',   'color' => 'bg-blue-500',   'bg' => 'bg-blue-50',   'border' => 'border-blue-200'],
            'en_proceso' => ['label' => 'En proceso',  'color' => 'bg-yellow-500', 'bg' => 'bg-yellow-50', 'border' => 'border-yellow-200'],
            'cerrado'    => ['label' => 'Cerrados',    'color' => 'bg-green-500',  'bg' => 'bg-green-50',  'border' => 'border-green-200'],
        ];
        foreach ($columnas as $estado => $col):
            $grupo = array_filter($tickets, fn($t) => $t['estado'] === $estado);
        ?>
        <div class="<?= $col['bg'] ?> <?= $col['border'] ?> border rounded-2xl p-4">
            <div class="flex items-center gap-2 mb-4">
                <div class="w-3 h-3 rounded-full <?= $col['color'] ?>"></div>
                <h3 class="font-bold text-dark text-sm"><?= $col['label'] ?></h3>
                <span class="ml-auto <?= $col['color'] ?> text-white text-xs font-bold px-2 py-0.5 rounded-full">
                    <?= count($grupo) ?>
                </span>
            </div>

            <div class="space-y-3">
                <?php foreach ($grupo as $t): ?>
                <?php
                $prioIcon = match($t['prioridad']) {
                    'alta'  => '<i class="fa-solid fa-arrow-up text-red-500"></i>',
                    'media' => '<i class="fa-solid fa-minus text-yellow-500"></i>',
                    default => '<i class="fa-solid fa-arrow-down text-green-500"></i>',
                };
                $origenBadge = $t['creador_rol'] === 'celador'
                    ? '<span class="text-xs bg-orange-100 text-orange-600 px-2 py-0.5 rounded-full font-medium">Celador</span>'
                    : '<span class="text-xs bg-blue-100 text-blue-600 px-2 py-0.5 rounded-full font-medium">Residente</span>';
                ?>
                <div class="bg-white rounded-xl p-4 shadow-sm border border-white">
                    <div class="flex items-start justify-between gap-2 mb-1">
                        <p class="font-semibold text-dark text-sm flex-1"><?= htmlspecialchars($t['titulo']) ?></p>
                        <?= $prioIcon ?>
                    </div>
                    <div class="flex items-center gap-2 mb-2">
                        <?= $origenBadge ?>
                        <span class="text-xs text-slate-400"><i class="fa-solid fa-tag mr-1"></i><?= htmlspecialchars($t['categoria']) ?></span>
                    </div>
                    <p class="text-xs text-slate-400 mb-3 line-clamp-2"><?= htmlspecialchars($t['descripcion']) ?></p>

                    <?php if ($t['evidencia_url']): ?>
                    <a href="<?= BASE_URL . htmlspecialchars($t['evidencia_url']) ?>" target="_blank"
                       class="text-xs text-primary hover:underline flex items-center gap-1 mb-2">
                        <i class="fa-solid fa-paperclip"></i> Evidencia
                    </a>
                    <?php endif; ?>

                    <div class="flex items-center justify-between text-xs text-slate-400 mb-3">
                        <span><?= htmlspecialchars($t['creador_nombre'] . ' ' . $t['creador_apellido']) ?></span>
                        <span><?= date('d/m/Y', strtotime($t['creado_en'])) ?></span>
                    </div>

                    <!-- Cambio de estado -->
                    <form method="POST" action="<?= BASE_URL ?>routes/tickets.php" class="flex gap-1.5 mb-2">
                        <input type="hidden" name="action"    value="actualizar_estado">
                        <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                        <?= Auth::campoCsrf() ?>
                        <select name="estado"
                                class="flex-1 px-2 py-1.5 border border-slate-200 rounded-lg text-xs focus:outline-none">
                            <?php foreach (['abierto','en_proceso','cerrado'] as $e): ?>
                            <option value="<?= $e ?>" <?= $t['estado'] === $e ? 'selected' : '' ?>>
                                <?= ucfirst(str_replace('_',' ',$e)) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit"
                                class="bg-purple-600 text-white px-2.5 py-1.5 rounded-lg text-xs hover:bg-purple-700 transition">
                            OK
                        </button>
                    </form>
                    <!-- Comentarios / respuestas -->
                    <?php if (!empty($comentariosMap[$t['id']])): ?>
                    <div class="border-t border-slate-100 pt-2 mt-1 space-y-1.5 mb-2">
                        <?php foreach ($comentariosMap[$t['id']] as $c): ?>
                        <div class="bg-purple-50 rounded-lg px-2.5 py-1.5">
                            <p class="text-[10px] font-semibold text-purple-700">
                                <?= htmlspecialchars($c['nombre'] . ' ' . $c['apellido']) ?>
                                <span class="font-normal text-slate-400 ml-1"><?= date('d/m H:i', strtotime($c['creado_en'])) ?></span>
                            </p>
                            <p class="text-xs text-slate-700 mt-0.5"><?= nl2br(htmlspecialchars($c['comentario'])) ?></p>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                    <!-- Formulario respuesta -->
                    <form method="POST" action="<?= BASE_URL ?>routes/tickets.php" class="flex gap-1.5">
                        <input type="hidden" name="action"    value="responder">
                        <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                        <?= Auth::campoCsrf() ?>
                        <input type="text" name="comentario" required maxlength="500"
                               placeholder="Escribir respuesta…"
                               class="flex-1 px-2 py-1.5 border border-slate-200 rounded-lg text-xs focus:outline-none focus:ring-1 focus:ring-purple-300">
                        <button type="submit"
                                class="bg-purple-600 text-white px-2.5 py-1.5 rounded-lg text-xs hover:bg-purple-700 transition" title="Enviar respuesta">
                            <i class="fa-solid fa-paper-plane"></i>
                        </button>
                    </form>
                </div>
                <?php endforeach; ?>

                <?php if (empty($grupo)): ?>
                <div class="text-center py-6 text-slate-400 text-sm">
                    <i class="fa-solid fa-inbox text-2xl mb-1 block"></i>Sin solicitudes
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</main>

</div></body></html>
