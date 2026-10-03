<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/TicketModel.php';

Auth::requerir('administrador');

$tm        = new TicketModel();
$tabActual = filter_input(INPUT_GET, 'rol_creador', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'titular';
$fechaDesde = filter_input(INPUT_GET, 'fecha_desde', FILTER_SANITIZE_SPECIAL_CHARS) ?: date('Y-m-01');
$fechaHasta = filter_input(INPUT_GET, 'fecha_hasta', FILTER_SANITIZE_SPECIAL_CHARS) ?: date('Y-m-d');

// Las solicitudes Tramitadas / Terminadas salen del listado y solo se ven con este filtro
$verArchivadas = !empty(filter_input(INPUT_GET, 'archivadas', FILTER_SANITIZE_NUMBER_INT));

$filtros = [
    'estado'       => filter_input(INPUT_GET, 'estado',       FILTER_SANITIZE_SPECIAL_CHARS) ?? '',
    'prioridad'    => filter_input(INPUT_GET, 'prioridad',    FILTER_SANITIZE_SPECIAL_CHARS) ?? '',
    'categoria_id' => filter_input(INPUT_GET, 'categoria_id', FILTER_SANITIZE_NUMBER_INT)    ?? '',
    'torre_id'       => filter_input(INPUT_GET, 'torre_id', FILTER_SANITIZE_NUMBER_INT)       ?? '',
    'apartamento_id' => filter_input(INPUT_GET, 'apartamento_id', FILTER_SANITIZE_NUMBER_INT) ?? '',
    'rol_creador'  => $tabActual,
    'archivados'   => $verArchivadas ? 1 : 0,
];

$categorias          = $tm->getCategorias($tabActual);
// Selectores del filtro por unidad de quien radica la solicitud
$torresFiltro = $tm->getTorres();
$aptosFiltro  = $tm->getApartamentosConTorre();
$categoriasResidente = $tm->getCategorias('titular');
$categoriasCelador   = $tm->getCategorias('celador');

// Stats — unfiltered (only by role)
// Las autorizaciones de vehículo resueltas hace más de 24 h se archivan solas.
$tm->archivarPermisosVehiculoVencidos();

$statsBase = $tm->getParaAdministrador(['rol_creador' => $tabActual]);

// Filtered tickets + date filter in PHP
$tickets = $tm->getParaAdministrador($filtros);
$tickets = array_values(array_filter(
    $tickets,
    fn($t) => substr($t['creado_en'], 0, 10) >= $fechaDesde
           && substr($t['creado_en'], 0, 10) <= $fechaHasta
));
// Solo administrador y convivencia piden las notas internas (segundo parámetro).
$comentariosMap  = $tm->getComentariosPorTickets(array_column($tickets, 'id'), true);
$documentosMap   = $tm->getDocumentosPorTickets(array_column($tickets, 'id'));
$medidasMap      = $tm->getMedidasPorTickets(array_column($tickets, 'id'));
// Las autorizaciones de cambio de vehículo se resuelven con Aprobado/Denegado,
// no con el ciclo de estados normal (ver «Permiso de cambio de vehículo»).
require_once __DIR__ . '/../../models/PermisoVehiculoModel.php';
$permisoVehModel = new PermisoVehiculoModel();
$catPermisoVeh   = $tm->getIdCategoriaPermisoVehiculo();

$csrfToken = Auth::generarCsrf();

$mesesEs = [1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',
            7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre'];
$mesLabel = ($mesesEs[(int)date('n', strtotime($fechaDesde))] ?? '') . ' ' . date('Y', strtotime($fechaDesde));

$pageTitle = 'Solicitudes – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/solicitudes.css">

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
            <?php include __DIR__ . '/../layouts/_solicitudes_mes.php'; ?>
        </div>
    </div>

    <!-- ═══ STATS CARDS ═══ -->
    <?php include_once __DIR__ . '/../layouts/_ticket_kpis.php'; ?>

    <?php
    $filtroPrefijo = 'tkt';
    $filtroEstados = array_map(fn($info) => $info['label'], habbit_catalogo_estados_ticket());
    $filtroOcultos = ['rol_creador' => $tabActual];
    $filtroLimpiar = '?rol_creador=' . $tabActual . '&fecha_desde=' . urlencode(date('Y-m-01')) . '&fecha_hasta=' . urlencode(date('Y-m-d'));
    $filtroArchivo = 'Ver archivadas';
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
                                    'urgente' => 'bg-red-100 text-red-700',
                                    'media'   => 'bg-yellow-100 text-yellow-700',
                                    default   => 'bg-green-100 text-green-700',
                                };
                                $prioLabel = match($t['prioridad']) {
                                    'urgente' => 'Urgente', 'media' => 'Media', default => 'Baja',
                                };
                                // En un caso escalado el Admin gestiona `estado_admin`, así que la
                                // columna muestra ese, no el de Convivencia (que queda como historial).
                                $estadoMostrado = !empty($t['escalado_admin']) && !empty($t['estado_admin'])
                                                ? $t['estado_admin']
                                                : $t['estado'];
                                $estadoInfo  = habbit_catalogo_estados_ticket()[$estadoMostrado] ?? ['bg' => 'bg-slate-100', 'text' => 'text-slate-600', 'label' => ucfirst($estadoMostrado)];
                                $estadoBadge = $estadoInfo['bg'] . ' ' . $estadoInfo['text'];
                                $estadoLabel = $estadoInfo['label'];
                                $soloLectura = $t['destino_rol'] === 'convivencia'
                                    && !empty($t['visible_admin_exencion'])
                                    && empty($t['escalado_admin']);
                                $asignadoA = match(true) {
                                    !empty($t['escalado_admin'])        => 'Escalado desde Convivencia',
                                    $t['destino_rol'] === 'convivencia' => 'Convivencia (solo lectura)',
                                    $t['destino_rol'] === 'contador'    => 'Contaduría',
                                    default => ($t['asignado_nombre'] ?? '') ?: 'Administración',
                                };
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
                                // Comprobantes del proceso: el admin ve y gestiona los de todas sus solicitudes
                                $docs = array_map(fn($d) => [
                                    'id'     => (int) $d['id'],
                                    'nombre' => htmlspecialchars($d['nombre_original'], ENT_QUOTES),
                                    'ext'    => $d['extension'],
                                    'peso'   => habbit_peso_archivo((int) $d['tamano']),
                                    'autor'  => htmlspecialchars($d['nombre'] . ' ' . $d['apellido'] . ' · ' . ucfirst($d['rol'])),
                                    'fecha'  => date('d/m/Y H:i', strtotime($d['creado_en'])),
                                    'borrar' => true,
                                ], $documentosMap[$t['id']] ?? []);
                                $td = [
                                    'id'          => $t['id'],
                                    'titulo'      => $t['titulo'],
                                    'descripcion' => $t['descripcion'],
                                    'estado'      => $t['estado'],
                                    // Ciclo propio del Admin en casos escalados (NULL si no lo es).
                                    'estadoAdmin' => $t['estado_admin'] ?? null,
                                    'escalado'    => (int) ($t['escalado_admin'] ?? 0),
                                    'prioridad'   => $t['prioridad'],
                                    'categoria'   => $t['categoria'],
                                    'evidencia'   => $t['evidencia_url'] ?? '',
                                    'creador'     => $t['creador_nombre'] . ' ' . $t['creador_apellido'],
                                    // Apartamento señalado como posible implicado (lo pone el celador; opcional).
                                    'implicado'     => trim((string)($t['implicado_torre'] ?? '')
                                                      . (!empty($t['implicado_apto']) ? ' - Apto ' . $t['implicado_apto'] : '')),
                                    'asignado'    => $asignadoA,
                                    'creado_en'   => $t['creado_en'],
                                    'soloLectura' => $soloLectura,
                                    'destinoRol'  => $t['destino_rol'],
                                    'comentarios' => $coms,
                                    'notas'         => $notas,
                                    'medidas'     => $medidasMap[$t['id']] ?? [],
                                    // Datos del permiso de vehículo, solo si la solicitud es de ese tipo.
                                    'permisoVeh'  => ((int) $t['categoria_id'] === (int) $catPermisoVeh)
                                                   ? ($permisoVehModel->getPorTicket((int) $t['id']) ?: ['estado' => 'pendiente'])
                                                   : null,
                                    'documentos'  => $docs,
                                    'archivada'   => !empty($t['status_archivado']),
                                ];
                            ?>
                            <?php include __DIR__ . '/../layouts/_fila_solicitud_inicio.php'; ?>
                                <td class="px-4 py-3 text-slate-500 text-xs"><?= htmlspecialchars($asignadoA) ?></td>
                            <?php include __DIR__ . '/../layouts/_fila_solicitud_fin.php'; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php include __DIR__ . '/../layouts/_solicitudes_paginacion.php'; ?>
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
                    <?php
                    $destinoBadge = fn($rol) => match($rol) {
                        'contador'    => 'bg-purple-50 text-purple-600',
                        'convivencia' => 'bg-orange-50 text-orange-600',
                        default       => 'bg-blue-50 text-blue-600',
                    };
                    $destinoLabel = fn($rol) => match($rol) {
                        'contador'    => 'Contaduría',
                        'convivencia' => 'Convivencia',
                        default       => 'Administrador',
                    };
                    ?>
                    <!-- Residentes -->
                    <div>
                        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-2">
                            <i class="fa-solid fa-user mr-1"></i>Residentes
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <?php foreach ($categoriasResidente as $c): ?>
                            <span class="<?= $destinoBadge($c['destino_rol']) ?> text-xs font-medium px-3 py-1.5 rounded-full"
                                  title="Va a: <?= $destinoLabel($c['destino_rol']) ?>">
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
                            <?php foreach ($categoriasCelador as $c): ?>
                            <span class="<?= $destinoBadge($c['destino_rol']) ?> text-xs font-medium px-3 py-1.5 rounded-full"
                                  title="Va a: <?= $destinoLabel($c['destino_rol']) ?>">
                                <?= htmlspecialchars($c['nombre']) ?>
                            </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <!-- Agregar categoría -->
                    <form method="POST" action="<?= BASE_URL ?>routes/tickets.php" class="flex gap-2 flex-wrap pt-2 border-t border-slate-100">
                        <input type="hidden" name="action" value="agregar_categoria_ticket">
                        <?= Auth::campoCsrf() ?>
                        <select name="rol_categoria" required aria-label="Rol de la categoría"
                                class="px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                            <option value="titular">Titular</option>
                            <option value="celador">Celador</option>
                        </select>
                        <input type="text" name="nombre_categoria" required maxlength="100"
                               aria-label="Nombre de la nueva categoría"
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

        <?php include __DIR__ . '/../layouts/_solicitudes_detalle.php'; ?>

    </div><!-- end main flex -->

</main>

<script src="<?= BASE_URL ?>assets/js/solicitudes.js"></script>
<script>
const BASE_URL  = '<?= addslashes(BASE_URL) ?>';
const CSRF_NAME = '_csrf';
const CSRF      = '<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>';
// Lo que cambia de esta vista para el código compartido de assets/js/solicitudes.js
const SOLICITUDES = { prefijo: 'tkt', csvArchivo: 'solicitudes.csv', csvAsignado: true, paramsMes: <?= json_encode(['rol_creador' => $tabActual]) ?> };

function abrirDetalle(t, rowEl) {
    if (activeRow) activeRow.classList.remove('selected');
    activeRow = rowEl;
    rowEl.classList.add('selected');

    const ESTADOS_ADMIN        = <?= json_encode(array_combine(
        habbit_estados_administrador(),
        array_map(fn($v) => habbit_catalogo_estados_ticket()[$v]['label'], habbit_estados_administrador())
    ), JSON_UNESCAPED_UNICODE) ?>;
    // Etiqueta de cualquier estado, incluidos los antiguos (Abierto / En proceso / Cerrado)
    const MEDIDAS = <?= json_encode(habbit_medidas_solicitud(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const ESTADOS_CATALOGO     = <?= json_encode(array_map(
        fn($i) => $i['label'], habbit_catalogo_estados_ticket()
    ), JSON_UNESCAPED_UNICODE) ?>;

    // El Admin SIEMPRE usa su ciclo: En Revisión → En Trámite → Tramitado / Terminado,
    // también en los casos escalados desde Convivencia. En esos, el valor que edita es
    // `estado_admin`; el `estado` de Convivencia queda como historial y no se toca.
    const esEscalado   = t.destinoRol === 'convivencia' && t.escalado === 1;
    const estadoActual = esEscalado ? (t.estadoAdmin ?? 'en_revision') : t.estado;
    const estadoOpts = Object.keys(ESTADOS_ADMIN)
        .map(e => `<option value="${e}" ${estadoActual===e?'selected':''}>${ESTADOS_ADMIN[e]}</option>`)
        .join('');



    const PUEDE_ADJUNTAR = true;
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

    // ── Medidas aplicadas: checklist exclusivo del Administrador.
    // Se envía la lista completa de lo marcado; lo que no viaje queda desmarcado.
    const medidasHtml = `
        <div class="border-t border-slate-100 pt-4">
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">
                Medidas aplicadas
            </p>
            <p class="text-[10px] text-slate-400 mb-2 flex items-center gap-1.5">
                <i class="fa-solid fa-gavel text-[9px]"></i>
                Marca las que se hayan tomado sobre esta solicitud.
            </p>
            <form method="POST" action="${BASE_URL}routes/tickets.php">
                <input type="hidden" name="action"    value="actualizar_medidas">
                <input type="hidden" name="ticket_id" value="${t.id}">
                <input type="hidden" name="${CSRF_NAME}" value="${CSRF}">
                <div class="space-y-1.5">
                    ${Object.keys(MEDIDAS).map(k => `
                    <label class="flex items-start gap-2 px-3 py-2 rounded-xl border border-slate-200 cursor-pointer hover:bg-slate-50 transition">
                        <input type="checkbox" name="medidas[]" value="${k}"
                               ${t.medidas.includes(k) ? 'checked' : ''}
                               class="mt-0.5 accent-primary">
                        <span class="text-xs text-slate-700 leading-snug">${MEDIDAS[k]}</span>
                    </label>`).join('')}
                </div>
                <button type="submit"
                        class="mt-2 w-full py-2 rounded-xl bg-primary hover:bg-blue-500 text-white text-xs font-semibold transition">
                    <i class="fa-solid fa-floppy-disk mr-1"></i> Guardar medidas
                </button>
            </form>
        </div>`;

    const esPermisoVeh = !!t.permisoVeh;
    // ── Autorización de cambio de vehículo: esta solicitud no usa el ciclo de
    // estados ni las medidas. Solo respuesta y los botones Aprobado / Denegado.
    const permisoVehHtml = !t.permisoVeh ? '' : (
        t.permisoVeh.estado !== 'pendiente' ? `
        <div class="border-t border-slate-100 pt-4">
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">
                Autorización de cambio de vehículo
            </p>
            <div class="rounded-xl px-3 py-2 ${t.permisoVeh.estado === 'aprobado' ? 'bg-emerald-50 border border-emerald-200' : 'bg-red-50 border border-red-200'}">
                <p class="text-xs font-semibold ${t.permisoVeh.estado === 'aprobado' ? 'text-emerald-800' : 'text-red-800'}">
                    ${t.permisoVeh.estado === 'aprobado' ? 'Aprobada' : 'Denegada'}
                </p>
                ${t.permisoVeh.respuesta ? `<p class="text-xs text-slate-600 mt-1 whitespace-pre-line">${t.permisoVeh.respuesta}</p>` : ''}
                ${t.permisoVeh.estado === 'aprobado' && t.permisoVeh.codigo
                    ? `<p class="text-[11px] text-slate-500 mt-1">Código emitido: <span class="font-mono font-bold tracking-widest">${t.permisoVeh.codigo}</span>${Number(t.permisoVeh.usado) ? ' · ya utilizado' : ' · sin usar'}</p>`
                    : ''}
            </div>
        </div>` : `
        <div class="border-t border-slate-100 pt-4">
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">
                Autorización de cambio de vehículo
            </p>
            <div class="flex gap-2 mb-3">
                <a href="${BASE_URL}routes/vehiculos.php?action=ver_foto&permiso_id=${t.permisoVeh.id}&foto=tarjeta"
                   target="_blank"
                   class="flex-1 text-center text-xs border border-slate-200 rounded-xl px-3 py-2 hover:bg-slate-50 transition">
                    <i class="fa-solid fa-id-card mr-1"></i> Tarjeta de propiedad
                </a>
                <a href="${BASE_URL}routes/vehiculos.php?action=ver_foto&permiso_id=${t.permisoVeh.id}&foto=soat"
                   target="_blank"
                   class="flex-1 text-center text-xs border border-slate-200 rounded-xl px-3 py-2 hover:bg-slate-50 transition">
                    <i class="fa-solid fa-file-shield mr-1"></i> SOAT
                </a>
            </div>
            <form method="POST" action="${BASE_URL}routes/vehiculos.php">
                <input type="hidden" name="action"    value="resolver">
                <input type="hidden" name="ticket_id" value="${t.id}">
                <input type="hidden" name="${CSRF_NAME}" value="${CSRF}">
                <textarea name="respuesta" rows="3" placeholder="Respuesta para el titular…"
                          class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm resize-none focus:outline-none focus:ring-2 focus:ring-primary/40"></textarea>
                <div class="flex gap-2 mt-2">
                    <button type="submit" name="decision" value="aprobado"
                            onclick="return confirm('¿Aprobar el cambio? Se generará un código y se le enviará al titular.')"
                            class="flex-1 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-600 text-white text-xs font-semibold transition">
                        <i class="fa-solid fa-check mr-1"></i> Aprobado
                    </button>
                    <button type="submit" name="decision" value="denegado"
                            onclick="return confirm('¿Denegar el cambio?')"
                            class="flex-1 py-2 rounded-xl bg-red-500 hover:bg-red-600 text-white text-xs font-semibold transition">
                        <i class="fa-solid fa-xmark mr-1"></i> Denegado
                    </button>
                </div>
            </form>
        </div>`);

    const histItems = solHtmlHistorial(t);

    const panel = solAbrirVentanaDetalle();
    if (!panel) return;
    panel.innerHTML = `
    ${solHtmlCabeceraDetalle(t)}

    <div class="p-5 space-y-5">
        ${solHtmlAsunto(t)}

        ${solHtmlSolicitante(t)}

        ${solHtmlMensaje(t, 'Mensaje del residente')}

        ${permisoVehHtml}
        ${esPermisoVeh ? '' : docsHtml}
        ${esPermisoVeh ? '' : notasHtml}
        ${esPermisoVeh ? '' : medidasHtml}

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

            ${esPermisoVeh ? '' : (t.soloLectura ? `
            <p class="mt-2 flex items-center gap-2 text-xs text-slate-400 bg-slate-50 border border-slate-100 rounded-xl px-3 py-2.5">
                <i class="fa-solid fa-eye text-xs"></i>
                Caso de Convivencia — solo puedes leer y comentar. El estado lo gestiona Convivencia.
            </p>` : `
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
            <p class="text-[10px] text-slate-400 mt-1.5">
                Estado actual: <span class="font-semibold text-slate-500">${ESTADOS_CATALOGO[estadoActual] ?? estadoActual}</span>
                ${esEscalado ? ` · Convivencia lo dejó en <span class="font-semibold text-slate-500">${ESTADOS_CATALOGO[t.estado] ?? t.estado}</span>` : ''}
                ${t.archivada ? ' · la solicitud está archivada' : ''}
            </p>`)}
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
