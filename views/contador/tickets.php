<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/TicketModel.php';

Auth::requerir('contador');

// Rol del listado para los botones PDF / Excel de los filtros (_filtros_solicitudes.php).
$filtroExportRol = 'contador';

$tm         = new TicketModel();
[$fechaDesde, $fechaHasta] = habbit_sol_rango_get();

$filtros = habbit_sol_filtros_get();

$categorias = $tm->getCategorias();
// Selectores del filtro por unidad: la de quien radica la solicitud o la del «posible implicado»
$torresFiltro = $tm->getTorres();
$aptosFiltro  = $tm->getApartamentosConTorre();

// Stats — sin filtro de fecha
$statsBase = $tm->getParaContador([]);

// Tickets filtrados + filtro de fecha en PHP
$tickets = $tm->getParaContador($filtros);
$tickets = habbit_sol_por_fecha($tickets, $fechaDesde, $fechaHasta);
$comentariosMap = $tm->getComentariosPorTickets(array_column($tickets, 'id'));
$documentosMap  = $tm->getDocumentosPorTickets(array_column($tickets, 'id'));

$csrfToken = Auth::generarCsrf();

$mesLabel = habbit_mes_label($fechaDesde);

$pageTitle = 'Solicitudes – Contaduría';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/solicitudes.css">

<main class="p-4 sm:p-6 min-h-screen">

    <!-- ═══ HEADER ═══ -->
    <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Solicitudes de Contaduría</h1>
            <p class="text-slate-500 text-sm mt-0.5">Solicitudes contables y financieras del conjunto residencial.</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap no-print">
            <?php include_once __DIR__ . '/../layouts/_solicitudes_mes.php'; ?>
        </div>
    </div>

    <!-- ═══ STATS CARDS ═══ -->
    <?php include_once __DIR__ . '/../layouts/_ticket_kpis.php'; ?>

    <?php
    $filtroPrefijo = 'ctk';
    $filtroEstados = ['abierto' => 'Abierto', 'en_proceso' => 'En proceso', 'cerrado' => 'Cerrado'];
    $filtroOcultos = [];
    $filtroLimpiar = 'tickets.php';
    $filtroArchivo = null;   // el contador no archiva: sin checkbox
    include_once __DIR__ . '/../layouts/_filtros_solicitudes.php';
    ?>

    <?php include_once __DIR__ . '/../layouts/_alert.php'; ?>

    <!-- ═══ MAIN: TABLE + DETAIL PANEL ═══ -->
    <div class="flex gap-5 items-start">

        <!-- ── LEFT: Table ── -->
        <div class="flex-1 min-w-0">
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                <!-- Table header -->
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h2 class="font-bold text-dark">Listado de solicitudes contables</h2>
                        <p class="text-xs text-slate-400 mt-0.5">Mostrando <span id="showingCount">0</span> resultados</p>
                    </div>
                </div>
                <!-- Table -->
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 border-b border-slate-100">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wide"># Solicitud</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wide">Categoría</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wide">Asunto</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wide">Residente / Apto</th>
                                <th class="px-4 py-3 text-center text-xs font-semibold text-slate-400 uppercase tracking-wide">Prioridad</th>
                                <th class="px-4 py-3 text-center text-xs font-semibold text-slate-400 uppercase tracking-wide">Estado</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wide">Fecha</th>
                                <th class="px-4 py-3 text-center text-xs font-semibold text-slate-400 uppercase tracking-wide">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50" id="ticketsBody">
                            <?php if (empty($tickets)): ?>
                            <tr>
                                <td colspan="8" class="px-5 py-12 text-center text-slate-400">
                                    <i class="fa-solid fa-inbox text-3xl mb-2 block"></i>
                                    Sin solicitudes con los filtros aplicados.
                                </td>
                            </tr>
                            <?php endif; ?>
                            <?php foreach ($tickets as $t):
                                [$prioBadge, $prioLabel] = habbit_sol_prioridad($t['prioridad']);
                                $estadoBadge = match($t['estado']) {
                                    'abierto'    => 'bg-blue-100 text-blue-700',
                                    'en_proceso' => 'bg-yellow-100 text-yellow-700',
                                    'cerrado'    => 'bg-green-100 text-green-700',
                                    default      => 'bg-slate-100 text-slate-600',
                                };
                                $estadoLabel = match($t['estado']) {
                                    'abierto'    => 'Abierto',
                                    'en_proceso' => 'En proceso',
                                    'cerrado'    => 'Cerrado',
                                    default      => ucfirst($t['estado']),
                                };
                                $coms = habbit_sol_comentarios($comentariosMap[$t['id']] ?? []);
                                // Documentos dirigidos al propietario; cada quien retira los suyos
                                $docs = habbit_sol_documentos($documentosMap[$t['id']] ?? [], fn($d) => (int) $d['subido_por'] === (int) $_SESSION['usuario_id']);
                                $td = habbit_sol_datos($t) + [
                                    'comentarios' => $coms,
                                    'documentos'  => $docs,
                                ];
                            ?>
                            <?php include_once __DIR__ . '/../layouts/_fila_solicitud_inicio.php'; habbit_vista_fila_solicitud_inicio($t, $td, $prioBadge, $prioLabel, $estadoBadge, $estadoLabel); ?>
                            <?php include_once __DIR__ . '/../layouts/_fila_solicitud_fin.php'; habbit_vista_fila_solicitud_fin($t); ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php include_once __DIR__ . '/../layouts/_solicitudes_paginacion.php'; ?>
            </div>
        </div>

        <?php include_once __DIR__ . '/../layouts/_solicitudes_detalle.php'; ?>

    </div><!-- end main flex -->

