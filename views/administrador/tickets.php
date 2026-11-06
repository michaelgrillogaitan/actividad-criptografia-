<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/TicketModel.php';

Auth::requerir('administrador');

// Rol del listado para los botones PDF / Excel de los filtros (_filtros_solicitudes.php).
$filtroExportRol = 'administrador';

$tm        = new TicketModel();
$tabActual = filter_input(INPUT_GET, 'rol_creador', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'titular';
[$fechaDesde, $fechaHasta] = habbit_sol_rango_get();

// Las solicitudes Tramitadas / Terminadas salen del listado y solo se ven con este filtro
$verArchivadas = !empty(filter_input(INPUT_GET, 'archivadas', FILTER_SANITIZE_NUMBER_INT));

$filtros = habbit_sol_filtros_get() + [
    'rol_creador'  => $tabActual,
    'archivados'   => $verArchivadas ? 1 : 0,
];

$categorias          = $tm->getCategorias($tabActual);
// Selectores del filtro por unidad: la de quien radica la solicitud o la del «posible implicado»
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
$tickets = habbit_sol_por_fecha($tickets, $fechaDesde, $fechaHasta);
// Solo administrador y convivencia piden las notas internas (segundo parámetro).
$comentariosMap  = $tm->getComentariosPorTickets(array_column($tickets, 'id'), true);
$documentosMap   = $tm->getDocumentosPorTickets(array_column($tickets, 'id'));
$medidasMap      = $tm->getMedidasPorTickets(array_column($tickets, 'id'));
// Las autorizaciones de cambio de vehículo se resuelven con Aprobado/Denegado,
// no con el ciclo de estados normal (ver «Permiso de cambio de vehículo»).
require_once __DIR__ . '/../../models/PermisoVehiculoModel.php';
$permisoVehModel = new PermisoVehiculoModel();
$catPermisoVeh   = $tm->getIdCategoriaPermisoVehiculo();
// Las solicitudes de ingreso de trasteo solo se resuelven con Autorizar / No autorizar.
require_once __DIR__ . '/../../models/TrasteoModel.php';
$trasteoModel = new TrasteoModel();
$catTrasteo   = $tm->getIdCategoriaTrasteo();

$csrfToken = Auth::generarCsrf();

$mesLabel = habbit_mes_label($fechaDesde);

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
            <?php include_once __DIR__ . '/../layouts/_solicitudes_mes.php'; ?>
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
                                [$prioBadge, $prioLabel] = habbit_sol_prioridad($t['prioridad']);
                                // En un caso escalado el Admin gestiona `estado_admin`, así que la
                                // columna muestra ese, no el de Convivencia (que queda como historial).
                                $estadoMostrado = !empty($t['escalado_admin']) && !empty($t['estado_admin'])
                                                ? $t['estado_admin']
                                                : $t['estado'];
                                $estadoInfo  = habbit_catalogo_estados_ticket()[$estadoMostrado] ?? ['bg' => 'bg-slate-100', 'text' => 'text-slate-600', 'label' => ucfirst($estadoMostrado)];
                                $estadoBadge = $estadoInfo['bg'] . ' ' . $estadoInfo['text'];
                                $estadoLabel = $estadoInfo['label'];
                                // «Gestionable» = el admin puede modificar el caso: el que va
                                // directo a administración o el que Convivencia reenvió.
                                // Lo demás (Convivencia en curso, exenciones de Contaduría)
                                // solo se ve: el detalle queda en lectura.
                                $gestionable = $t['destino_rol'] === 'administrador' || !empty($t['escalado_admin']);
                                $soloLectura = !$gestionable;
                                $asignadoA = match(true) {
                                    !empty($t['escalado_admin'])        => 'Escalado desde Convivencia',
                                    $t['destino_rol'] === 'convivencia' => 'Convivencia (solo lectura)',
                                    $t['destino_rol'] === 'contador'    => 'Contaduría (solo lectura)',
                                    default => ($t['asignado_nombre'] ?? '') ?: 'Administración',
                                };
                                $comsTicket = $comentariosMap[$t['id']] ?? [];
                                // La línea de tiempo solo lleva la conversación con el solicitante;
                                // las notas internas se muestran aparte y nunca salen del staff.
                                $coms  = habbit_sol_comentarios($comsTicket, 0);
                                $notas = habbit_sol_comentarios($comsTicket, 1);
                                // Comprobantes del proceso: el admin los gestiona solo en
                                // las solicitudes que administra; el resto es solo lectura.
                                $docs = habbit_sol_documentos($documentosMap[$t['id']] ?? [], fn($d) => $gestionable);
                                $td = habbit_sol_datos($t) + [
                                    // Ciclo propio del Admin en casos escalados (NULL si no lo es).
                                    'estadoAdmin' => $t['estado_admin'] ?? null,
                                    'escalado'    => (int) ($t['escalado_admin'] ?? 0),
                                    'asignado'    => $asignadoA,
                                    'gestionable' => $gestionable,
                                    'soloLectura' => $soloLectura,
                                    'destinoRol'  => $t['destino_rol'],
                                    'comentarios' => $coms,
                                    'notas'         => $notas,
                                    'medidas'     => $medidasMap[$t['id']] ?? [],
                                    // Datos del permiso de vehículo, solo si la solicitud es de ese tipo.
                                    'permisoVeh'  => ((int) $t['categoria_id'] === (int) $catPermisoVeh)
                                                   ? ($permisoVehModel->getPorTicket((int) $t['id']) ?: ['estado' => 'pendiente'])
                                                   : null,
                                    // Datos de la autorización de trasteo, solo si la solicitud es de ese tipo.
                                    'trasteo'     => ((int) $t['categoria_id'] === (int) $catTrasteo)
                                                   ? ($trasteoModel->getPorTicket((int) $t['id'])
                                                       ?: ['estado' => habbit_estado_ticket_es_final($t['estado']) ? 'sin_registro' : 'pendiente'])
                                                   : null,
                                    'documentos'  => $docs,
                                    'archivada'   => !empty($t['status_archivado']),
                                ];
                            ?>
                            <?php include_once __DIR__ . '/../layouts/_fila_solicitud_inicio.php'; habbit_vista_fila_solicitud_inicio($t, $td, $prioBadge, $prioLabel, $estadoBadge, $estadoLabel); ?>
                                <td class="px-4 py-3 text-slate-500 text-xs"><?= htmlspecialchars($asignadoA) ?></td>
                            <?php include_once __DIR__ . '/../layouts/_fila_solicitud_fin.php'; habbit_vista_fila_solicitud_fin($t); ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php include_once __DIR__ . '/../layouts/_solicitudes_paginacion.php'; ?>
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

        <?php include_once __DIR__ . '/../layouts/_solicitudes_detalle.php'; ?>

    </div><!-- end main flex -->

</main>

<script src="<?= BASE_URL ?>assets/js/solicitudes.js?v=<?= @filemtime(ROOT_DIR . '/assets/js/solicitudes.js') ?>"></script>
<script>
const BASE_URL  = '<?= addslashes(BASE_URL) ?>';
const CSRF_NAME = '_csrf';
const CSRF      = '<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>';
// Lo que cambia de esta vista para el código compartido de assets/js/solicitudes.js
const SOLICITUDES = { prefijo: 'tkt', rol: 'administrador', csvArchivo: 'solicitudes.csv', csvAsignado: true, paramsMes: <?= json_encode(['rol_creador' => $tabActual]) ?> };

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

    // «Gestionable» = el admin puede actuar: solicitudes destinadas a administración y
    // las reenviadas desde Convivencia. Las demás (Convivencia en curso, exenciones de
    // Contaduría) quedan en solo lectura: se ven los detalles y nada más.
    const GESTIONABLE = !!t.gestionable;
    const PUEDE_ADJUNTAR = GESTIONABLE;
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
            ${GESTIONABLE ? `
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
            </form>` : `
            <p class="text-[10px] text-slate-400 flex items-center gap-1.5">
                <i class="fa-solid fa-eye text-[9px]"></i>
                Solo lectura: puedes consultar las notas del caso, no agregarlas.
            </p>`}
        </div>`;

    // ── Medidas aplicadas: checklist exclusivo del Administrador.
    // Se envía la lista completa de lo marcado; lo que no viaje queda desmarcado.
    // En solo lectura la lista se muestra igual, pero sin poder modificarla.
    const medidasChecks = Object.keys(MEDIDAS).map(k => `
                    <label class="flex items-start gap-2 px-3 py-2 rounded-xl border border-slate-200 ${GESTIONABLE ? 'cursor-pointer hover:bg-slate-50 transition' : 'bg-slate-50 opacity-70'}">
                        <input type="checkbox" name="medidas[]" value="${k}"
                               ${t.medidas.includes(k) ? 'checked' : ''}
                               ${GESTIONABLE ? '' : 'disabled'}
                               class="mt-0.5 accent-primary">
                        <span class="text-xs text-slate-700 leading-snug">${MEDIDAS[k]}</span>
                    </label>`).join('');
    const medidasHtml = `
        <div class="border-t border-slate-100 pt-4">
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">
                Medidas aplicadas
            </p>
            <p class="text-[10px] text-slate-400 mb-2 flex items-center gap-1.5">
                <i class="fa-solid fa-gavel text-[9px]"></i>
                ${GESTIONABLE ? 'Marca las que se hayan tomado sobre esta solicitud.' : 'Solo lectura: las medidas las registra quien gestiona el caso.'}
            </p>
            ${GESTIONABLE ? `
            <form method="POST" action="${BASE_URL}routes/tickets.php">
                <input type="hidden" name="action"    value="actualizar_medidas">
                <input type="hidden" name="ticket_id" value="${t.id}">
                <input type="hidden" name="${CSRF_NAME}" value="${CSRF}">
                <div class="space-y-1.5">${medidasChecks}</div>
                <button type="submit"
                        class="mt-2 w-full py-2 rounded-xl bg-primary hover:bg-blue-500 text-white text-xs font-semibold transition">
                    <i class="fa-solid fa-floppy-disk mr-1"></i> Guardar medidas
                </button>
            </form>` : `
            <div class="space-y-1.5">${medidasChecks}</div>`}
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
                <textarea name="respuesta" rows="3" aria-label="Respuesta para el titular" placeholder="Respuesta para el titular…"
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

    const esTrasteo = !!t.trasteo;
    // ── Ingreso de trasteo: solo Autorizar / No autorizar. Al autorizar se emite
    // el código que el titular presenta en portería; al no autorizar, el motivo
    // es obligatorio y le llega al titular.
    const trasteoHtml = !t.trasteo ? '' : (() => {
        const tr = t.trasteo;

        if (tr.estado === 'aprobado') {
            const usado = Number(tr.usado) === 1;
            return `
            <div class="border-t border-slate-100 pt-4">
                <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">
                    Autorización de ingreso de trasteo
                </p>
                <div class="rounded-xl px-3 py-2 bg-emerald-50 border border-emerald-200">
                    <p class="text-xs font-semibold text-emerald-800">Trasteo autorizado</p>
                    <p class="text-[11px] text-slate-600 mt-1">
                        Código de portería:
                        <span class="font-mono font-bold tracking-widest text-dark">${tr.codigo ?? ''}</span>
                    </p>
                    <p class="text-[11px] ${usado ? 'text-slate-500' : 'text-emerald-700'} mt-0.5">
                        ${usado ? 'Utilizado en portería el ' + solFmtFecha(tr.verificado_en) : 'Pendiente de presentar en portería.'}
                    </p>
                    ${tr.respuesta ? `<p class="text-xs text-slate-600 mt-1 whitespace-pre-line">${tr.respuesta}</p>` : ''}
                </div>
            </div>`;
        }

        if (tr.estado === 'denegado') {
            return `
            <div class="border-t border-slate-100 pt-4">
                <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">
                    Autorización de ingreso de trasteo
                </p>
                <div class="rounded-xl px-3 py-2 bg-red-50 border border-red-200">
                    <p class="text-xs font-semibold text-red-800">Trasteo no autorizado</p>
                    ${tr.respuesta ? `<p class="text-xs text-slate-600 mt-1 whitespace-pre-line">${tr.respuesta}</p>` : ''}
                </div>
            </div>`;
        }

        if (tr.estado === 'sin_registro') {
            return `
            <div class="border-t border-slate-100 pt-4">
                <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">
                    Autorización de ingreso de trasteo
                </p>
                <p class="text-xs text-slate-400 italic">
                    Esta solicitud se cerró antes de registrar una autorización de trasteo.
                </p>
            </div>`;
        }

        return `
        <div class="border-t border-slate-100 pt-4">
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">
                Autorización de ingreso de trasteo
            </p>
            <p class="text-[11px] text-slate-400 mb-2">
                Autoriza o niega el ingreso. Si no autorizas, debes explicar el motivo:
                el titular recibirá esa respuesta.
            </p>
            <form method="POST" action="${BASE_URL}routes/trasteos.php">
                <input type="hidden" name="action"    value="resolver">
                <input type="hidden" name="ticket_id" value="${t.id}">
                <input type="hidden" name="${CSRF_NAME}" value="${CSRF}">
                <textarea name="respuesta" rows="3" aria-label="Motivo o nota para el titular"
                          placeholder="Motivo si no autorizas (obligatorio) o nota para el titular…"
                          class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm resize-none focus:outline-none focus:ring-2 focus:ring-primary/40"></textarea>
                <div class="flex gap-2 mt-2">
                    <button type="submit" name="decision" value="autorizar"
                            onclick="return confirm('¿Autorizar el ingreso del trasteo? Se generará un código para el titular.')"
                            class="flex-1 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-600 text-white text-xs font-semibold transition">
                        <i class="fa-solid fa-check mr-1"></i> Autorizar
                    </button>
                    <button type="submit" name="decision" value="denegar"
                            onclick="return solTrasteoDenegar(this.form)"
                            class="flex-1 py-2 rounded-xl bg-red-500 hover:bg-red-600 text-white text-xs font-semibold transition">
                        <i class="fa-solid fa-xmark mr-1"></i> No autorizar
                    </button>
                </div>
            </form>
        </div>`;
    })();

    // La respuesta genérica y el ciclo de estados no aplican al trasteo: esa
    // solicitud solo se resuelve con Autorizar / No autorizar.
    const respuestaHtml = esTrasteo ? '' : `
        <!-- Respuesta -->
        <div>
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">Respuesta al residente</p>
            ${GESTIONABLE ? `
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
            </form>` : `
            <p class="mt-2 flex items-center gap-2 text-xs text-slate-400 bg-slate-50 border border-slate-100 rounded-xl px-3 py-2.5">
                <i class="fa-solid fa-eye text-xs"></i>
                La respuesta la escribe ${t.destinoRol === 'contador' ? 'Contaduría' : 'Convivencia'} mientras gestiona el caso.
            </p>`}

            ${esPermisoVeh ? '' : (GESTIONABLE ? `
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
            <p class="text-[10px] text-slate-400 mt-1.5">
                Estado actual: <span class="font-semibold text-slate-500">${ESTADOS_CATALOGO[estadoActual] ?? estadoActual}</span>
                ${esEscalado ? ` · Convivencia lo dejó en <span class="font-semibold text-slate-500">${ESTADOS_CATALOGO[t.estado] ?? t.estado}</span>` : ''}
                ${t.archivada ? ' · la solicitud está archivada' : ''}
            </p>` : `
            <p class="mt-2 flex items-center gap-2 text-xs text-slate-400 bg-slate-50 border border-slate-100 rounded-xl px-3 py-2.5">
                <i class="fa-solid fa-eye text-xs"></i>
                Solo lectura: esta solicitud la está gestionando ${t.destinoRol === 'contador' ? 'Contaduría' : 'Convivencia'}.
                Podrás actuar sobre ella cuando te la reenvíen (${t.destinoRol === 'contador' ? 'Contaduría' : 'Convivencia'} · Reenviar a administración).
            </p>`)}
        </div>`;

    const histItems = solHtmlHistorial(t);

    const panel = solAbrirVentanaDetalle();
    if (!panel) return;
    panel.innerHTML = `
    ${solHtmlCabeceraDetalle(t)}

    <div class="p-5 space-y-5">
        ${solHtmlAsunto(t)}

        ${solHtmlSolicitante(t, PUEDE_ADJUNTAR && !esTrasteo)}

        ${solHtmlMensaje(t, 'Mensaje del residente')}

        ${trasteoHtml}
        ${permisoVehHtml}
        ${(esPermisoVeh || esTrasteo) ? '' : docsHtml}
        ${(esPermisoVeh || esTrasteo) ? '' : notasHtml}
        ${(esPermisoVeh || esTrasteo) ? '' : medidasHtml}

        ${respuestaHtml}

        <!-- Historial -->
        <div class="border-t border-slate-100 pt-4">
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-3">Historial de la solicitud</p>
            <div class="space-y-3">${histItems}</div>
        </div>

        ${solHtmlDescargarCaso(t)}
    </div>`;
}

// No autorizar un trasteo exige explicar el motivo: sin él no se envía el formulario.
function solTrasteoDenegar(form) {
    const txt = form.querySelector('textarea[name="respuesta"]');
    if (!txt || !txt.value.trim()) {
        alert('Para no autorizar el trasteo debes explicar el motivo.');
        if (txt) txt.focus();
        return false;
    }
    return confirm('¿No autorizar el ingreso del trasteo? El motivo se le enviará al titular.');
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
