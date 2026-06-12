<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/TicketModel.php';

Auth::requerir('administrador');

$tm        = new TicketModel();
$tabActual = filter_input(INPUT_GET, 'rol_creador', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'titular';
$fechaDesde = filter_input(INPUT_GET, 'fecha_desde', FILTER_SANITIZE_SPECIAL_CHARS) ?: date('Y-m-01');
$fechaHasta = filter_input(INPUT_GET, 'fecha_hasta', FILTER_SANITIZE_SPECIAL_CHARS) ?: date('Y-m-d');

$filtros = [
    'estado'       => filter_input(INPUT_GET, 'estado',       FILTER_SANITIZE_SPECIAL_CHARS) ?? '',
    'prioridad'    => filter_input(INPUT_GET, 'prioridad',    FILTER_SANITIZE_SPECIAL_CHARS) ?? '',
    'categoria_id' => filter_input(INPUT_GET, 'categoria_id', FILTER_SANITIZE_NUMBER_INT)    ?? '',
    'rol_creador'  => $tabActual,
];

$categorias          = $tm->getCategorias($tabActual);
$categoriasResidente = $tm->getCategorias('titular');
$categoriasCelador   = $tm->getCategorias('celador');

// Stats — unfiltered (only by role)
$statsBase   = $tm->getTodos(['rol_creador' => $tabActual]);
$total       = count($statsBase);
$abiertos    = count(array_filter($statsBase, fn($t) => $t['estado'] === 'abierto'));
$enProceso   = count(array_filter($statsBase, fn($t) => $t['estado'] === 'en_proceso'));
$cerrados    = count(array_filter($statsBase, fn($t) => $t['estado'] === 'cerrado'));
$prioAlta    = count(array_filter($statsBase, fn($t) => $t['prioridad'] === 'alta'));
$prioMedia   = count(array_filter($statsBase, fn($t) => $t['prioridad'] === 'media'));
$prioBaja    = count(array_filter($statsBase, fn($t) => $t['prioridad'] === 'baja'));
$respondidos = $enProceso + $cerrados;
$nivelResp   = $total > 0 ? round($respondidos / $total * 100) : 0;
$pctAbiertos = $total > 0 ? round($abiertos    / $total * 100, 1) : 0;
$pctAlta     = $total > 0 ? round($prioAlta    / $total * 100, 1) : 0;
$pctMedia    = $total > 0 ? round($prioMedia   / $total * 100, 1) : 0;
$pctBaja     = $total > 0 ? round($prioBaja    / $total * 100, 1) : 0;
$pctResp     = $total > 0 ? round($respondidos / $total * 100, 1) : 0;

// Filtered tickets + date filter in PHP
$tickets = $tm->getTodos($filtros);
$tickets = array_values(array_filter(
    $tickets,
    fn($t) => substr($t['creado_en'], 0, 10) >= $fechaDesde
           && substr($t['creado_en'], 0, 10) <= $fechaHasta
));
$comentariosMap = $tm->getComentariosPorTickets(array_column($tickets, 'id'));

$csrfToken = Auth::generarCsrf();

$mesesEs = [1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',
            7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre'];
$mesLabel = ($mesesEs[(int)date('n', strtotime($fechaDesde))] ?? '') . ' ' . date('Y', strtotime($fechaDesde));

$pageTitle = 'Solicitudes – Kabash Retail';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<style>
.ticket-row.selected { background-color: #f0f9ff; }
.ticket-row.selected > td:first-child { border-left: 3px solid #38b6ff; }
.detail-scroll { max-height: calc(100vh - 130px); overflow-y: auto; }
@media print {
  .no-print { display: none !important; }
  #detailPanelWrapper { width: 100%; }
}
</style>

<main class="p-4 sm:p-6 min-h-screen">

    <!-- ═══ HEADER ═══ -->
    <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Gestión de Solicitudes</h1>
            <p class="text-slate-500 text-sm mt-0.5">Administra solicitudes, peticiones, quejas y reclamos del conjunto residencial.</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap no-print">
            <!-- Tabs -->
            <div class="flex rounded-xl overflow-hidden border border-slate-200">
                <a href="?rol_creador=titular&fecha_desde=<?= urlencode($fechaDesde) ?>&fecha_hasta=<?= urlencode($fechaHasta) ?>"
                   class="flex items-center gap-1.5 px-4 py-2.5 text-sm font-semibold transition
                          <?= $tabActual === 'titular' ? 'bg-primary text-white' : 'bg-white text-slate-600 hover:bg-slate-50' ?>">
                    <i class="fa-solid fa-users text-xs"></i> Residentes
                </a>
                <a href="?rol_creador=celador&fecha_desde=<?= urlencode($fechaDesde) ?>&fecha_hasta=<?= urlencode($fechaHasta) ?>"
                   class="flex items-center gap-1.5 px-4 py-2.5 text-sm font-semibold transition
                          <?= $tabActual === 'celador' ? 'bg-primary text-white' : 'bg-white text-slate-600 hover:bg-slate-50' ?>">
                    <i class="fa-solid fa-shield-halved text-xs"></i> Celadores
                </a>
            </div>
            <!-- Month picker -->
            <div class="relative">
                <div class="flex items-center gap-2 bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-semibold text-dark cursor-pointer select-none"
                     onclick="document.getElementById('mesInput').showPicker?.()??document.getElementById('mesInput').click()">
                    <i class="fa-solid fa-calendar-days text-primary"></i>
                    <span><?= htmlspecialchars($mesLabel) ?></span>
                    <i class="fa-solid fa-chevron-down text-slate-400 text-xs"></i>
                </div>
                <input type="month" id="mesInput"
                       value="<?= date('Y-m', strtotime($fechaDesde)) ?>"
                       class="absolute inset-0 opacity-0 cursor-pointer w-full"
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
    <div class="grid grid-cols-2 sm:grid-cols-4 xl:grid-cols-7 gap-3 mb-6">
        <?php
        $kpis = [
            ['icon'=>'fa-envelope-open-text','ic'=>'text-primary',   'bg'=>'bg-blue-50',   'val'=>$abiertos,    'label'=>'Tickets abiertos',          'sub'=>$pctAbiertos.'% del total', 'arrow'=>false],
            ['icon'=>'fa-flag',              'ic'=>'text-red-500',   'bg'=>'bg-red-50',    'val'=>$prioAlta,    'label'=>'Prioridad alta',            'sub'=>$pctAlta.'% del total',     'arrow'=>false],
            ['icon'=>'fa-circle-half-stroke','ic'=>'text-orange-500','bg'=>'bg-orange-50', 'val'=>$prioMedia,   'label'=>'Prioridad media',           'sub'=>$pctMedia.'% del total',    'arrow'=>false],
            ['icon'=>'fa-arrow-trend-down',  'ic'=>'text-success',   'bg'=>'bg-green-50',  'val'=>$prioBaja,    'label'=>'Prioridad baja',            'sub'=>$pctBaja.'% del total',     'arrow'=>false],
            ['icon'=>'fa-inbox',             'ic'=>'text-primary',   'bg'=>'bg-blue-50',   'val'=>$total,       'label'=>'Recibidos en el periodo',   'sub'=>'100% del total',           'arrow'=>false],
            ['icon'=>'fa-circle-check',      'ic'=>'text-success',   'bg'=>'bg-green-50',  'val'=>$respondidos, 'label'=>'Respondidos en el periodo', 'sub'=>$pctResp.'% del total',     'arrow'=>false],
            ['icon'=>'fa-chart-pie',         'ic'=>'text-primary',   'bg'=>'bg-blue-50',   'val'=>$nivelResp.'%','label'=>'Nivel de respuesta',      'sub'=>'Objetivo: 80%',            'arrow'=>true],
        ];
        foreach ($kpis as $k): ?>
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 flex flex-col gap-1">
            <div class="w-9 h-9 rounded-xl <?= $k['bg'] ?> flex items-center justify-center mb-1">
                <i class="fa-solid <?= $k['icon'] ?> <?= $k['ic'] ?> text-sm"></i>
            </div>
            <p class="text-2xl font-black text-dark leading-none"><?= $k['val'] ?></p>
            <p class="text-xs text-slate-500 leading-tight"><?= $k['label'] ?></p>
            <p class="text-xs text-slate-400 flex items-center gap-1">
                <?php if ($k['arrow']): ?>
                <i class="fa-solid <?= $nivelResp >= 80 ? 'fa-arrow-up text-success' : 'fa-arrow-down text-danger' ?> text-[10px]"></i>
                <?php endif; ?>
                <?= $k['sub'] ?>
            </p>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- ═══ FILTERS ═══ -->
    <form method="GET" class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 mb-5 no-print">
        <input type="hidden" name="rol_creador" value="<?= htmlspecialchars($tabActual) ?>">
        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-3">Rango de fechas</p>
        <div class="flex flex-wrap gap-3 items-end">
            <!-- Date range -->
            <div class="flex items-end gap-2">
                <div>
                    <label class="block text-xs text-slate-500 mb-1">Fecha inicial</label>
                    <input type="date" name="fecha_desde" value="<?= htmlspecialchars($fechaDesde) ?>"
                           class="px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
                <span class="text-slate-300 pb-2">−</span>
                <div>
                    <label class="block text-xs text-slate-500 mb-1">Fecha final</label>
                    <input type="date" name="fecha_hasta" value="<?= htmlspecialchars($fechaHasta) ?>"
                           class="px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
            </div>
            <!-- Estado -->
            <div>
                <label class="block text-xs text-slate-500 mb-1">Estado</label>
                <select name="estado" class="px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">Todos</option>
                    <?php foreach (['abierto'=>'Abierto','en_proceso'=>'En proceso','cerrado'=>'Cerrado'] as $v=>$l): ?>
                    <option value="<?= $v ?>" <?= $filtros['estado'] === $v ? 'selected' : '' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <!-- Prioridad -->
            <div>
                <label class="block text-xs text-slate-500 mb-1">Prioridad</label>
                <select name="prioridad" class="px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">Todas</option>
                    <?php foreach (['alta'=>'Alta','media'=>'Media','baja'=>'Baja'] as $v=>$l): ?>
                    <option value="<?= $v ?>" <?= $filtros['prioridad'] === $v ? 'selected' : '' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <!-- Categoría -->
            <div>
                <label class="block text-xs text-slate-500 mb-1">Categoría</label>
                <select name="categoria_id" class="px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">Todas</option>
                    <?php foreach ($categorias as $cat): if (strtolower($cat['nombre']) === 'otros') continue; ?>
                    <option value="<?= $cat['id'] ?>" <?= $filtros['categoria_id'] == $cat['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($cat['nombre']) ?>
                    </option>
                    <?php endforeach; ?>
                    <option value="otros" <?= $filtros['categoria_id'] === 'otros' ? 'selected' : '' ?>>Otros</option>
                </select>
            </div>
            <!-- Buttons -->
            <button type="submit"
                    class="flex items-center gap-1.5 bg-primary hover:bg-blue-500 text-white px-4 py-2.5 rounded-xl text-sm font-semibold transition shadow-sm shadow-primary/20">
                <i class="fa-solid fa-filter"></i> Filtrar
            </button>
            <a href="?rol_creador=<?= $tabActual ?>&fecha_desde=<?= urlencode(date('Y-m-01')) ?>&fecha_hasta=<?= urlencode(date('Y-m-d')) ?>"
               class="flex items-center gap-1.5 border border-slate-200 text-slate-600 hover:bg-slate-50 px-4 py-2.5 rounded-xl text-sm font-medium transition">
                <i class="fa-solid fa-rotate"></i> Limpiar
            </a>
            <button type="button" onclick="descargarCSV()"
                    class="flex items-center gap-1.5 border border-slate-200 text-slate-600 hover:bg-slate-50 px-4 py-2.5 rounded-xl text-sm font-medium transition ml-auto">
                <i class="fa-solid fa-download"></i> Descargar reporte
            </button>
        </div>
    </form>

    <!-- Alerts -->
    <?php if (!empty($_SESSION['success'])): ?>
    <div class="bg-green-50 border border-green-200 text-green-700 rounded-xl px-4 py-3 mb-4 flex items-center gap-2">
        <i class="fa-solid fa-circle-check"></i>
        <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
    </div>
    <?php endif; ?>
    <?php if (!empty($_SESSION['error'])): ?>
    <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 mb-4 flex items-center gap-2">
        <i class="fa-solid fa-circle-exclamation"></i>
        <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
    </div>
    <?php endif; ?>

    <!-- ═══ MAIN: TABLE + DETAIL PANEL ═══ -->
    <div class="flex gap-5 items-start">

        <!-- ── LEFT: Table ── -->
        <div class="flex-1 min-w-0">
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                <!-- Table header -->
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h2 class="font-bold text-dark">Listado general de solicitudes</h2>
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
                                <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wide">Asignado a</th>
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
                                    'alta'  => 'bg-red-100 text-red-700',
                                    'media' => 'bg-yellow-100 text-yellow-700',
                                    default => 'bg-green-100 text-green-700',
                                };
                                $prioLabel = match($t['prioridad']) {
                                    'alta' => 'Alta', 'media' => 'Media', default => 'Baja',
                                };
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
                                $asignadoA = !empty($t['reenviado_convivencia'])
                                    ? 'Convivencia'
                                    : (($t['asignado_nombre'] ?? '') ?: 'Administración');
                                $coms = array_map(fn($c) => [
                                    'nombre'     => $c['nombre'] . ' ' . $c['apellido'],
                                    'comentario' => $c['comentario'],
                                    'fecha'      => date('d/m/Y H:i', strtotime($c['creado_en'])),
                                ], $comentariosMap[$t['id']] ?? []);
                                $td = [
                                    'id'         => $t['id'],
                                    'titulo'     => $t['titulo'],
                                    'descripcion'=> $t['descripcion'],
                                    'estado'     => $t['estado'],
                                    'prioridad'  => $t['prioridad'],
                                    'categoria'  => $t['categoria'],
                                    'evidencia'  => $t['evidencia_url'] ?? '',
                                    'creador'    => $t['creador_nombre'] . ' ' . $t['creador_apellido'],
                                    'asignado'   => $asignadoA,
                                    'creado_en'  => $t['creado_en'],
                                    'reenv_conv' => !empty($t['reenviado_convivencia']),
                                    'comentarios'=> $coms,
                                ];
                            ?>
                            <tr class="hover:bg-slate-50/80 transition cursor-pointer ticket-row"
                                data-ticket="<?= htmlspecialchars(json_encode($td), ENT_QUOTES) ?>"
                                onclick="abrirDetalle(JSON.parse(this.dataset.ticket), this)">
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
                                <td class="px-4 py-3 text-slate-500 text-xs"><?= htmlspecialchars($asignadoA) ?></td>
                                <td class="px-4 py-3 text-slate-500 text-xs whitespace-nowrap">
                                    <?= date('d/m/Y', strtotime($t['creado_en'])) ?><br>
                                    <span class="text-[11px] text-slate-400">
                                        <?= date('H:i', strtotime($t['creado_en'])) ?>
                                        <?= (int)date('H', strtotime($t['creado_en'])) < 12 ? 'a.m.' : 'p.m.' ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center" onclick="event.stopPropagation()">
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
                        <select id="perPageSelect"
                                class="px-2 py-1.5 border border-slate-200 rounded-lg text-xs focus:outline-none"
                                onchange="renderPage(1)">
                            <option value="10">10 por página</option>
                            <option value="20">20 por página</option>
                            <option value="50">50 por página</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Categorías (collapsible) -->
            <details class="bg-white rounded-2xl border border-slate-100 shadow-sm mt-4 group no-print">
                <summary class="px-5 py-3.5 flex items-center justify-between cursor-pointer list-none select-none">
                    <div class="flex items-center gap-2 text-sm font-medium text-slate-600">
                        <i class="fa-solid fa-tags text-primary"></i> Gestionar categorías de solicitudes
                        <span class="text-xs font-normal text-slate-400">(<?= count($categoriasResidente) + count($categoriasCelador) ?> en total)</span>
                    </div>
                    <i class="fa-solid fa-chevron-down text-slate-400 text-xs transition-transform group-open:rotate-180"></i>
                </summary>
                <div class="px-5 pb-5 border-t border-slate-100 pt-4 space-y-5">
                    <!-- Residentes -->
                    <div>
                        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-2">
                            <i class="fa-solid fa-user mr-1"></i>Residentes
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <?php foreach ($categoriasResidente as $c): $esOtros = strtolower($c['nombre']) === 'otros'; ?>
                            <span class="<?= $esOtros ? 'bg-slate-200 text-slate-600 ring-1 ring-slate-300' : 'bg-blue-50 text-blue-600' ?> text-xs font-medium px-3 py-1.5 rounded-full">
                                <?php if ($esOtros): ?><i class="fa-solid fa-ellipsis mr-1 text-[10px]"></i><?php endif; ?>
                                <?= htmlspecialchars($c['nombre']) ?>
                            </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <!-- Celadores -->
                    <div>
                        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-2">
                            <i class="fa-solid fa-shield-halved mr-1"></i>Celadores
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <?php foreach ($categoriasCelador as $c): $esOtros = strtolower($c['nombre']) === 'otros'; ?>
                            <span class="<?= $esOtros ? 'bg-slate-200 text-slate-600 ring-1 ring-slate-300' : 'bg-orange-50 text-orange-600' ?> text-xs font-medium px-3 py-1.5 rounded-full">
                                <?php if ($esOtros): ?><i class="fa-solid fa-ellipsis mr-1 text-[10px]"></i><?php endif; ?>
                                <?= htmlspecialchars($c['nombre']) ?>
                            </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <!-- Sección Otros -->
                    <div class="bg-slate-50 rounded-xl p-4 border border-slate-200">
                        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-1">
                            <i class="fa-solid fa-ellipsis mr-1"></i>Sección Otros
                        </p>
                        <p class="text-xs text-slate-400">
                            La categoría <span class="font-medium text-slate-600">Otros</span> se usa cuando la solicitud no encaja en ninguna categoría específica.
                        </p>
                    </div>
                    <!-- Agregar categoría -->
                    <form method="POST" action="<?= BASE_URL ?>routes/tickets.php" class="flex gap-2 flex-wrap pt-2 border-t border-slate-100">
                        <input type="hidden" name="action" value="agregar_categoria_ticket">
                        <?= Auth::campoCsrf() ?>
                        <select name="rol_categoria" required
                                class="px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                            <option value="titular">Titular</option>
                            <option value="celador">Celador</option>
                        </select>
                        <input type="text" name="nombre_categoria" required maxlength="100"
                               placeholder="Nombre de la nueva categoría…"
                               class="flex-1 min-w-[200px] px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                        <button type="submit"
                                class="px-4 py-2 bg-primary text-white text-sm font-medium rounded-xl hover:bg-blue-500 transition whitespace-nowrap">
                            <i class="fa-solid fa-plus mr-1"></i> Agregar
                        </button>
                    </form>
                </div>
            </details>
        </div>

        <!-- ── RIGHT: Detail Panel ── -->
        <div class="w-[440px] flex-shrink-0 sticky top-6" id="detailPanelWrapper">
            <!-- Placeholder -->
            <div id="detailPlaceholder" class="bg-white rounded-2xl border border-slate-100 shadow-sm p-10 text-center">
                <div class="w-16 h-16 rounded-2xl bg-slate-50 border border-slate-100 flex items-center justify-center mx-auto mb-4">
                    <i class="fa-solid fa-ticket-simple text-slate-300 text-2xl"></i>
                </div>
                <p class="text-slate-600 font-semibold mb-1">Ninguna solicitud seleccionada</p>
                <p class="text-slate-400 text-sm">Haz clic en <strong>Abrir</strong> para ver los detalles.</p>
            </div>
            <!-- Detail content -->
            <div id="detailContent"
                 class="hidden bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden detail-scroll">
            </div>
        </div>

    </div><!-- end main flex -->

</main>

<script>
const BASE_URL  = '<?= addslashes(BASE_URL) ?>';
const CSRF_NAME = '_csrf';
const CSRF      = '<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>';

// ── Pagination ─────────────────────────────────────────────────
const allRows = Array.from(document.querySelectorAll('.ticket-row'));
let   curPage = 1;

function getPerPage() { return parseInt(document.getElementById('perPageSelect').value, 10); }

function renderPage(page) {
    const pp    = getPerPage();
    const total = allRows.length;
    const pages = Math.max(1, Math.ceil(total / pp));
    curPage = Math.max(1, Math.min(page, pages));

    const start = (curPage - 1) * pp;
    const end   = Math.min(start + pp, total);

    allRows.forEach((r, i) => { r.style.display = i >= start && i < end ? '' : 'none'; });

    document.getElementById('showingCount').textContent = end - start;
    document.getElementById('pageInfo').textContent     = `${start + 1}–${end}`;

    buildNav(curPage, pages);
}

function buildNav(cur, total) {
    const nav = document.getElementById('paginationNav');
    nav.innerHTML = '';

    const mkBtn = (label, target) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.innerHTML = label;
        const isActive  = target === cur;
        const disabled  = target === null;
        b.className = [
            'min-w-[32px] h-8 rounded-lg text-xs font-medium px-2 transition',
            isActive  ? 'bg-primary text-white shadow-sm' :
            disabled  ? 'text-slate-300 cursor-not-allowed' :
                        'border border-slate-200 text-slate-600 hover:bg-slate-50'
        ].join(' ');
        if (!disabled && !isActive) b.onclick = () => renderPage(target);
        return b;
    };

    nav.appendChild(mkBtn('‹', cur > 1 ? cur - 1 : null));

    let pages = [];
    if (total <= 7) {
        for (let i = 1; i <= total; i++) pages.push(i);
    } else {
        pages = [1, 2, 3];
        if (cur > 4) pages.push('…');
        if (cur > 3 && cur < total - 2) pages.push(cur);
        if (cur < total - 3) pages.push('…');
        pages.push(total);
    }
    pages.forEach(p => {
        if (p === '…') {
            const s = document.createElement('span');
            s.textContent = '...';
            s.className = 'text-slate-400 text-xs px-1';
            nav.appendChild(s);
        } else {
            nav.appendChild(mkBtn(p, p));
        }
    });

    nav.appendChild(mkBtn('›', cur < total ? cur + 1 : null));
}

// ── Month picker ───────────────────────────────────────────────
function cambiarMes(val) {
    if (!val) return;
    const [y, m] = val.split('-');
    const last = new Date(+y, +m, 0).getDate();
    const pad  = n => String(n).padStart(2, '0');
    const url  = new URL(window.location.href);
    url.searchParams.set('fecha_desde', `${y}-${m}-01`);
    url.searchParams.set('fecha_hasta', `${y}-${m}-${pad(last)}`);
    url.searchParams.set('rol_creador', '<?= $tabActual ?>');
    window.location.href = url.toString();
}

// ── CSV Download ───────────────────────────────────────────────
function descargarCSV() {
    const cols = ['ID','Categoría','Asunto','Residente','Prioridad','Estado','Asignado a','Fecha'];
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
            `"${t.asignado}"`,
            t.creado_en
        ].join(','));
    });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' }));
    a.download = 'solicitudes.csv';
    a.click();
}