</main>

<script src="<?= BASE_URL ?>assets/js/solicitudes.js?v=<?= @filemtime(ROOT_DIR . '/assets/js/solicitudes.js') ?>"></script>
<script>
const BASE_URL  = '<?= addslashes(BASE_URL) ?>';
const CSRF_NAME = '_csrf';
const CSRF      = '<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>';
// Lo que cambia de esta vista para el código compartido de assets/js/solicitudes.js
const SOLICITUDES = { prefijo: 'ctk', rol: 'contador', csvArchivo: 'solicitudes_contaduria.csv', csvAsignado: false, paramsMes: {} };

function abrirDetalle(t, rowEl) {
    if (activeRow) activeRow.classList.remove('selected');
    activeRow = rowEl;
    rowEl.classList.add('selected');

    const estLbl    = { abierto:'Abierto', en_proceso:'En proceso', cerrado:'Cerrado' };

    const estadoOpts = ['abierto','en_proceso','cerrado']
        .map(e => `<option value="${e}" ${t.estado===e?'selected':''}>${estLbl[e]}</option>`)
        .join('');



    const PUEDE_ADJUNTAR = true;
    // ── Documentos para el propietario (los descarga quien radicó la solicitud) ──
    const docsHtml = solHtmlDocumentos(t, PUEDE_ADJUNTAR, {
        titulo:    'Documentos para el propietario',
        notaIcono: 'fa-user-check',
        nota:      'Quien radicó la solicitud podrá descargarlos desde «Mis Solicitudes». PDF o Word, máx. 10 MB.',
        boton:     'Adjuntar documento',
    });

    const histItems = solHtmlHistorial(t);

    const panel = solAbrirVentanaDetalle();
    if (!panel) return;
    panel.innerHTML = `
    ${solHtmlCabeceraDetalle(t)}

    <div class="p-5 space-y-5">
        ${solHtmlAsunto(t)}

        ${solHtmlSolicitante(t, PUEDE_ADJUNTAR)}

        ${solHtmlMensaje(t)}

        ${docsHtml}

        <!-- Respuesta -->
        <div>
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">Respuesta al solicitante</p>
            <form method="POST" action="${BASE_URL}routes/tickets.php">
                <input type="hidden" name="action"    value="responder">
                <input type="hidden" name="ticket_id" value="${t.id}">
                <input type="hidden" name="${CSRF_NAME}" value="${CSRF}">
                <textarea name="comentario" required maxlength="500" rows="3" aria-label="Respuesta a quien radicó la solicitud"
                          placeholder="Escribe tu respuesta aquí..."
                          class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40 resize-none placeholder:text-slate-300"></textarea>
                <button type="submit"
                        class="w-full mt-2 flex items-center justify-center gap-2 bg-primary hover:bg-blue-500 text-white py-2.5 rounded-xl text-sm font-semibold transition shadow-sm shadow-primary/20">
                    <i class="fa-solid fa-paper-plane text-xs"></i> Responder
                </button>
            </form>

            <!-- Cambiar estado -->
            <form method="POST" action="${BASE_URL}routes/tickets.php" class="flex gap-1.5 mt-2">
                <input type="hidden" name="action"    value="actualizar_estado">
                <input type="hidden" name="ticket_id" value="${t.id}">
                <input type="hidden" name="${CSRF_NAME}" value="${CSRF}">
                <select name="estado" aria-label="Estado de la solicitud"
                        class="flex-1 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    ${estadoOpts}
                </select>
                <button type="submit"
                        class="flex items-center gap-1.5 border border-slate-200 hover:bg-slate-100 text-slate-600 px-3 py-2 rounded-xl text-sm font-medium transition whitespace-nowrap">
                    <i class="fa-solid fa-rotate text-xs"></i> Cambiar estado
                </button>
            </form>
        </div>

        <!-- Historial -->
        <div class="border-t border-slate-100 pt-4">
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-3">Historial de la solicitud</p>
            <div class="space-y-3">${histItems}</div>
        </div>

        ${solHtmlDescargarCaso(t)}
    </div>`;
}

// ── Init ───────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    allRows = Array.from(document.querySelectorAll('.ticket-row'));
    renderPage(1);
});
// ── Filtro de unidad: el selector de apartamentos se reconstruye según la torre.
// Se reconstruye en vez de ocultar <option> con CSS, que varios navegadores ignoran.
const APTOS_FILTRO   = <?= json_encode($aptosFiltro, JSON_UNESCAPED_UNICODE) ?>;
const APTO_FILTRO_SEL = '<?= (int) $filtros['apartamento_id'] ?: '' ?>';

</script>

</div></body></html>
