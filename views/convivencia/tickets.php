<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/TicketModel.php';

Auth::requerir('convivencia');

$tm         = new TicketModel();
$fechaDesde = filter_input(INPUT_GET, 'fecha_desde', FILTER_SANITIZE_SPECIAL_CHARS) ?: date('Y-m-01');
$fechaHasta = filter_input(INPUT_GET, 'fecha_hasta', FILTER_SANITIZE_SPECIAL_CHARS) ?: date('Y-m-d');

// Los casos Archivados salen del listado y solo se ven con este filtro
$verArchivadas = !empty(filter_input(INPUT_GET, 'archivadas', FILTER_SANITIZE_NUMBER_INT));

$filtros = [
    'estado'       => filter_input(INPUT_GET, 'estado',       FILTER_SANITIZE_SPECIAL_CHARS) ?? '',
    'prioridad'    => filter_input(INPUT_GET, 'prioridad',    FILTER_SANITIZE_SPECIAL_CHARS) ?? '',
    'categoria_id' => filter_input(INPUT_GET, 'categoria_id', FILTER_SANITIZE_NUMBER_INT)    ?? '',
    'torre_id'       => filter_input(INPUT_GET, 'torre_id', FILTER_SANITIZE_NUMBER_INT)       ?? '',
    'apartamento_id' => filter_input(INPUT_GET, 'apartamento_id', FILTER_SANITIZE_NUMBER_INT) ?? '',
    'archivados'   => $verArchivadas ? 1 : 0,
];

$categorias = $tm->getCategorias();
// Selectores del filtro por unidad de quien radica la solicitud
$torresFiltro = $tm->getTorres();
$aptosFiltro  = $tm->getApartamentosConTorre();

// Stats — sin filtro de fecha
$statsBase = $tm->getParaConvivencia([]);

// Tickets filtrados + filtro de fecha en PHP
$tickets = $tm->getParaConvivencia($filtros);
$tickets = array_values(array_filter(
    $tickets,
    fn($t) => substr($t['creado_en'], 0, 10) >= $fechaDesde
           && substr($t['creado_en'], 0, 10) <= $fechaHasta
));
// Solo administrador y convivencia piden las notas internas (segundo parámetro).
$comentariosMap = $tm->getComentariosPorTickets(array_column($tickets, 'id'), true);
$documentosMap  = $tm->getDocumentosPorTickets(array_column($tickets, 'id'));

$csrfToken = Auth::generarCsrf();

