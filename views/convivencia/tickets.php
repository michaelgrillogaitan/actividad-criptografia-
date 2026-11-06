<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/TicketModel.php';

Auth::requerir('convivencia');

// Rol del listado para los botones PDF / Excel de los filtros (_filtros_solicitudes.php).
$filtroExportRol = 'convivencia';

$tm         = new TicketModel();
[$fechaDesde, $fechaHasta] = habbit_sol_rango_get();

// Los casos Archivados salen del listado y solo se ven con este filtro
$verArchivadas = !empty(filter_input(INPUT_GET, 'archivadas', FILTER_SANITIZE_NUMBER_INT));

$filtros = habbit_sol_filtros_get() + [
    'archivados'   => $verArchivadas ? 1 : 0,
];

$categorias = $tm->getCategorias();
// Selectores del filtro por unidad: la de quien radica la solicitud o la del «posible implicado»
$torresFiltro = $tm->getTorres();
$aptosFiltro  = $tm->getApartamentosConTorre();

// Stats — sin filtro de fecha
$statsBase = $tm->getParaConvivencia([]);

// Tickets filtrados + filtro de fecha en PHP
$tickets = $tm->getParaConvivencia($filtros);
$tickets = habbit_sol_por_fecha($tickets, $fechaDesde, $fechaHasta);
// Solo administrador y convivencia piden las notas internas (segundo parámetro).
$comentariosMap = $tm->getComentariosPorTickets(array_column($tickets, 'id'), true);
$documentosMap  = $tm->getDocumentosPorTickets(array_column($tickets, 'id'));
// Medidas aplicadas: las registra el Admin en los casos que Convivencia le reenvía;
// aquí solo se consultan, en modo lectura.
$medidasMap     = $tm->getMedidasPorTickets(array_column($tickets, 'id'));

$csrfToken = Auth::generarCsrf();

$mesLabel = habbit_mes_label($fechaDesde);

$pageTitle = 'Solicitudes – Convivencia';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/solicitudes.css">

