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

<style>
.ticket-row.selected { background-color: #f0f9ff; }
.ticket-row.selected > td:first-child { border-left: 3px solid #38b6ff; }
/* El detalle abre como ventana flotante centrada, no como panel lateral:
   la tabla queda a todo el ancho y el detalle tiene mucho más espacio. */
.detail-scroll { max-height: calc(100vh - 120px); overflow-y: auto; }
#detailOverlay:not(.hidden) { display: flex; }
@media print {
  .no-print { display: none !important; }
  #detailOverlay { position: static; background: none; padding: 0; }
  #detailOverlay .detail-scroll { max-height: none; box-shadow: none; }
}
</style>

<main class="p-4 sm:p-6 min-h-screen">

    <!-- ═══ HEADER ═══ -->
    <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Solicitudes de Convivencia</h1>
            <p class="text-slate-500 text-sm mt-0.5">Solicitudes asignadas al comité de convivencia del conjunto residencial.</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap no-print">
            <!-- Month picker -->
            <div class="relative">
                <div class="flex items-center gap-2 bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-semibold text-dark cursor-pointer select-none"
                     role="button" tabindex="0" aria-label="Seleccionar mes del reporte"
                     onclick="abrirSelectorMes()"
                     onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();abrirSelectorMes()}">
                    <i class="fa-solid fa-calendar-days text-primary"></i>
                    <span><?= htmlspecialchars($mesLabel) ?></span>
                    <i class="fa-solid fa-chevron-down text-slate-400 text-xs"></i>
                </div>
                <input type="month" id="mesInput" tabindex="-1" aria-hidden="true"
                       value="<?= date('Y-m', strtotime($fechaDesde)) ?>"
                       class="absolute inset-0 w-full h-full opacity-0 pointer-events-none"
                       onchange="cambiarMes(this.value)">
            </div>
            <!-- Generar reporte -->
            <button onclick="window.print()"
                    class="flex items-center gap-2 bg-primary hover:bg-blue-500 text-white px-4 py-2.5 rounded-xl text-sm font-semibold transition shadow-lg shadow-primary/30">
                <i class="fa-solid fa-chart-bar"></i> Generar reporte
            </button>
        </div>
    </div>

    <!-- ═══ STATS CARDS ═══ -->
    <?php include_once __DIR__ . '/../layouts/_ticket_kpis.php'; ?>

    <!-- ═══ FILTERS ═══ -->
    <form method="GET" class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 mb-5 no-print">
        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-3">Rango de fechas</p>
        <div class="grid grid-cols-2 gap-3 sm:flex sm:flex-wrap sm:items-end">
            <!-- Date range -->
            <div class="col-span-2 flex items-end gap-2">
                <div class="flex-1 min-w-0 sm:flex-none">
                    <label for="cvkFechaDesde" class="block text-xs text-slate-500 mb-1">Fecha inicial</label>
                    <input id="cvkFechaDesde" type="date" name="fecha_desde" value="<?= htmlspecialchars($fechaDesde) ?>"
                           class="w-full sm:w-auto min-w-0 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
                <span class="text-slate-300 pb-2">−</span>
                <div class="flex-1 min-w-0 sm:flex-none">
                    <label for="cvkFechaHasta" class="block text-xs text-slate-500 mb-1">Fecha final</label>
                    <input id="cvkFechaHasta" type="date" name="fecha_hasta" value="<?= htmlspecialchars($fechaHasta) ?>"
                           class="w-full sm:w-auto min-w-0 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
            </div>
            <!-- Estado -->
            <div class="min-w-0">
                <label for="cvkEstado" class="block text-xs text-slate-500 mb-1">Estado</label>
                <select id="cvkEstado" name="estado" class="w-full sm:w-auto px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">Todos</option>
                    <?php foreach (habbit_estados_convivencia() as $v): $l = habbit_catalogo_estados_ticket()[$v]['label']; ?>
                    <option value="<?= $v ?>" <?= $filtros['estado'] === $v ? 'selected' : '' ?>><?= htmlspecialchars($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <!-- Prioridad -->
            <div class="min-w-0">
                <label for="cvkPrioridad" class="block text-xs text-slate-500 mb-1">Prioridad</label>
                <select id="cvkPrioridad" name="prioridad" class="w-full sm:w-auto px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">Todas</option>
                    <?php foreach (['urgente'=>'Urgente','media'=>'Media','baja'=>'Baja'] as $v=>$l): ?>
                    <option value="<?= $v ?>" <?= $filtros['prioridad'] === $v ? 'selected' : '' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <!-- Categoría -->
            <div class="col-span-2 min-w-0">
                <label for="cvkCategoria" class="block text-xs text-slate-500 mb-1">Categoría</label>
                <select id="cvkCategoria" name="categoria_id" class="w-full sm:w-auto sm:max-w-[16rem] truncate px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">Todas</option>
                    <?php foreach ($categorias as $cat): ?>
                    <option value="<?= $cat['id'] ?>" <?= $filtros['categoria_id'] == $cat['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($cat['nombre']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <!-- Torre / Apartamento de quien radicó la solicitud -->
            <div class="min-w-0">
                <label for="cvkTorre" class="block text-xs text-slate-500 mb-1">Torre</label>
                <select id="cvkTorre" name="torre_id" onchange="filtrarAptosSolicitudes()"
                        class="w-full sm:w-auto px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">Todas</option>
                    <?php foreach ($torresFiltro as $tf): ?>
                    <option value="<?= (int) $tf['id'] ?>" <?= (int) $filtros['torre_id'] === (int) $tf['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($tf['nombre']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="min-w-0">
                <label for="cvkApto" class="block text-xs text-slate-500 mb-1">Apartamento</label>
                <select id="cvkApto" name="apartamento_id"
                        class="w-full sm:w-auto px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">Todos</option>
                </select>
            </div>
            <!-- Archivadas -->
            <div class="col-span-2">
                <span class="block text-xs text-slate-500 mb-1">Archivo</span>
                <label class="flex items-center gap-2 px-3 py-2 border border-slate-200 rounded-xl text-sm cursor-pointer select-none <?= $verArchivadas ? 'bg-slate-100 text-dark font-medium' : 'text-slate-600' ?>">
                    <input type="checkbox" name="archivadas" value="1" <?= $verArchivadas ? 'checked' : '' ?>
                           class="accent-primary">
                    <i class="fa-solid fa-box-archive text-xs"></i> Ver archivados
                </label>
            </div>
            <!-- Buttons -->
            <button type="submit"
                    class="flex items-center justify-center gap-1.5 bg-primary hover:bg-blue-500 text-white px-4 py-2.5 rounded-xl text-sm font-semibold transition shadow-sm shadow-primary/20">
                <i class="fa-solid fa-filter"></i> Filtrar
            </button>
            <a href="tickets.php"
               class="flex items-center justify-center gap-1.5 border border-slate-200 text-slate-600 hover:bg-slate-50 px-4 py-2.5 rounded-xl text-sm font-medium transition">
                <i class="fa-solid fa-rotate"></i> Limpiar
            </a>
            <button type="button" onclick="descargarCSV()"
                    class="col-span-2 flex items-center justify-center gap-1.5 border border-slate-200 text-slate-600 hover:bg-slate-50 px-4 py-2.5 rounded-xl text-sm font-medium transition sm:ml-auto">
                <i class="fa-solid fa-download"></i> Descargar reporte
            </button>
        </div>
    </form>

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
                            <tr class="hover:bg-slate-50/80 transition cursor-pointer ticket-row"
                                data-ticket="<?= htmlspecialchars(json_encode($td), ENT_QUOTES) ?>"
                                tabindex="0"
                                onclick="abrirDetalle(JSON.parse(this.dataset.ticket), this)"
                                onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();abrirDetalle(JSON.parse(this.dataset.ticket),this)}">
                                <td class="px-4 py-3 font-semibold text-primary text-sm">#<?= $t['id'] ?></td>
                                <td class="px-4 py-3">
                                    <span class="text-xs bg-slate-100 text-slate-600 px-2 py-0.5 rounded-full font-medium">
                                        <?= htmlspecialchars($t['categoria']) ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-dark text-sm max-w-[150px] truncate"
                                       title="<?= htmlspecialchars($t['titulo']) ?>">
                                        <?= htmlspecialchars($t['titulo']) ?>
                                    </p>
                                </td>
                                <td class="px-4 py-3 text-slate-600 text-sm">
                                    <?= htmlspecialchars($t['creador_nombre'] . ' ' . $t['creador_apellido']) ?>
                                    <?php if (!empty($t['creador_apto'])): ?>
                                    <span class="block text-[11px] text-slate-400">
                                        <?= htmlspecialchars(($t['creador_torre'] ?? '') . ' · Apto ' . $t['creador_apto']) ?>
                                    </span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <span class="<?= $prioBadge ?> text-xs font-semibold px-2.5 py-1 rounded-full">
                                        <?= $prioLabel ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <span class="<?= $estadoBadge ?> text-xs font-semibold px-2.5 py-1 rounded-full">
                                        <?= $estadoLabel ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <?php if (!empty($t['estado_admin'])):
                                        $ea = habbit_catalogo_estados_ticket()[$t['estado_admin']]
                                            ?? ['bg' => 'bg-slate-100', 'text' => 'text-slate-600', 'label' => $t['estado_admin']]; ?>
                                    <span class="<?= $ea['bg'] . ' ' . $ea['text'] ?> text-xs font-semibold px-2.5 py-1 rounded-full">
                                        <?= htmlspecialchars($ea['label']) ?>
                                    </span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-slate-500 text-xs whitespace-nowrap">
                                    <?= date('d/m/Y', strtotime($t['creado_en'])) ?><br>
                                    <span class="text-[11px] text-slate-400">
                                        <?= date('H:i', strtotime($t['creado_en'])) ?>
                                        <?= (int)date('H', strtotime($t['creado_en'])) < 12 ? 'a.m.' : 'p.m.' ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center" onclick="event.stopPropagation()" onkeydown="event.stopPropagation()">
                                    <button type="button"
                                            onclick="abrirDetalle(JSON.parse(this.closest('tr').dataset.ticket), this.closest('tr'))"
                                            class="bg-slate-100 hover:bg-primary hover:text-white text-slate-600 text-xs font-semibold px-3 py-1.5 rounded-lg transition">
                                        Abrir
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <!-- Pagination footer -->
                <div class="px-5 py-3.5 border-t border-slate-100 flex items-center justify-between gap-3 flex-wrap">
                    <p class="text-xs text-slate-400">
                        Mostrando <span id="pageInfo">0–0</span> de <?= count($tickets) ?> solicitudes
                    </p>
                    <div class="flex items-center gap-2">
                        <nav class="flex items-center gap-1" id="paginationNav"></nav>
                        <label for="perPageSelect" class="sr-only">Resultados por página</label>
                        <select id="perPageSelect"
                                aria-label="Resultados por página"
                                class="px-2 py-1.5 border border-slate-200 rounded-lg text-xs focus:outline-none"
                                onchange="renderPage(1)">
                            <option value="10">10 por página</option>
                            <option value="20">20 por página</option>
                            <option value="50">50 por página</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── Detalle: ventana flotante ── -->
        <div id="detailOverlay"
             class="hidden fixed inset-0 z-50 bg-slate-900/50 items-start justify-center p-4 sm:p-6 overflow-y-auto"
             onclick="if (event.target === this) cerrarDetalle()">
            <div id="detailContent"
                 class="bg-white rounded-2xl border border-slate-100 shadow-2xl w-full max-w-3xl my-auto overflow-hidden detail-scroll">
            </div>
        </div>

    </div><!-- end main flex -->

</main>

<script>
const BASE_URL  = '<?= addslashes(BASE_URL) ?>';
const CSRF_NAME = '_csrf';
const CSRF      = '<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>';

// ── Month picker ───────────────────────────────────────────────
// Abre el calendario nativo del <input type="month">.
// El input está encima del botón solo para que el popup quede anclado a él, pero con
// pointer-events:none, así que el clic llega siempre al botón (antes solo respondía
// el borde del input, que es donde el navegador pinta su ícono de calendario).
function abrirSelectorMes() {
    const input = document.getElementById('mesInput');
    if (!input) return;
    if (typeof input.showPicker === 'function') {
        // showPicker() devuelve undefined: hay que separarlo del fallback,
        // si no se ejecutan los dos y el picker se abre y se cierra
        try { input.showPicker(); return; } catch (e) { /* el navegador lo bloqueó */ }
    }
    input.focus();
    input.click();
}

function cambiarMes(val) {
    if (!val) return;
    const [y, m] = val.split('-');
    const last = new Date(+y, +m, 0).getDate();
    const pad  = n => String(n).padStart(2, '0');
    const url  = new URL(window.location.href);
    url.searchParams.set('fecha_desde', `${y}-${m}-01`);
    url.searchParams.set('fecha_hasta', `${y}-${m}-${pad(last)}`);
    window.location.href = url.toString();
}

// ── CSV Download ───────────────────────────────────────────────
function descargarCSV() {
    const cols  = ['ID','Categoría','Asunto','Residente','Prioridad','Estado','Fecha'];
    const lines = [cols.map(c => `"${c}"`).join(',')];
    allRows.forEach(r => {
        const t = JSON.parse(r.dataset.ticket);
        lines.push([
            t.id,
            `"${t.categoria}"`,
            `"${t.titulo.replace(/"/g,'""')}"`,
            `"${t.creador}"`,
            t.prioridad,
            t.estado,
            t.creado_en
        ].join(','));
    });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' }));
    a.download = 'solicitudes_convivencia.csv';
    a.click();
}

// ── Detail Panel ───────────────────────────────────────────────
let activeRow = null;

// Cierra la ventana flotante del detalle y devuelve el scroll al listado.
function cerrarDetalle() {
    document.getElementById('detailOverlay')?.classList.add('hidden');
    document.body.style.overflow = '';
    if (activeRow) { activeRow.classList.remove('selected'); activeRow = null; }
}
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') cerrarDetalle();
});


function abrirDetalle(t, rowEl) {
    if (activeRow) activeRow.classList.remove('selected');
    activeRow = rowEl;
    rowEl.classList.add('selected');

    const prioClass = { urgente:'bg-red-100 text-red-700', media:'bg-yellow-100 text-yellow-700', baja:'bg-green-100 text-green-700' };
    const prioLbl   = { urgente:'Urgente', media:'Media', baja:'Baja' };
    const ESTADOS_CONVIVENCIA = <?= json_encode(array_combine(
        habbit_estados_convivencia(),
        array_map(fn($v) => habbit_catalogo_estados_ticket()[$v]['label'], habbit_estados_convivencia())
    ), JSON_UNESCAPED_UNICODE) ?>;

    const estadoOpts = Object.keys(ESTADOS_CONVIVENCIA)
        .map(e => `<option value="${e}" ${t.estado===e?'selected':''}>${ESTADOS_CONVIVENCIA[e]}</option>`)
        .join('');

    const fmtDate = dt => {
        const d = new Date(dt.replace(' ','T'));
        if (isNaN(d)) return dt;
        const h = d.getHours(), am = h < 12 ? 'a.m.' : 'p.m.';
        const hh = h % 12 || 12, mm = String(d.getMinutes()).padStart(2,'0');
        return `${String(d.getDate()).padStart(2,'0')}/${String(d.getMonth()+1).padStart(2,'0')}/${d.getFullYear()} ${hh}:${mm} ${am}`;
    };

    const evidHtml = t.evidencia
        ? `<a href="${BASE_URL}${t.evidencia}" target="_blank"
              class="inline-flex items-center gap-1.5 text-xs text-primary hover:underline mt-2 font-medium">
               <i class="fa-solid fa-paperclip"></i> Evidencia adjunta
           </a>` : '';

    const PUEDE_ADJUNTAR = !!t.puedeAdjuntar;
    // ── Comprobantes del proceso (solo Administración y Convivencia los ven) ──
    const iconoDoc = ext => ext === 'pdf'
        ? 'fa-file-pdf text-red-500'
        : 'fa-file-word text-blue-600';

    const docsLista = t.documentos.length
        ? `<div class="space-y-1.5">${t.documentos.map(d => `
            <div class="flex items-center gap-2 bg-slate-50 border border-slate-100 rounded-xl px-3 py-2">
                <i class="fa-solid ${iconoDoc(d.ext)} text-sm flex-shrink-0"></i>
                <a href="${BASE_URL}routes/tickets.php?action=descargar_documento&id=${d.id}" target="_blank"
                   class="flex-1 min-w-0" title="${d.nombre}">
                    <p class="text-xs font-medium text-slate-700 truncate hover:text-primary">${d.nombre}</p>
                    <p class="text-[10px] text-slate-400">${d.peso} · ${d.autor} · ${d.fecha}</p>
                </a>
                ${d.borrar ? `
                <form method="POST" action="${BASE_URL}routes/tickets.php" class="flex-shrink-0"
                      onsubmit="return confirm('¿Eliminar este documento del proceso?')">
                    <input type="hidden" name="action" value="eliminar_documento">
                    <input type="hidden" name="id"     value="${d.id}">
                    <input type="hidden" name="${CSRF_NAME}" value="${CSRF}">
                    <button type="submit" class="text-slate-300 hover:text-red-500 transition px-1"
                            aria-label="Eliminar documento">
                        <i class="fa-solid fa-trash-can text-xs"></i>
                    </button>
                </form>` : ''}
            </div>`).join('')}</div>`
        : `<p class="text-xs text-slate-400">Aún no hay comprobantes adjuntos.</p>`;

    const docsForm = PUEDE_ADJUNTAR ? `
        <form method="POST" action="${BASE_URL}routes/tickets.php" enctype="multipart/form-data" class="mt-2">
            <input type="hidden" name="action"    value="subir_documento">
            <input type="hidden" name="ticket_id" value="${t.id}">
            <input type="hidden" name="${CSRF_NAME}" value="${CSRF}">
            <input type="file" name="documento" required
                   accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                   class="w-full text-xs text-slate-500 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0
                          file:text-xs file:font-semibold file:bg-slate-100 file:text-slate-600 hover:file:bg-slate-200
                          border border-slate-200 rounded-xl p-2">
            <button type="submit"
                    class="w-full mt-2 flex items-center justify-center gap-2 border border-slate-200 hover:bg-slate-50 text-slate-600 py-2 rounded-xl text-sm font-medium transition">
                <i class="fa-solid fa-paperclip text-xs"></i> Adjuntar comprobante
            </button>
        </form>` : '';

    const docsHtml = `
        <div class="border-t border-slate-100 pt-4">
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">
                Documentos del proceso
            </p>
            <p class="text-[10px] text-slate-400 mb-2 flex items-center gap-1.5">
                <i class="fa-solid fa-lock text-[9px]"></i>
                Visibles solo para Administración y Convivencia. PDF o Word, máx. 10 MB.
            </p>
            ${docsLista}
            ${docsForm}
        </div>`;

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

    const histItems = [
        ...t.comentarios.map(c => `
            <div class="flex gap-2.5">
                <div class="w-2 h-2 rounded-full bg-primary mt-1.5 flex-shrink-0"></div>
                <div>
                    <p class="text-[11px] text-slate-500">
                        ${c.fecha}
                        <span class="font-semibold text-slate-600 ml-0.5">${c.nombre}</span>
                    </p>
                    <p class="text-xs text-slate-600 mt-0.5">${c.comentario}</p>
                </div>
            </div>`),
        `<div class="flex gap-2.5">
            <div class="w-2 h-2 rounded-full bg-slate-300 mt-1.5 flex-shrink-0"></div>
            <p class="text-[11px] text-slate-400">${fmtDate(t.creado_en)} — Solicitud creada por ${t.creador}</p>
        </div>`
    ].join('');

    const panel   = document.getElementById('detailContent');
    const overlay = document.getElementById('detailOverlay');
    if (!panel || !overlay) return;
    // La ventana flotante bloquea el scroll del fondo mientras está abierta.
    overlay.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    panel.scrollTop = 0;
    panel.innerHTML = `
    <!-- Panel header -->
    <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
        <p class="font-bold text-dark text-sm">Detalle de la solicitud #${t.id}</p>
        <div class="flex items-center gap-2 text-slate-400">
            <button type="button" class="hover:text-warning transition"><i class="fa-regular fa-star"></i></button>
            <button type="button" onclick="cerrarDetalle()" title="Cerrar"
                    class="hover:text-slate-600 transition text-lg leading-none px-1"><i class="fa-solid fa-xmark"></i></button>
        </div>
    </div>

    <div class="p-5 space-y-5">
        <!-- Asunto -->
        <div>
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">Asunto</p>
            <div class="flex items-start gap-2">
                <p class="font-bold text-dark flex-1 text-sm leading-snug">${t.titulo}</p>
                <span class="${prioClass[t.prioridad]??'bg-slate-100 text-slate-600'} text-xs font-semibold px-2.5 py-1 rounded-full flex-shrink-0">
                    ${prioLbl[t.prioridad]??t.prioridad}
                </span>
            </div>
        </div>

        <!-- Datos del solicitante -->
        <div class="bg-slate-50 rounded-xl p-3 border border-slate-100">
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-2.5">Datos del solicitante</p>
            <div class="grid grid-cols-2 gap-3">
                <div class="flex items-start gap-1.5">
                    <i class="fa-solid fa-user text-slate-300 text-xs mt-0.5 w-3 text-center"></i>
                    <div>
                        <p class="text-xs font-semibold text-dark leading-tight">${t.creador}</p>
                        <p class="text-[10px] text-slate-400 mt-0.5">Solicitante</p>
                    </div>
                </div>
                <div class="flex items-start gap-1.5">
                    <i class="fa-solid fa-tag text-slate-300 text-xs mt-0.5 w-3 text-center"></i>
                    <div>
                        <p class="text-xs font-semibold text-dark leading-tight">${t.categoria}</p>
                        <p class="text-[10px] text-slate-400 mt-0.5">Categoría</p>
                    </div>
                </div>
                <div class="flex items-start gap-1.5 col-span-2">
                    <i class="fa-solid fa-calendar text-slate-300 text-xs mt-0.5 w-3 text-center"></i>
                    <div>
                        <p class="text-xs font-semibold text-dark leading-tight">${fmtDate(t.creado_en)}</p>
                        <p class="text-[10px] text-slate-400 mt-0.5">Fecha de creación</p>
                    </div>
                </div>
                ${t.implicado ? `
                <div class="flex items-start gap-1.5 col-span-2">
                    <i class="fa-solid fa-house-circle-exclamation text-amber-400 text-xs mt-0.5 w-3 text-center"></i>
                    <div>
                        <p class="text-xs font-semibold text-dark leading-tight">${t.implicado}</p>
                        <p class="text-[10px] text-slate-400 mt-0.5">Posible implicado</p>
                    </div>
                </div>` : ''}
            </div>
        </div>

        <!-- Mensaje -->
        <div>
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">Mensaje del solicitante</p>
            <p class="text-sm text-slate-600 leading-relaxed whitespace-pre-line">${t.descripcion}</p>
            ${evidHtml}
        </div>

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

function filtrarAptosSolicitudes() {
    const selTorre = document.getElementById('cvkTorre');
    const selApto  = document.getElementById('cvkApto');
    if (!selTorre || !selApto) return;

    const torreId = selTorre.value;
    const previo  = selApto.value || APTO_FILTRO_SEL;

    selApto.innerHTML = '';
    const todos = document.createElement('option');
    todos.value = '';
    todos.textContent = 'Todos';
    selApto.appendChild(todos);

    APTOS_FILTRO
        .filter(a => !torreId || String(a.torre_id) === torreId)
        .forEach(a => {
            const o = document.createElement('option');
            o.value = a.id;
            o.textContent = a.torre + ' - ' + a.numero;
            selApto.appendChild(o);
        });

    if (previo && selApto.querySelector('option[value="' + previo + '"]')) selApto.value = previo;
}
document.addEventListener('DOMContentLoaded', filtrarAptosSolicitudes);
</script>

</div></body></html>