$mesesEs = [1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',
            7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre'];
$mesLabel = ($mesesEs[(int)date('n', strtotime($fechaDesde))] ?? '') . ' ' . date('Y', strtotime($fechaDesde));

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
            <?php include __DIR__ . '/../layouts/_solicitudes_mes.php'; ?>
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
                                $prioBadge = match($t['prioridad']) {
                                    'urgente' => 'bg-red-100 text-red-700',
                                    'media'   => 'bg-yellow-100 text-yellow-700',
                                    default   => 'bg-green-100 text-green-700',
                                };
                                $prioLabel = match($t['prioridad']) {
                                    'urgente' => 'Urgente', 'media' => 'Media', default => 'Baja',
                                };
                                $estadoInfo  = habbit_catalogo_estados_ticket()[$t['estado']] ?? ['bg' => 'bg-slate-100', 'text' => 'text-slate-600', 'label' => ucfirst($t['estado'])];
                                $estadoBadge = $estadoInfo['bg'] . ' ' . $estadoInfo['text'];
                                $estadoLabel = $estadoInfo['label'];
                                $comsTicket = $comentariosMap[$t['id']] ?? [];
                                // La línea de tiempo solo lleva la conversación con el solicitante;
                                // las notas internas se muestran aparte y nunca salen del staff.
                                $coms = array_map(fn($c) => [
                                    'nombre'     => $c['nombre'] . ' ' . $c['apellido'],
                                    'comentario' => $c['comentario'],
                                    'fecha'      => date('d/m/Y H:i', strtotime($c['creado_en'])),
                                ], array_values(array_filter($comsTicket, fn($c) => (int) $c['interno'] === 0)));
                                $notas = array_map(fn($c) => [
                                    'nombre'     => $c['nombre'] . ' ' . $c['apellido'],
                                    'rol'        => ucfirst($c['autor_rol']),
                                    'comentario' => $c['comentario'],
                                    'fecha'      => date('d/m/Y H:i', strtotime($c['creado_en'])),
                                ], array_values(array_filter($comsTicket, fn($c) => (int) $c['interno'] === 1)));
                                // Un caso ya escalado queda en solo lectura: ni adjuntar ni eliminar
                                $puedeAdjuntar = empty($t['escalado_admin']);
                                $docs = array_map(fn($d) => [
                                    'id'     => (int) $d['id'],
                                    'nombre' => htmlspecialchars($d['nombre_original'], ENT_QUOTES),
                                    'ext'    => $d['extension'],
                                    'peso'   => habbit_peso_archivo((int) $d['tamano']),
                                    'autor'  => htmlspecialchars($d['nombre'] . ' ' . $d['apellido'] . ' · ' . ucfirst($d['rol'])),
                                    'fecha'  => date('d/m/Y H:i', strtotime($d['creado_en'])),
                                    'borrar' => $puedeAdjuntar && (int) $d['subido_por'] === (int) $_SESSION['usuario_id'],
                                ], $documentosMap[$t['id']] ?? []);
                                $td = [
                                    'id'            => $t['id'],
                                    'titulo'        => $t['titulo'],
                                    'descripcion'   => $t['descripcion'],
                                    'estado'        => $t['estado'],
                                    'prioridad'     => $t['prioridad'],
                                    'categoria'     => $t['categoria'],
                                    'evidencia'     => $t['evidencia_url'] ?? '',
                                    'creador'       => $t['creador_nombre'] . ' ' . $t['creador_apellido'],
                                    // Apartamento señalado como posible implicado (lo pone el celador; opcional).
                                    'implicado'       => trim((string)($t['implicado_torre'] ?? '')
                                                      . (!empty($t['implicado_apto']) ? ' - Apto ' . $t['implicado_apto'] : '')),
                                    'creado_en'     => $t['creado_en'],
                                    'escaladoAdmin' => !empty($t['escalado_admin']),
                                    'comentarios'   => $coms,
                                    'notas'           => $notas,
                                    'documentos'    => $docs,
                                    'puedeAdjuntar' => $puedeAdjuntar,
                                ];
                            ?>
                            <?php include __DIR__ . '/../layouts/_fila_solicitud_inicio.php'; ?>
                                <td class="px-4 py-3 text-center">
                                    <?php if (!empty($t['estado_admin'])):
                                        $ea = habbit_catalogo_estados_ticket()[$t['estado_admin']]
                                            ?? ['bg' => 'bg-slate-100', 'text' => 'text-slate-600', 'label' => $t['estado_admin']]; ?>
                                    <span class="<?= $ea['bg'] . ' ' . $ea['text'] ?> text-xs font-semibold px-2.5 py-1 rounded-full">
                                        <?= htmlspecialchars($ea['label']) ?>
                                    </span>
                                    <?php endif; ?>
                                </td>
                            <?php include __DIR__ . '/../layouts/_fila_solicitud_fin.php'; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php include __DIR__ . '/../layouts/_solicitudes_paginacion.php'; ?>
            </div>
        </div>

        <?php include __DIR__ . '/../layouts/_solicitudes_detalle.php'; ?>

    </div><!-- end main flex -->

</main>

<script src="<?= BASE_URL ?>assets/js/solicitudes.js"></script>
<script>
const BASE_URL  = '<?= addslashes(BASE_URL) ?>';
const CSRF_NAME = '_csrf';
const CSRF      = '<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>';
// Lo que cambia de esta vista para el código compartido de assets/js/solicitudes.js
const SOLICITUDES = { prefijo: 'cvk', csvArchivo: 'solicitudes_convivencia.csv', csvAsignado: false, paramsMes: {} };

function abrirDetalle(t, rowEl) {
    if (activeRow) activeRow.classList.remove('selected');
    activeRow = rowEl;
    rowEl.classList.add('selected');

    const ESTADOS_CONVIVENCIA = <?= json_encode(array_combine(
        habbit_estados_convivencia(),
        array_map(fn($v) => habbit_catalogo_estados_ticket()[$v]['label'], habbit_estados_convivencia())
    ), JSON_UNESCAPED_UNICODE) ?>;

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
                <textarea name="comentario" rows="2" required placeholder="Escribe una nota interna sobre el caso…"
                          class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm resize-none focus:outline-none focus:ring-2 focus:ring-primary/40"></textarea>
                <button type="submit"
                        class="mt-1.5 w-full py-2 rounded-xl bg-slate-700 hover:bg-dark text-white text-xs font-semibold transition">
                    <i class="fa-solid fa-user-lock mr-1"></i> Guardar nota interna
                </button>
            </form>
        </div>`;

    const histItems = solHtmlHistorial(t);

    const panel = solAbrirVentanaDetalle();
    if (!panel) return;
    panel.innerHTML = `
    ${solHtmlCabeceraDetalle(t)}

    <div class="p-5 space-y-5">
        ${solHtmlAsunto(t)}

        ${solHtmlSolicitante(t)}

        ${solHtmlMensaje(t)}

        ${docsHtml}
        ${notasHtml}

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
                <textarea name="comentario" required maxlength="500" rows="3"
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
                <select name="estado"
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