<main class="p-4 sm:p-6 min-h-screen">

    <!-- ═══ HEADER ═══ -->
    <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Solicitudes de Convivencia</h1>
            <p class="text-slate-500 text-sm mt-0.5">Solicitudes asignadas al comité de convivencia del conjunto residencial.</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap no-print">
            <?php include_once __DIR__ . '/../layouts/_solicitudes_mes.php'; ?>
        </div>
    </div>

    <!-- ═══ STATS CARDS ═══ -->
    <?php include_once __DIR__ . '/../layouts/_ticket_kpis.php'; ?>

    <?php
    $filtroPrefijo = 'cvk';
    $filtroEstados = array_combine(
        habbit_estados_convivencia(),
        array_map(fn($v) => habbit_catalogo_estados_ticket()[$v]['label'], habbit_estados_convivencia())
    );
    $filtroOcultos = [];
    $filtroLimpiar = 'tickets.php';
    $filtroArchivo = 'Ver archivados';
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
                        <h2 class="font-bold text-dark">Listado de solicitudes asignadas</h2>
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
                                <!-- Solo Convivencia ve esta columna: es el ciclo que lleva el Admin
                                     sobre los casos que se le escalaron. En blanco si nunca se designó. -->
                                <th class="px-4 py-3 text-center text-xs font-semibold text-slate-400 uppercase tracking-wide">Estado designado por admin</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wide">Fecha</th>
                                <th class="px-4 py-3 text-center text-xs font-semibold text-slate-400 uppercase tracking-wide">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50" id="ticketsBody">
                            <?php if (empty($tickets)): ?>
                            <tr>
                                <td colspan="9" class="px-5 py-12 text-center text-slate-400">
                                    <i class="fa-solid fa-inbox text-3xl mb-2 block"></i>
                                    Sin solicitudes con los filtros aplicados.
                                </td>
                            </tr>
                            <?php endif; ?>
                            <?php foreach ($tickets as $t):
                                [$prioBadge, $prioLabel] = habbit_sol_prioridad($t['prioridad']);
                                $estadoInfo  = habbit_catalogo_estados_ticket()[$t['estado']] ?? ['bg' => 'bg-slate-100', 'text' => 'text-slate-600', 'label' => ucfirst($t['estado'])];
                                $estadoBadge = $estadoInfo['bg'] . ' ' . $estadoInfo['text'];
                                $estadoLabel = $estadoInfo['label'];
                                $comsTicket = $comentariosMap[$t['id']] ?? [];
                                // La línea de tiempo solo lleva la conversación con el solicitante;
                                // las notas internas se muestran aparte y nunca salen del staff.
                                $coms  = habbit_sol_comentarios($comsTicket, 0);
                                $notas = habbit_sol_comentarios($comsTicket, 1);
                                // Un caso ya escalado queda en solo lectura: ni adjuntar ni eliminar
                                $puedeAdjuntar = empty($t['escalado_admin']);
                                $docs = habbit_sol_documentos($documentosMap[$t['id']] ?? [], fn($d) => $puedeAdjuntar && (int) $d['subido_por'] === (int) $_SESSION['usuario_id']);
                                $td = habbit_sol_datos($t) + [
                                    'escaladoAdmin' => !empty($t['escalado_admin']),
                                    'comentarios'   => $coms,
                                    'notas'           => $notas,
                                    'documentos'    => $docs,
                                    'puedeAdjuntar' => $puedeAdjuntar,
                                    // Solo trae filas en casos ya reenviados al Admin.
                                    'medidas'       => $medidasMap[$t['id']] ?? [],
                                ];
                            ?>
                            <?php include_once __DIR__ . '/../layouts/_fila_solicitud_inicio.php'; habbit_vista_fila_solicitud_inicio($t, $td, $prioBadge, $prioLabel, $estadoBadge, $estadoLabel); ?>
                                <td class="px-4 py-3 text-center">
                                    <?php if (!empty($t['estado_admin'])):
                                        $ea = habbit_catalogo_estados_ticket()[$t['estado_admin']]
                                            ?? ['bg' => 'bg-slate-100', 'text' => 'text-slate-600', 'label' => $t['estado_admin']]; ?>
                                    <span class="<?= $ea['bg'] . ' ' . $ea['text'] ?> text-xs font-semibold px-2.5 py-1 rounded-full">
                                        <?= htmlspecialchars($ea['label']) ?>
                                    </span>
                                    <?php endif; ?>
                                </td>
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
const SOLICITUDES = { prefijo: 'cvk', rol: 'convivencia', csvArchivo: 'solicitudes_convivencia.csv', csvAsignado: false, paramsMes: {} };

