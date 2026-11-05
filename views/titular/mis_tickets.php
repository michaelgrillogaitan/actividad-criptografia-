<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/TicketModel.php';
require_once __DIR__ . '/../../models/TrasteoModel.php';

Auth::requerir('titular');

$tm      = new TicketModel();
// Las solicitudes terminadas por Administración o Convivencia se archivan y salen
// del listado normal; con este filtro el titular puede consultarlas.
$verArchivadas = !empty(filter_input(INPUT_GET, 'archivadas', FILTER_SANITIZE_NUMBER_INT));
$filtros = [
    'estado'      => filter_input(INPUT_GET, 'estado',      FILTER_SANITIZE_SPECIAL_CHARS) ?? '',
    'categoria_id'=> filter_input(INPUT_GET, 'categoria_id', FILTER_SANITIZE_SPECIAL_CHARS) ?? '',
    'archivados'  => $verArchivadas ? 1 : 0,
];
$categorias  = $tm->getCategorias('titular');
// Igual que en la vista del admin: archiva las autorizaciones de vehículo
// resueltas hace más de 24 h antes de listar.
$tm->archivarPermisosVehiculoVencidos();
$tickets     = $tm->getByUsuario($_SESSION['usuario_id'], $filtros);
$ticketIds   = array_column($tickets, 'id');
$comentarios = $tm->getComentariosPorTickets($ticketIds);
// Solo los documentos que el Contador dirigió al propietario
$documentos  = $tm->getDocumentosPorTickets($ticketIds, true);
// Autorizaciones de trasteo con su código de portería, si hay alguna.
$trasteos    = (new TrasteoModel())->getPorTickets($ticketIds);
$pageTitle = 'Mis Solicitudes – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Mis Solicitudes</h1>
            <p class="text-slate-500"><?= $verArchivadas ? 'Solicitudes que Administración o Convivencia ya terminaron.' : 'Seguimiento de tus reportes e incidencias.' ?></p>
        </div>
        <div class="flex flex-wrap items-center gap-2 no-print">
            <div class="flex rounded-xl overflow-hidden border border-slate-200">
                <a href="mis_tickets.php"
                   class="flex items-center gap-1.5 px-4 py-2.5 text-sm font-semibold transition
                          <?= $verArchivadas ? 'bg-white text-slate-600 hover:bg-slate-50' : 'bg-primary text-white' ?>">
                    <i class="fa-solid fa-inbox text-xs"></i> Activas
                </a>
                <a href="mis_tickets.php?archivadas=1"
                   class="flex items-center gap-1.5 px-4 py-2.5 text-sm font-semibold transition
                          <?= $verArchivadas ? 'bg-primary text-white' : 'bg-white text-slate-600 hover:bg-slate-50' ?>">
                    <i class="fa-solid fa-box-archive text-xs"></i> Archivadas
                </a>
            </div>
            <a href="<?= BASE_URL ?>views/celador/crear_ticket.php"
               class="bg-primary hover:bg-blue-500 text-white px-4 py-2.5 rounded-xl text-sm font-medium transition shadow-lg shadow-primary/30 flex items-center gap-2">
                <i class="fa-solid fa-plus"></i> Nueva solicitud
            </a>
        </div>
    </div>

    <?php include_once __DIR__ . '/../layouts/_alert.php'; ?>

    <!-- Filtros -->
    <form method="GET" class="bg-white rounded-2xl shadow-sm border border-slate-100 p-4 mb-5 flex flex-wrap gap-3 items-end">
        <?php if ($verArchivadas): ?>
        <input type="hidden" name="archivadas" value="1">
        <?php endif; ?>
        <div>
            <label for="titEstado" class="block text-xs font-medium text-slate-500 mb-1">Estado</label>
            <select id="titEstado" name="estado" class="px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <option value="">Todos</option>
                <?php foreach (habbit_catalogo_estados_ticket() as $val => $info): ?>
                <option value="<?= $val ?>" <?= $filtros['estado'] === $val ? 'selected' : '' ?>><?= htmlspecialchars($info['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="w-full sm:w-auto">
            <label for="titCategoria" class="block text-xs font-medium text-slate-500 mb-1">Categoría</label>
            <select id="titCategoria" name="categoria_id" data-buscador
                    data-buscador-placeholder="Buscar categoría..."
                    class="px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <option value="">Todas</option>
                <?php foreach ($categorias as $cat): ?>
                <option value="<?= $cat['id'] ?>" <?= $filtros['categoria_id'] == $cat['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($cat['nombre']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="bg-primary text-white px-4 py-2 rounded-xl text-sm hover:bg-blue-500 transition">
            <i class="fa-solid fa-filter mr-1.5"></i>Filtrar
        </button>
        <a href="<?= $verArchivadas ? 'mis_tickets.php?archivadas=1' : 'mis_tickets.php' ?>"
           class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50 transition">
            Limpiar
        </a>
        <span class="ml-auto text-sm text-slate-400"><?= count($tickets) ?> resultado(s)</span>
    </form>

    <?php if (empty($tickets)): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-12 text-center">
        <i class="fa-solid <?= $verArchivadas ? 'fa-box-archive' : 'fa-ticket' ?> text-slate-200 text-6xl mb-4"></i>
        <p class="text-slate-500 font-medium"><?= $verArchivadas ? 'No tienes solicitudes archivadas' : 'No tienes solicitudes registradas' ?></p>
        <p class="text-slate-400 text-sm mb-5"><?= $verArchivadas ? 'Aquí aparecerán las solicitudes que Administración o Convivencia hayan terminado.' : 'Reporta una incidencia usando el botón de arriba.' ?></p>
    </div>
    <?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        <?php foreach ($tickets as $t): ?>
        <?php
        // En un caso escalado a Administración, el estado que manda es `estado_admin`;
        // el `estado` de Convivencia queda como historial (igual que en la vista del staff).
        $estadoMostrado = !empty($t['escalado_admin']) && !empty($t['estado_admin'])
                        ? $t['estado_admin']
                        : $t['estado'];
        $ec = habbit_catalogo_estados_ticket()[$estadoMostrado] ?? ['bg' => 'bg-slate-100', 'text' => 'text-slate-600', 'dot' => 'bg-slate-400', 'label' => ucfirst($estadoMostrado)];
        ?>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5 flex flex-col gap-3">
            <!-- Cabecera -->
            <div class="flex items-start justify-between gap-2">
                <div>
                    <p class="text-[11px] uppercase tracking-wide text-slate-400 font-semibold mb-1">Acciones tomadas</p>
                    <span class="<?= $ec['bg'] ?> <?= $ec['text'] ?> text-xs font-medium px-2.5 py-1 rounded-full inline-flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full <?= $ec['dot'] ?>"></span>
                        <?= $ec['label'] ?>
                    </span>
                </div>
                <span class="text-primary text-sm font-semibold" title="Número de solicitud">#<?= (int)$t['id'] ?></span>
            </div>

            <!-- Contenido -->
            <div>
                <p class="font-semibold text-dark"><?= htmlspecialchars($t['titulo']) ?></p>
                <p class="text-slate-400 text-xs mt-0.5"><?= htmlspecialchars($t['categoria']) ?></p>
                <p class="text-slate-500 text-sm mt-2 line-clamp-2"><?= htmlspecialchars($t['descripcion']) ?></p>
                <?php if (!empty($t['implicado_apto'])): ?>
                <p class="text-xs text-slate-500 mt-1.5">
                    <i class="fa-solid fa-house-circle-exclamation text-amber-400 mr-1"></i>
                    Posible implicado: <?= htmlspecialchars(trim(($t['implicado_torre'] ?? '') . ' · Apto ' . $t['implicado_apto'])) ?>
                </p>
                <?php endif; ?>
            </div>

            <!-- Evidencia -->
            <?php if ($t['evidencia_url']): ?>
            <a href="<?= BASE_URL . htmlspecialchars($t['evidencia_url']) ?>" target="_blank"
               class="flex items-center gap-2 text-primary text-xs hover:underline">
                <i class="fa-solid fa-paperclip"></i> Ver evidencia adjunta
            </a>
            <?php endif; ?>

            <!-- Autorización de ingreso de trasteo -->
            <?php $trasteo = $trasteos[(int) $t['id']] ?? null; ?>
            <?php if ($trasteo): ?>
            <?php if ($trasteo['estado'] === 'aprobado'): ?>
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3">
                <p class="text-xs font-semibold text-emerald-800 flex items-center gap-1.5">
                    <i class="fa-solid fa-circle-check"></i> Ingreso de trasteo autorizado
                </p>
                <p class="text-[11px] text-slate-500 mt-1">Presenta este código en portería:</p>
                <p class="font-mono text-2xl font-black tracking-widest text-emerald-700 mt-0.5">
                    <?= htmlspecialchars($trasteo['codigo']) ?>
                </p>
                <p class="text-[11px] <?= !empty($trasteo['usado']) ? 'text-slate-500' : 'text-emerald-700' ?> mt-1">
                    <?php if (!empty($trasteo['usado'])): ?>
                    Ya fue utilizado en portería el <?= date('d/m/Y H:i', strtotime($trasteo['verificado_en'])) ?>.
                    <?php else: ?>
                    Válido para un solo ingreso.
                    <?php endif; ?>
                </p>
                <?php if (!empty($trasteo['respuesta'])): ?>
                <p class="text-xs text-slate-600 mt-1.5 whitespace-pre-line"><?= nl2br(htmlspecialchars($trasteo['respuesta'])) ?></p>
                <?php endif; ?>
            </div>
            <?php elseif ($trasteo['estado'] === 'denegado'): ?>
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3">
                <p class="text-xs font-semibold text-red-800 flex items-center gap-1.5">
                    <i class="fa-solid fa-circle-xmark"></i> Solicitud de trasteo denegada
                </p>
                <?php if (!empty($trasteo['respuesta'])): ?>
                <p class="text-xs text-slate-600 mt-1 whitespace-pre-line"><?= nl2br(htmlspecialchars($trasteo['respuesta'])) ?></p>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3">
                <p class="text-xs font-semibold text-amber-800 flex items-center gap-1.5">
                    <i class="fa-solid fa-clock"></i> Solicitud de trasteo en revisión
                </p>
                <p class="text-[11px] text-slate-500 mt-1">
                    La administración revisará tu solicitud y te enviará aquí el código de portería.
                </p>
            </div>
            <?php endif; ?>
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

            <!-- Documentos dirigidos al propietario -->
            <?php $docsTicket = $documentos[$t['id']] ?? []; ?>
            <?php include_once __DIR__ . '/../layouts/_documentos_titular.php'; habbit_vista_documentos_titular($docsTicket); ?>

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

                <?php if (!habbit_estado_ticket_es_final($estadoMostrado)): ?>
                <form method="POST" action="<?= BASE_URL ?>routes/tickets.php?action=responder" class="flex gap-2">
                    <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                    <?= Auth::campoCsrf() ?>
                    <label for="comentario_<?= $t['id'] ?>" class="sr-only">Escribe tu respuesta</label>
                    <input type="text" id="comentario_<?= $t['id'] ?>" name="comentario"
                           placeholder="Escribe tu respuesta..."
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