// ── Detail Panel ───────────────────────────────────────────────
let activeRow = null;

function abrirDetalle(t, rowEl) {
    if (activeRow) activeRow.classList.remove('selected');
    activeRow = rowEl;
    rowEl.classList.add('selected');

    const prioClass = { alta:'bg-red-100 text-red-700', media:'bg-yellow-100 text-yellow-700', baja:'bg-green-100 text-green-700' };
    const prioLbl   = { alta:'Alta', media:'Media', baja:'Baja' };
    const estClass  = { abierto:'bg-blue-100 text-blue-700', en_proceso:'bg-yellow-100 text-yellow-700', cerrado:'bg-green-100 text-green-700' };
    const estLbl    = { abierto:'Abierto', en_proceso:'En proceso', cerrado:'Cerrado' };

    const estadoOpts = ['abierto','en_proceso','cerrado']
        .map(e => `<option value="${e}" ${t.estado===e?'selected':''}>${estLbl[e]}</option>`)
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

    document.getElementById('detailPlaceholder').classList.add('hidden');
    const panel = document.getElementById('detailContent');
    panel.classList.remove('hidden');
    panel.innerHTML = `
    <!-- Panel header -->
    <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
        <p class="font-bold text-dark text-sm">Detalle de la solicitud #${t.id}</p>
        <div class="flex items-center gap-2 text-slate-400">
            <button type="button" class="hover:text-warning transition"><i class="fa-regular fa-star"></i></button>
            <button type="button" class="hover:text-slate-600 transition"><i class="fa-solid fa-ellipsis-vertical"></i></button>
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
            </div>
        </div>

        <!-- Mensaje -->
        <div>
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">Mensaje del residente</p>
            <p class="text-sm text-slate-600 leading-relaxed whitespace-pre-line">${t.descripcion}</p>
            ${evidHtml}
        </div>

        <!-- Respuesta -->
        <div>
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">Respuesta al residente</p>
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

            <!-- Reasignar a convivencia -->
            <form method="POST" action="${BASE_URL}routes/tickets.php" class="mt-2">
                <input type="hidden" name="action"    value="reenviar_convivencia">
                <input type="hidden" name="ticket_id" value="${t.id}">
                <input type="hidden" name="${CSRF_NAME}" value="${CSRF}">
                <button type="submit"
                        class="w-full flex items-center justify-center gap-2 border border-slate-200 hover:bg-slate-50 text-slate-600 py-2.5 rounded-xl text-sm font-medium transition">
                    <i class="fa-solid fa-handshake text-xs"></i>
                    ${t.reenv_conv ? 'Convivencia ✓ (quitar)' : 'Reasignar a Convivencia'}
                </button>
            </form>
        </div>

        <!-- Historial -->
        <div class="border-t border-slate-100 pt-4">
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-3">Historial / Notas internas</p>
            <div class="space-y-3">${histItems}</div>
        </div>
    </div>`;
}

// ── Init ───────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => renderPage(1));
</script>

</div></body></html>