function abrirDetalle(t, rowEl) {
    if (activeRow) activeRow.classList.remove('selected');
    activeRow = rowEl;
    rowEl.classList.add('selected');

    const ESTADOS_CONVIVENCIA = <?= json_encode(array_combine(
        habbit_estados_convivencia(),
        array_map(fn($v) => habbit_catalogo_estados_ticket()[$v]['label'], habbit_estados_convivencia())
    ), JSON_UNESCAPED_UNICODE) ?>;

    // Catálogo de medidas aplicadas. En esta vista solo se consultan: quien las
    // registra es la Administración, una vez el caso se le reenvía.
    const MEDIDAS = <?= json_encode(habbit_medidas_solicitud(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

    const estadoOpts = Object.keys(ESTADOS_CONVIVENCIA)
        .map(e => `<option value="${e}" ${t.estado===e?'selected':''}>${ESTADOS_CONVIVENCIA[e]}</option>`)
        .join('');



    const PUEDE_ADJUNTAR = !!t.puedeAdjuntar;
    // ── Comprobantes del proceso (solo Administración y Convivencia los ven) ──
    const docsHtml = solHtmlDocumentos(t, PUEDE_ADJUNTAR, {
        titulo:    'Documentos del proceso',
        notaIcono: 'fa-lock',
        nota:      'Visibles solo para Administración y Convivencia. PDF o Word, máx. 10 MB.',
        boton:     'Adjuntar comprobante',
    });

    // ── Notas internas: conversación privada entre Administración y Convivencia.
    // No se le notifican a quien radicó la solicitud (a diferencia de las respuestas).
    const notasLista = t.notas.length
        ? t.notas.map(n => `
            <div class="bg-white border border-slate-200 rounded-xl px-3 py-2 mb-2">
                <p class="text-[11px] text-slate-500">
                    ${n.fecha}
                    <span class="font-semibold text-slate-600 ml-0.5">${n.nombre}</span>
                    <span class="text-[10px] text-slate-400 ml-1">· ${n.rol}</span>
                </p>
                <p class="text-xs text-slate-700 mt-0.5 whitespace-pre-line">${n.comentario}</p>
            </div>`).join('')
        : '<p class="text-xs text-slate-400 italic mb-2">Aún no hay notas internas.</p>';

    const notasHtml = `
        <div class="border-t border-slate-100 pt-4">
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">
                Notas internas
            </p>
            <p class="text-[10px] text-slate-400 mb-2 flex items-center gap-1.5">
                <i class="fa-solid fa-user-lock text-[9px]"></i>
                Solo las ven Administración y Convivencia. No se le avisa a quien radicó la solicitud.
            </p>
            ${notasLista}
            <form method="POST" action="${BASE_URL}routes/tickets.php" class="mt-2">
                <input type="hidden" name="action"    value="comentario_interno">
                <input type="hidden" name="ticket_id" value="${t.id}">
                <input type="hidden" name="${CSRF_NAME}" value="${CSRF}">
                <textarea name="comentario" rows="2" required aria-label="Nota interna" placeholder="Escribe una nota interna sobre el caso…"
                          class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm resize-none focus:outline-none focus:ring-2 focus:ring-primary/40"></textarea>
                <button type="submit"
                        class="mt-1.5 w-full py-2 rounded-xl bg-slate-700 hover:bg-dark text-white text-xs font-semibold transition">
                    <i class="fa-solid fa-user-lock mr-1"></i> Guardar nota interna
                </button>
            </form>
        </div>`;

    // ── Medidas aplicadas: las registra la Administración y Convivencia solo las
    // consulta. Se muestran cuando el caso ya fue reenviado al Admin (o si, por
    // alguna razón, ya trae medidas registradas).
    const medidasChecks = Object.keys(MEDIDAS).map(k => `
                    <label class="flex items-start gap-2 px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 opacity-70">
                        <input type="checkbox" value="${k}"
                               ${t.medidas.includes(k) ? 'checked' : ''}
                               disabled
                               class="mt-0.5 accent-primary">
                        <span class="text-xs text-slate-700 leading-snug">${MEDIDAS[k]}</span>
                    </label>`).join('');
    const medidasHtml = (!t.escaladoAdmin && !t.medidas.length) ? '' : `
        <div class="border-t border-slate-100 pt-4">
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">
                Medidas aplicadas
            </p>
            <p class="text-[10px] text-slate-400 mb-2 flex items-center gap-1.5">
                <i class="fa-solid fa-gavel text-[9px]"></i>
                Solo lectura: las medidas las registra la Administración tras el reenvío del caso.
            </p>
            <div class="space-y-1.5">${medidasChecks}</div>
            ${t.medidas.length ? '' : '<p class="text-xs text-slate-400 italic mt-2">Aún no se han registrado medidas.</p>'}
        </div>`;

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
        ${notasHtml}
        ${medidasHtml}

        <!-- Respuesta -->
        <div>
            ${t.escaladoAdmin ? `
            <p class="flex items-center gap-2 text-xs text-slate-400 bg-slate-50 border border-slate-100 rounded-xl px-3 py-2.5">
                <i class="fa-solid fa-arrow-up-right-from-square text-xs"></i>
                Este caso fue reenviado al Administrador. Queda aquí solo como historial.
            </p>` : `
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

            <!-- Reenviar a Admin -->
            <form method="POST" action="${BASE_URL}routes/tickets.php" class="mt-2">
                <input type="hidden" name="action"    value="escalar_admin">
                <input type="hidden" name="ticket_id" value="${t.id}">
                <input type="hidden" name="${CSRF_NAME}" value="${CSRF}">
                <button type="submit"
                        class="w-full flex items-center justify-center gap-2 border border-slate-200 hover:bg-slate-50 text-slate-600 py-2.5 rounded-xl text-sm font-medium transition"
                        onclick="return confirm('¿Reenviar este caso al Administrador? Pasará a ser responsabilidad del Admin.')">
                    <i class="fa-solid fa-arrow-up-right-from-square text-xs"></i> Reenviar a Admin
                </button>
            </form>`}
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
