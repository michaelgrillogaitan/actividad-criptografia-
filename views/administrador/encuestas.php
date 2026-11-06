<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/EncuestaModel.php';
require_once __DIR__ . '/../../models/EncuestaAdjuntoModel.php';

Auth::requerir('administrador');

$em     = new EncuestaModel();
$adjModel = new EncuestaAdjuntoModel();
$torres = $em->getTorres();

/* ── Filtros ── */
$filtros = [
    'estado'      => filter_input(INPUT_GET, 'estado',      FILTER_SANITIZE_SPECIAL_CHARS) ?: '',
    'tipo'        => filter_input(INPUT_GET, 'tipo',        FILTER_SANITIZE_SPECIAL_CHARS) ?: '',
    'fecha_desde' => filter_input(INPUT_GET, 'fecha_desde', FILTER_SANITIZE_SPECIAL_CHARS) ?: '',
    'fecha_hasta' => filter_input(INPUT_GET, 'fecha_hasta', FILTER_SANITIZE_SPECIAL_CHARS) ?: '',
];
$encuestasActivas = $em->getTodas(array_merge($filtros, ['estado' => $filtros['estado'] ?: '']));
$encuestas        = $filtros['estado'] === 'cerrada'
    ? $encuestasActivas
    : array_filter($encuestasActivas, fn($e) => $e['estado'] !== 'cerrada' || $filtros['estado'] === 'cerrada');

/* split activas vs cerradas para la sección inferior */
$listaActivas  = array_values(array_filter($encuestasActivas, fn($e) => $e['estado'] !== 'cerrada'));
$listaCerradas = array_values(array_filter($encuestasActivas, fn($e) => $e['estado'] === 'cerrada'));
$listaTabla    = $filtros['estado'] === 'cerrada' ? $listaCerradas : $listaActivas;

/* ── Detalle encuesta seleccionada ── */
$verId  = (int)(filter_input(INPUT_GET, 'ver', FILTER_SANITIZE_NUMBER_INT) ?? 0);
$enc    = $verId ? $em->getById($verId) : null;
$adjuntosEnc = $verId ? $adjModel->getPorEncuesta($verId) : ['imagen' => [], 'documento' => []];
$opciones = ($enc && $enc['tipo'] !== 'texto_libre') ? $em->getOpciones($verId) : [];
$totalVotos = array_sum(array_column($opciones, 'votos'));

$csrfToken = Auth::generarCsrf();

/* ── Helpers ── */
$estadoBadge = fn(string $e): string => match($e) {
    'activa'     => 'bg-emerald-100 text-emerald-700',
    'cerrada'    => 'bg-slate-100 text-slate-500',
    'programada' => 'bg-amber-100 text-amber-700',
    default      => 'bg-slate-100 text-slate-500',
};
$tipoLabel = fn(string $t): string => match($t) {
    'si_no'        => 'Sí / No',
    'calificacion' => 'Calificación',
    default        => 'Opción múltiple',
};

$pageTitle = 'Encuestas Masivas – Habbit';

// Enlaces de descarga con los filtros actuales (PDF y Excel los genera
// exportar_encuestas.php; el CSV sigue saliendo del listado visible).
$exportParams = $_GET;
unset($exportParams['ver'], $exportParams['format']);
$exportQuery  = http_build_query($exportParams);
$exportUrl    = fn(string $formato): string => 'exportar_encuestas.php?format=' . $formato
    . ($exportQuery !== '' ? '&' . $exportQuery : '');
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<style>
.enc-row { cursor:pointer; transition:background .15s; }
.enc-row:hover { background:#f8fafc; }
.enc-row.selected { background:#f0f9ff; border-left:3px solid #38b6ff; }
.bar-fill { height:10px; border-radius:9999px; background:linear-gradient(90deg,#38b6ff,#60cfff); transition:width .5s ease; }
.bar-track { background:#e2e8f0; border-radius:9999px; overflow:hidden; }
.toggle-wrap input:checked ~ .toggle-bg { background:#38b6ff; }
.toggle-wrap input:checked ~ .toggle-bg .toggle-dot { transform:translateX(1.25rem); }
</style>

<main class="p-4 sm:p-6 min-h-screen">

    <?php include_once __DIR__ . '/../layouts/_alert.php'; ?>

    <!-- ── Encabezado ── -->
    <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Encuestas</h1>
            <p class="text-slate-500 text-sm mt-0.5">Crea, envía y consulta encuestas masivas para conocer la opinión de los residentes.</p>
        </div>
        <button onclick="document.getElementById('modalNuevaEncuesta').classList.remove('hidden')"
                class="flex items-center gap-2 bg-primary hover:bg-blue-500 text-white text-sm font-semibold px-5 py-2.5 rounded-xl transition shadow-sm">
            <i class="fa-solid fa-plus"></i> Nueva encuesta
        </button>
    </div>

    <!-- ── Filtros ── -->
    <form method="GET" class="bg-white rounded-2xl shadow-sm border border-slate-100 p-4 mb-6">
        <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-6 gap-3 items-end">
            <div>
                <label for="filtroFechaDesde" class="text-xs text-slate-500 font-medium mb-1 block">Fecha inicial</label>
                <input type="date" id="filtroFechaDesde" name="fecha_desde" value="<?= htmlspecialchars($filtros['fecha_desde']) ?>"
                       class="w-full text-sm border border-slate-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <div>
                <label for="filtroFechaHasta" class="text-xs text-slate-500 font-medium mb-1 block">Fecha final</label>
                <input type="date" id="filtroFechaHasta" name="fecha_hasta" value="<?= htmlspecialchars($filtros['fecha_hasta']) ?>"
                       class="w-full text-sm border border-slate-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <div>
                <label for="filtroEstado" class="text-xs text-slate-500 font-medium mb-1 block">Estado</label>
                <select id="filtroEstado" name="estado" class="w-full text-sm border border-slate-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">Todas</option>
                    <option value="activa"     <?= $filtros['estado']==='activa'     ? 'selected':'' ?>>Activa</option>
                    <option value="programada" <?= $filtros['estado']==='programada' ? 'selected':'' ?>>Programada</option>
                    <option value="cerrada"    <?= $filtros['estado']==='cerrada'    ? 'selected':'' ?>>Cerrada</option>
                </select>
            </div>
            <div>
                <label for="filtroTipo" class="text-xs text-slate-500 font-medium mb-1 block">Tipo</label>
                <select id="filtroTipo" name="tipo" class="w-full text-sm border border-slate-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">Todos</option>
                    <option value="opcion_multiple" <?= $filtros['tipo']==='opcion_multiple' ? 'selected':'' ?>>Opción múltiple</option>
                    <option value="si_no"           <?= $filtros['tipo']==='si_no'           ? 'selected':'' ?>>Sí / No</option>
                    <option value="calificacion"    <?= $filtros['tipo']==='calificacion'    ? 'selected':'' ?>>Calificación</option>
                </select>
            </div>
            <div class="col-span-2 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
                <button type="submit" class="flex-1 whitespace-nowrap bg-primary hover:bg-blue-500 text-white text-sm font-semibold px-4 py-2 rounded-lg transition">
                    <i class="fa-solid fa-filter mr-1"></i> Filtrar
                </button>
                <a href="encuestas.php" class="flex-1 flex items-center justify-center bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-semibold px-4 py-2 rounded-lg transition">
                    Limpiar
                </a>
                <a href="<?= htmlspecialchars($exportUrl('pdf')) ?>" target="_blank"
                   class="flex-1 flex items-center justify-center whitespace-nowrap bg-red-50 hover:bg-red-100 text-red-700 text-sm font-semibold px-4 py-2 rounded-lg transition border border-red-200">
                    <i class="fa-solid fa-file-pdf mr-1"></i> PDF
                </a>
                <a href="<?= htmlspecialchars($exportUrl('excel')) ?>"
                   class="flex-1 flex items-center justify-center whitespace-nowrap bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-sm font-semibold px-4 py-2 rounded-lg transition border border-emerald-200">
                    <i class="fa-solid fa-file-excel mr-1"></i> Excel
                </a>
                <button type="button" onclick="descargarCSV()"
                        class="flex-1 flex items-center justify-center whitespace-nowrap bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-semibold px-4 py-2 rounded-lg transition">
                    <i class="fa-solid fa-file-csv mr-1"></i> CSV
                </button>
            </div>
        </div>
    </form>

    <!-- ── Contenido principal ── -->
    <div class="flex flex-col lg:flex-row gap-5 lg:items-start">

        <!-- ── Panel izquierdo: tabla ── -->
        <div class="flex-1 min-w-0 w-full">
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                    <p class="font-semibold text-dark text-sm">Listado de encuestas</p>
                    <span class="text-xs text-slate-400" id="contadorTabla">
                        <?= count($listaTabla) ?> encuesta<?= count($listaTabla) !== 1 ? 's' : '' ?>
                    </span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wide">
                                <th class="px-4 py-3 text-left font-medium"># / Código</th>
                                <th class="px-4 py-3 text-left font-medium">Título de la encuesta</th>
                                <th class="px-4 py-3 text-left font-medium">Estado</th>
                                <th class="px-4 py-3 text-left font-medium">Vigencia / cierre</th>
                                <th class="px-4 py-3 text-center font-medium">Votos</th>
                                <th class="px-4 py-3 text-left font-medium">Tipo</th>
                                <th class="px-4 py-3 text-center font-medium">Acción</th>
                            </tr>
                        </thead>
                        <tbody id="tablaBody">
                        <?php if (empty($listaTabla)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-slate-400 py-10">
                                    <i class="fa-solid fa-poll text-3xl mb-2 block text-slate-200"></i>
                                    No hay encuestas registradas.
                                </td>
                            </tr>
                        <?php else: ?>
                        <?php foreach ($listaTabla as $e): ?>
                            <tr class="enc-row border-b border-slate-50 last:border-0 <?= $enc && $enc['id'] == $e['id'] ? 'selected' : '' ?>"
                                data-id="<?= $e['id'] ?>">
                                <td class="px-4 py-3 font-mono text-slate-400 text-xs"><?= htmlspecialchars($e['codigo']) ?></td>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-dark truncate max-w-[180px]"><?= htmlspecialchars($e['titulo']) ?></p>
                                    <?php if ($e['destinatario'] === 'torre' && $e['torre_nombre']): ?>
                                    <p class="text-xs text-slate-400">Torre: <?= htmlspecialchars($e['torre_nombre']) ?></p>
                                    <?php else: ?>
                                    <p class="text-xs text-slate-400">Todo el conjunto</p>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="text-xs px-2.5 py-1 rounded-full font-medium <?= $estadoBadge($e['estado']) ?>">
                                        <?= ucfirst($e['estado']) ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-slate-600 text-xs">
                                    <?= date('d/m/Y', strtotime($e['fecha_cierre'])) ?>
                                    <?php if ($e['estado'] === 'activa'): ?>
                                    <br><span class="text-primary">(<?= max(0,(int)$e['dias_restantes']) ?> días)</span>
                                    <?php elseif ($e['estado'] === 'programada' && !empty($e['fecha_inicio'])): ?>
                                    <br><span class="text-amber-600">Se publica el <?= date('d/m/Y', strtotime($e['fecha_inicio'])) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-center font-semibold text-dark"><?= (int)$e['total_votos'] ?></td>
                                <td class="px-4 py-3 text-slate-500 text-xs"><?= $tipoLabel($e['tipo']) ?></td>
                                <td class="px-4 py-3 text-center">
                                    <a href="encuestas.php?ver=<?= $e['id'] ?><?= $filtros['estado'] ? '&estado='.$filtros['estado']:'' ?>"
                                       class="inline-flex items-center gap-1.5 bg-primary/10 hover:bg-primary/20 text-primary text-xs font-semibold px-3 py-1.5 rounded-lg transition">
                                        <i class="fa-solid fa-eye text-[10px]"></i> Abrir
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <!-- Paginación JS -->
                <div class="px-5 py-3 border-t border-slate-100 flex items-center justify-between gap-3 text-xs text-slate-500">
                    <span id="paginInfo">Mostrando <?= count($listaTabla) ?> encuesta<?= count($listaTabla) !== 1 ? 's' : '' ?></span>
                    <div id="paginNav" class="flex gap-1"></div>
                </div>
            </div>

            <!-- ── Encuestas anteriores ── -->
            <?php if (!$filtros['estado'] && !empty($listaCerradas)): ?>
            <div class="mt-4 bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
                <div class="flex items-center gap-3 mb-2">
                    <div class="w-8 h-8 rounded-lg bg-slate-100 flex items-center justify-center">
                        <i class="fa-solid fa-clock-rotate-left text-slate-500 text-sm"></i>
                    </div>
                    <div>
                        <p class="font-semibold text-dark text-sm">Encuestas anteriores</p>
                        <p class="text-xs text-slate-400">Consulta encuestas cerradas y sus resultados históricos.</p>
                    </div>
                    <a href="encuestas.php?estado=cerrada"
                       class="ml-auto text-primary text-xs hover:underline font-medium">
                        Ver las <?= count($listaCerradas) ?> encuestas cerradas →
                    </a>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- ── Panel derecho: detalle ── -->
        <div class="w-full lg:w-[420px] flex-shrink-0 lg:sticky lg:top-6 space-y-4 <?= $enc ? 'order-first lg:order-none' : 'hidden lg:block' ?>">

        <?php if (!$enc): ?>
            <!-- Placeholder -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-10 text-center">
                <div class="w-16 h-16 rounded-2xl bg-slate-50 flex items-center justify-center mx-auto mb-3">
                    <i class="fa-solid fa-poll text-slate-300 text-3xl"></i>
                </div>
                <p class="font-semibold text-slate-500">Selecciona una encuesta</p>
                <p class="text-xs text-slate-400 mt-1">Haz clic en "Abrir" para ver los resultados y configuración.</p>
            </div>

        <?php else: ?>

            <!-- ── Tarjeta de detalle / resultados ── -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
                <!-- Header tarjeta -->
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <span class="font-mono text-xs text-slate-400"><?= htmlspecialchars($enc['codigo']) ?></span>
                        <span class="text-xs px-2.5 py-1 rounded-full font-medium <?= $estadoBadge($enc['estado']) ?>">
                            <?= ucfirst($enc['estado']) ?>
                        </span>
                    </div>
                    <div class="flex items-center gap-2">
                        <?php if ($enc['destinatario'] === 'torre' && $enc['torre_nombre']): ?>
                        <span class="text-xs bg-blue-50 text-blue-600 px-2 py-0.5 rounded-full">
                            Torre: <?= htmlspecialchars($enc['torre_nombre']) ?>
                        </span>
                        <?php else: ?>
                        <span class="text-xs bg-slate-50 text-slate-500 px-2 py-0.5 rounded-full">Todo el conjunto</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="p-5">
                    <!-- Título -->
                    <h2 class="font-bold text-dark text-base leading-snug mb-4">
                        <?= htmlspecialchars($enc['titulo']) ?>
                    </h2>

                    <!-- Info chips -->
                    <div class="grid grid-cols-2 gap-3 mb-4">
                        <div class="bg-slate-50 rounded-xl p-3">
                            <p class="text-[10px] text-slate-400 uppercase tracking-wide mb-0.5">Fecha de creación</p>
                            <p class="text-xs font-semibold text-dark">
                                <?= date('d/m/Y', strtotime($enc['creado_en'])) ?>
                            </p>
                        </div>
                        <div class="bg-slate-50 rounded-xl p-3">
                            <p class="text-[10px] text-slate-400 uppercase tracking-wide mb-0.5">Cierre / vigencia</p>
                            <p class="text-xs font-semibold text-dark">
                                <?= date('d/m/Y', strtotime($enc['fecha_cierre'])) ?>
                                <?php if ($enc['estado'] === 'activa' && $enc['dias_restantes'] >= 0): ?>
                                <span class="text-primary">(<?= (int)$enc['dias_restantes'] ?>d)</span>
                                <?php endif; ?>
                            </p>
                        </div>
                        <div class="bg-slate-50 rounded-xl p-3">
                            <p class="text-[10px] text-slate-400 uppercase tracking-wide mb-0.5">Total votos</p>
                            <p class="text-xs font-semibold text-dark"><?= (int)$enc['total_votos'] ?></p>
                        </div>
                        <div class="bg-slate-50 rounded-xl p-3">
                            <p class="text-[10px] text-slate-400 uppercase tracking-wide mb-0.5">Tipo de encuesta</p>
                            <p class="text-xs font-semibold text-dark"><?= $tipoLabel($enc['tipo']) ?></p>
                        </div>
                    </div>

                    <!-- Pregunta -->
                    <p class="text-xs text-slate-500 italic bg-slate-50 rounded-xl px-4 py-3 mb-4 leading-relaxed">
                        "<?= htmlspecialchars($enc['pregunta']) ?>"
                    </p>

                    <!-- Fotos y documentos adjuntos -->
                    <?php
                    include_once __DIR__ . '/../layouts/_adjuntos_encuesta.php';
                    habbit_vista_adjuntos_encuesta($adjuntosEnc, true, $csrfToken);
                    ?>

                    <!-- Resultados / Barras -->
                    <?php if (!empty($opciones)): ?>
                    <div class="space-y-3 mb-4">
                        <?php foreach ($opciones as $op):
                            $pct = $totalVotos > 0 ? round(($op['votos'] / $totalVotos) * 100) : 0;
                        ?>
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <p class="text-xs text-slate-700 font-medium truncate max-w-[220px]">
                                    <?= htmlspecialchars($op['texto']) ?>
                                </p>
                                <div class="flex items-center gap-2 flex-shrink-0">
                                    <span class="text-xs text-slate-400"><?= $op['votos'] ?> votos</span>
                                    <span class="text-xs font-bold text-dark w-8 text-right"><?= $pct ?>%</span>
                                </div>
                            </div>
                            <div class="bar-track w-full h-[10px]">
                                <div class="bar-fill" style="width:<?= $pct ?>%"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <p class="text-xs text-slate-400 text-right mb-4">Total de votos: <?= $totalVotos ?></p>
                    <?php elseif ($enc['tipo'] === 'texto_libre'): ?>
                    <div class="bg-slate-50 rounded-xl p-4 mb-4 text-center">
                        <i class="fa-solid fa-comment-dots text-slate-300 text-2xl mb-1"></i>
                        <p class="text-xs text-slate-400">Encuesta de texto libre – las respuestas no se grafican.</p>
                    </div>
                    <?php else: ?>
                    <div class="bg-slate-50 rounded-xl p-4 mb-4 text-center">
                        <p class="text-xs text-slate-400">Aún no hay opciones ni votos registrados.</p>
                    </div>
                    <?php endif; ?>

                    <!-- Acciones detalle -->
                    <div class="flex gap-2">
                        <?php if ($enc['estado'] !== 'cerrada'): ?>
                        <form method="POST" action="<?= BASE_URL ?>routes/encuestas.php"
                              onsubmit="return confirm('¿Cerrar esta encuesta? Ya no recibirá votos.')">
                            <input type="hidden" name="_csrf" value="<?= $csrfToken ?>">
                            <input type="hidden" name="action" value="cerrar">
                            <input type="hidden" name="encuesta_id" value="<?= $enc['id'] ?>">
                            <button type="submit"
                                    class="text-xs bg-red-50 hover:bg-red-100 text-red-600 border border-red-200 font-semibold px-3 py-2 rounded-lg transition">
                                <i class="fa-solid fa-lock mr-1"></i> Cerrar encuesta
                            </button>
                        </form>
                        <?php else: ?>
                        <span class="text-xs bg-slate-100 text-slate-400 px-3 py-2 rounded-lg">Encuesta cerrada</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- ── Tarjeta de configuración ── -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100">
                    <p class="font-semibold text-dark text-sm">Configuración de encuesta</p>
                </div>
                <div class="p-5">
                    <form method="POST" action="<?= BASE_URL ?>routes/encuestas.php" enctype="multipart/form-data">
                        <input type="hidden" name="_csrf" value="<?= $csrfToken ?>">
                        <input type="hidden" name="action" value="guardar">
                        <input type="hidden" name="encuesta_id" value="<?= $enc['id'] ?>">

                        <!-- Título -->
                        <div class="mb-4">
                            <label for="editTitulo" class="text-xs text-slate-500 font-medium mb-1 block">Título de la encuesta *</label>
                            <input type="text" id="editTitulo" name="titulo" required
                                   value="<?= htmlspecialchars($enc['titulo']) ?>"
                                   class="w-full text-sm border border-slate-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-primary/40">
                        </div>

                        <!-- Pregunta -->
                        <div class="mb-4">
                            <label for="editPregunta" class="text-xs text-slate-500 font-medium mb-1 block">Pregunta principal *</label>
                            <textarea id="editPregunta" name="pregunta" required rows="3"
                                      class="w-full text-sm border border-slate-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-primary/40 resize-none"><?= htmlspecialchars($enc['pregunta']) ?></textarea>
                        </div>

                        <!-- Tipo + destinatario -->
                        <div class="grid grid-cols-2 gap-3 mb-4">
                            <div>
                                <label for="editTipo" class="text-xs text-slate-500 font-medium mb-1 block">Tipo</label>
                                <select id="editTipo" name="tipo" class="w-full text-sm border border-slate-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-primary/40">
                                    <option value="opcion_multiple" <?= $enc['tipo']==='opcion_multiple'?'selected':'' ?>>Opción múltiple</option>
                                    <option value="si_no"           <?= $enc['tipo']==='si_no'?'selected':'' ?>>Sí / No</option>
                                    <option value="calificacion"    <?= $enc['tipo']==='calificacion'?'selected':'' ?>>Calificación</option>
                                </select>
                            </div>
                            <div>
                                <label for="editDest" class="text-xs text-slate-500 font-medium mb-1 block">Destinatario</label>
                                <select name="destinatario" id="editDest" onchange="toggleEditTorre()"
                                        class="w-full text-sm border border-slate-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-primary/40">
                                    <option value="todo"  <?= $enc['destinatario']==='todo'?'selected':'' ?>>Todo el conjunto</option>
                                    <option value="torre" <?= $enc['destinatario']==='torre'?'selected':'' ?>>Torre específica</option>
                                </select>
                            </div>
                        </div>

                        <!-- Torre select -->
                        <div id="editTorreWrap" class="mb-4 <?= $enc['destinatario']==='torre' ? '':'hidden' ?>">
                            <label for="editTorreId" class="text-xs text-slate-500 font-medium mb-1 block">Torre</label>
                            <select id="editTorreId" name="torre_id" class="w-full text-sm border border-slate-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-primary/40">
                                <option value="">— Seleccionar —</option>
                                <?php foreach ($torres as $t): ?>
                                <option value="<?= $t['id'] ?>" <?= $enc['torre_id']==$t['id']?'selected':'' ?>>
                                    <?= htmlspecialchars($t['nombre']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <?php if ($enc['estado'] === 'programada'): ?>
                        <!-- Encuesta programada: su fecha de publicación se puede mover -->
                        <div class="mb-4">
                            <label for="editFechaInicio" class="text-xs text-slate-500 font-medium mb-1 block">Fecha de publicación *</label>
                            <input type="date" id="editFechaInicio" name="fecha_inicio" required
                                   min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
                                   value="<?= htmlspecialchars((string) $enc['fecha_inicio']) ?>"
                                   class="w-full text-sm border border-slate-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-primary/40">
                            <p class="text-[11px] text-slate-400 mt-1">Ese día se publica sola y se avisa por correo a los titulares.</p>
                        </div>
                        <?php endif; ?>

                        <!-- Fecha cierre + estado toggle -->
                        <div class="grid grid-cols-2 gap-3 mb-5">
                            <div>
                                <label for="editFechaCierre" class="text-xs text-slate-500 font-medium mb-1 block">Fecha de cierre *</label>
                                <input type="date" id="editFechaCierre" name="fecha_cierre" required
                                       value="<?= htmlspecialchars($enc['fecha_cierre']) ?>"
                                       class="w-full text-sm border border-slate-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-primary/40">
                            </div>
                            <div>
                                <p class="text-xs text-slate-500 font-medium mb-1">Estado</p>
                                <label class="toggle-wrap flex items-center gap-2.5 mt-2 cursor-pointer select-none">
                                    <input type="checkbox" name="estado_activa" value="1" class="sr-only"
                                           <?= in_array($enc['estado'],['activa','programada']) ? 'checked' : '' ?>>
                                    <div class="toggle-bg relative w-10 h-6 bg-slate-200 rounded-full transition-colors duration-200">
                                        <div class="toggle-dot absolute top-1 left-1 w-4 h-4 bg-white rounded-full shadow transition-transform duration-200"></div>
                                    </div>
                                    <span class="text-sm text-slate-600">Activa</span>
                                </label>
                            </div>
                        </div>

                        <!-- Adjuntar más fotos o documentos -->
                        <div class="mb-5 pt-4 border-t border-slate-100 space-y-3">
                            <p class="text-xs font-semibold text-slate-700">Agregar más fotos o documentos</p>
                            <div>
                                <label for="editInputFotos"
                                       class="flex items-center justify-center gap-2 w-full py-2.5 border-2 border-dashed border-slate-200 rounded-xl cursor-pointer hover:border-primary/50 hover:bg-primary/5 transition text-slate-400 text-xs">
                                    <i class="fa-solid fa-images text-primary"></i>
                                    <span>Agregar fotos (JPG, PNG, GIF, WEBP)</span>
                                </label>
                                <input type="file" name="fotos[]" id="editInputFotos" multiple
                                       accept="image/jpeg,image/png,image/gif,image/webp"
                                       class="sr-only" onchange="previsualizarFotosEncuesta(this, 'previewFotosEdit', 'gridFotosEdit')">
                                <div id="previewFotosEdit" class="hidden mt-2">
                                    <div id="gridFotosEdit" class="grid grid-cols-4 gap-2"></div>
                                    <button type="button" onclick="limpiarArchivosEncuesta('editInputFotos', 'previewFotosEdit', 'gridFotosEdit')"
                                            class="text-xs text-red-500 hover:underline mt-1.5">Quitar fotos</button>
                                </div>
                            </div>

                            <div>
                                <label for="editInputDocs"
                                       class="flex items-center justify-center gap-2 w-full py-2.5 border-2 border-dashed border-slate-200 rounded-xl cursor-pointer hover:border-primary/50 hover:bg-primary/5 transition text-slate-400 text-xs">
                                    <i class="fa-solid fa-paperclip text-primary"></i>
                                    <span>Agregar documentos (PDF, Word, Excel)</span>
                                </label>
                                <input type="file" name="documentos[]" id="editInputDocs" multiple
                                       accept=".pdf,.doc,.docx,.xls,.xlsx"
                                       class="sr-only" onchange="listarDocsEncuesta(this, 'previewDocsEdit', 'listaDocsEdit')">
                                <div id="previewDocsEdit" class="hidden mt-2">
                                    <ul id="listaDocsEdit" class="space-y-1"></ul>
                                    <button type="button" onclick="limpiarArchivosEncuesta('editInputDocs', 'previewDocsEdit', 'listaDocsEdit')"
                                            class="text-xs text-red-500 hover:underline mt-1.5">Quitar documentos</button>
                                </div>
                            </div>
                        </div>

                        <button type="submit"
                                class="w-full bg-primary hover:bg-blue-500 text-white font-semibold text-sm py-2.5 rounded-xl transition">
                            <i class="fa-solid fa-floppy-disk mr-1.5"></i> Guardar encuesta
                        </button>
                    </form>

                    <!-- Opciones -->
                    <?php if ($enc['tipo'] !== 'texto_libre'): ?>
                    <div class="mt-5 pt-5 border-t border-slate-100">
                        <p class="text-xs text-slate-500 font-medium mb-3">
                            Opciones (<?= count($opciones) ?>) *
                        </p>
                        <div class="space-y-2 mb-3">
                            <?php foreach ($opciones as $op): ?>
                            <div class="flex items-center gap-2 bg-slate-50 rounded-lg px-3 py-2">
                                <i class="fa-solid fa-grip-dots-vertical text-slate-300 text-sm"></i>
                                <p class="flex-1 text-sm text-dark truncate"><?= htmlspecialchars($op['texto']) ?></p>
                                <span class="text-xs text-slate-400"><?= $op['votos'] ?> v.</span>
                                <form method="POST" action="<?= BASE_URL ?>routes/encuestas.php"
                                      onsubmit="return confirm('¿Eliminar esta opción?')">
                                    <input type="hidden" name="_csrf" value="<?= $csrfToken ?>">
                                    <input type="hidden" name="action" value="eliminar_opcion">
                                    <input type="hidden" name="opcion_id" value="<?= $op['id'] ?>">
                                    <input type="hidden" name="encuesta_id" value="<?= $enc['id'] ?>">
                                    <button type="submit" class="text-red-400 hover:text-red-600 transition p-1">
                                        <i class="fa-solid fa-trash-can text-xs"></i>
                                    </button>
                                </form>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <!-- Agregar opción -->
                        <form method="POST" action="<?= BASE_URL ?>routes/encuestas.php" class="flex gap-2">
                            <input type="hidden" name="_csrf" value="<?= $csrfToken ?>">
                            <input type="hidden" name="action" value="agregar_opcion">
                            <input type="hidden" name="encuesta_id" value="<?= $enc['id'] ?>">
                            <input type="text" id="nuevaOpcionTexto" name="texto"
                                   aria-label="Texto de la nueva opción"
                                   placeholder="Nueva opción…" required
                                   class="flex-1 text-sm border border-slate-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/40">
                            <button type="submit"
                                    class="text-primary font-semibold text-sm px-3 py-2 rounded-lg border border-primary/30 hover:bg-primary/5 transition">
                                <i class="fa-solid fa-plus"></i>
                            </button>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

        <?php endif; ?>
        </div><!-- /panel derecho -->
    </div>
</main>

<!-- ══════════════════════════════════════════════════
     Modal: Nueva encuesta
═══════════════════════════════════════════════════ -->
<div id="modalNuevaEncuesta"
     class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between px-6 py-5 border-b border-slate-100">
            <h2 class="font-bold text-dark">Nueva encuesta</h2>
            <button onclick="cerrarModal()"
                    class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 flex items-center justify-center transition">
                <i class="fa-solid fa-xmark text-slate-500 text-sm"></i>
            </button>
        </div>
        <form method="POST" action="<?= BASE_URL ?>routes/encuestas.php" enctype="multipart/form-data" class="p-6 space-y-4">
            <input type="hidden" name="_csrf" value="<?= $csrfToken ?>">
            <input type="hidden" name="action" value="crear">

            <div>
                <label for="modalTitulo" class="text-xs text-slate-500 font-medium mb-1 block">Título de la encuesta *</label>
                <input type="text" id="modalTitulo" name="titulo" required placeholder="Ej. Mejoras en el parque principal"
                       class="w-full text-sm border border-slate-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>

            <div>
                <label for="modalPregunta" class="text-xs text-slate-500 font-medium mb-1 block">Pregunta principal *</label>
                <textarea id="modalPregunta" name="pregunta" required rows="3" placeholder="¿Cuál es la pregunta principal de esta encuesta?"
                          class="w-full text-sm border border-slate-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-primary/40 resize-none"></textarea>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="modalTipo" class="text-xs text-slate-500 font-medium mb-1 block">Tipo de encuesta *</label>
                    <select name="tipo" id="modalTipo" onchange="toggleOpciones()"
                            class="w-full text-sm border border-slate-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-primary/40">
                        <option value="opcion_multiple">Opción múltiple</option>
                        <option value="si_no">Sí / No</option>
                        <option value="calificacion">Calificación</option>
                    </select>
                </div>
                <div>
                    <label for="modalEstado" class="text-xs text-slate-500 font-medium mb-1 block">Estado *</label>
                    <select id="modalEstado" name="estado" onchange="toggleFechaPublicacion()"
                            class="w-full text-sm border border-slate-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-primary/40">
                        <option value="activa">Activa</option>
                        <option value="programada">Programada</option>
                    </select>
                </div>
            </div>

            <!-- Solo para «Programada»: el día en que el cron diario la publica y avisa -->
            <div id="modalFechaInicioWrap" class="hidden">
                <label for="modalFechaInicio" class="text-xs text-slate-500 font-medium mb-1 block">Fecha de publicación *</label>
                <input type="date" id="modalFechaInicio" name="fecha_inicio"
                       min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
                       class="w-full text-sm border border-slate-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-primary/40">
                <p class="text-[11px] text-slate-400 mt-1">Ese día se publica sola y se avisa por correo a los titulares.</p>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="modalDest" class="text-xs text-slate-500 font-medium mb-1 block">Destinatario *</label>
                    <select name="destinatario" id="modalDest" onchange="toggleModalTorre()"
                            class="w-full text-sm border border-slate-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-primary/40">
                        <option value="todo">Todo el conjunto</option>
                        <option value="torre">Torre específica</option>
                    </select>
                </div>
                <div id="modalTorreWrap" class="hidden">
                    <label for="modalTorreSelect" class="text-xs text-slate-500 font-medium mb-1 block">Torre *</label>
                    <select id="modalTorreSelect" name="torre_id"
                            class="w-full text-sm border border-slate-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-primary/40">
                        <option value="">— Seleccionar —</option>
                        <?php foreach ($torres as $t): ?>
                        <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div id="modalFechaCols">
                    <label for="modalFechaCierre" class="text-xs text-slate-500 font-medium mb-1 block">Fecha de cierre *</label>
                    <input type="date" id="modalFechaCierre" name="fecha_cierre" required
                           min="<?= date('Y-m-d') ?>"
                           class="w-full text-sm border border-slate-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
            </div>

            <!-- Opciones dinámicas -->
            <div id="seccionOpciones">
                <div class="flex items-center justify-between mb-2">
                    <p class="text-xs text-slate-500 font-medium">Opciones de respuesta *</p>
                    <button type="button" onclick="agregarOpcionModal()"
                            class="text-primary text-xs font-semibold hover:underline">
                        + Agregar opción
                    </button>
                </div>
                <div id="opcionesContainer" class="space-y-2">
                    <div class="flex items-center gap-2">
                        <input type="text" name="opciones[]" placeholder="Opción 1"
                               aria-label="Opción 1 de la encuesta"
                               class="flex-1 text-sm border border-slate-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/40">
                        <button type="button" onclick="quitarOpcion(this)" class="text-red-400 hover:text-red-600 p-1">
                            <i class="fa-solid fa-trash-can text-xs"></i>
                        </button>
                    </div>
                    <div class="flex items-center gap-2">
                        <input type="text" name="opciones[]" placeholder="Opción 2"
                               aria-label="Opción 2 de la encuesta"
                               class="flex-1 text-sm border border-slate-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/40">
                        <button type="button" onclick="quitarOpcion(this)" class="text-red-400 hover:text-red-600 p-1">
                            <i class="fa-solid fa-trash-can text-xs"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Fotos adjuntas (opcional) -->
            <div>
                <p class="text-xs text-slate-500 font-medium mb-1.5">
                    Fotos <span class="text-slate-400 font-normal">(opcional · JPG, PNG, GIF, WEBP · hasta 10 de 8 MB)</span>
                </p>
                <label for="modalInputFotos"
                       class="flex flex-col items-center justify-center w-full py-4 border-2 border-dashed border-slate-200 rounded-xl cursor-pointer hover:border-primary/50 hover:bg-primary/5 transition text-slate-400 gap-1">
                    <i class="fa-solid fa-images text-xl"></i>
                    <span class="text-xs">Haz clic para seleccionar fotos</span>
                </label>
                <input type="file" name="fotos[]" id="modalInputFotos" multiple
                       accept="image/jpeg,image/png,image/gif,image/webp"
                       class="sr-only" onchange="previsualizarFotosEncuesta(this, 'previewFotosModal', 'gridFotosModal')">
                <div id="previewFotosModal" class="hidden mt-2">
                    <div id="gridFotosModal" class="grid grid-cols-4 gap-2"></div>
                    <button type="button" onclick="limpiarArchivosEncuesta('modalInputFotos', 'previewFotosModal', 'gridFotosModal')"
                            class="text-xs text-red-500 hover:underline mt-1.5">Quitar fotos</button>
                </div>
            </div>

            <!-- Documentos adjuntos (opcional) -->
            <div>
                <p class="text-xs text-slate-500 font-medium mb-1.5">
                    Documentos <span class="text-slate-400 font-normal">(opcional · PDF, Word, Excel · hasta 5 de 10 MB)</span>
                </p>
                <label for="modalInputDocs"
                       class="flex items-center justify-center gap-2 w-full py-2.5 border-2 border-dashed border-slate-200 rounded-xl cursor-pointer hover:border-primary/50 hover:bg-primary/5 transition text-slate-400">
                    <i class="fa-solid fa-paperclip"></i>
                    <span class="text-xs">Adjuntar documentos</span>
                </label>
                <input type="file" name="documentos[]" id="modalInputDocs" multiple
                       accept=".pdf,.doc,.docx,.xls,.xlsx"
                       class="sr-only" onchange="listarDocsEncuesta(this, 'previewDocsModal', 'listaDocsModal')">
                <div id="previewDocsModal" class="hidden mt-2">
                    <ul id="listaDocsModal" class="space-y-1"></ul>
                    <button type="button" onclick="limpiarArchivosEncuesta('modalInputDocs', 'previewDocsModal', 'listaDocsModal')"
                            class="text-xs text-red-500 hover:underline mt-1.5">Quitar documentos</button>
                </div>
            </div>

            <div class="flex gap-3 pt-2">
                <button type="button" onclick="cerrarModal()"
                        class="flex-1 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-sm py-2.5 rounded-xl transition">
                    Cancelar
                </button>
                <button type="submit"
                        class="flex-1 bg-primary hover:bg-blue-500 text-white font-semibold text-sm py-2.5 rounded-xl transition">
                    <i class="fa-solid fa-paper-plane mr-1"></i> Crear encuesta
                </button>
            </div>
        </form>
    </div>
</div>

<script>
/* ── Modal ── */
function cerrarModal() {
    document.getElementById('modalNuevaEncuesta')?.classList.add('hidden');
}
document.getElementById('modalNuevaEncuesta')?.addEventListener('click', function(e) {
    if (e.target === this) cerrarModal();
});

/* ── Destinatario modal ── */
function toggleModalTorre() {
    var dest  = document.getElementById('modalDest')?.value;
    var wrap  = document.getElementById('modalTorreWrap');
    var fecha = document.getElementById('modalFechaCols');
    if (dest === 'torre') {
        wrap?.classList.remove('hidden');
        fecha?.classList.add('col-span-full');
    } else {
        wrap?.classList.add('hidden');
    }
}

/* ── Destinatario edición ── */
// La fecha de publicación solo aplica (y solo es obligatoria) en «Programada».
function toggleFechaPublicacion() {
    const programada = document.getElementById('modalEstado')?.value === 'programada';
    const campo = document.getElementById('modalFechaInicio');
    document.getElementById('modalFechaInicioWrap')?.classList.toggle('hidden', !programada);
    if (campo) {
        campo.required = programada;
        if (!programada) campo.value = '';
    }
}
function toggleEditTorre() {
    var dest = document.getElementById('editDest')?.value;
    document.getElementById('editTorreWrap')?.classList.toggle('hidden', dest !== 'torre');
}

/* ── Opciones dinámicas modal ── */
function toggleOpciones() {
    var tipo = document.getElementById('modalTipo')?.value;
    document.getElementById('seccionOpciones')?.classList.toggle('hidden', tipo !== 'opcion_multiple');
}

function agregarOpcionModal() {
    var cont = document.getElementById('opcionesContainer');
    var n    = cont.children.length + 1;
    var div  = document.createElement('div');
    div.className = 'flex items-center gap-2';
    div.innerHTML =
        '<input type="text" name="opciones[]" placeholder="Opción ' + n + '" required ' +
        'aria-label="Opción ' + n + ' de la encuesta" ' +
        'class="flex-1 text-sm border border-slate-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/40">' +
        '<button type="button" onclick="quitarOpcion(this)" class="text-red-400 hover:text-red-600 p-1">' +
        '<i class="fa-solid fa-trash-can text-xs"></i></button>';
    cont.appendChild(div);
}

function quitarOpcion(btn) {
    var cont = document.getElementById('opcionesContainer');
    if (!cont) return;
    if (cont.children.length <= 1) return;
    btn.closest('div').remove();
}

/* ── Paginación tabla (10 por página) ── */
(function() {
    var rows  = Array.from(document.querySelectorAll('#tablaBody tr.enc-row'));
    var PER   = 10;
    var total = Math.ceil(rows.length / PER);
    if (total <= 1) return;
    var cur = 1;

    function render(page) {
        cur = page;
        rows.forEach(function(r, i) {
            r.style.display = (i >= (page-1)*PER && i < page*PER) ? '' : 'none';
        });
        setTxt('paginInfo',
            'Mostrando ' + ((page-1)*PER+1) + ' a ' + Math.min(page*PER, rows.length) +
            ' de ' + rows.length + ' encuestas');
        buildNav();
    }

    function buildNav() {
        var nav = document.getElementById('paginNav');
        if (!nav) return;
        nav.innerHTML = '';
        for (var i = 1; i <= total; i++) {
            var btn = document.createElement('button');
            btn.textContent = i;
            btn.className = 'w-7 h-7 rounded-lg text-xs font-medium transition ' +
                (i === cur ? 'bg-primary text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200');
            btn.dataset.p = i;
            btn.addEventListener('click', function() { render(+this.dataset.p); });
            nav.appendChild(btn);
        }
    }

    render(1);
}());

/* ── CSV ── */
function descargarCSV() {
    var rows  = Array.from(document.querySelectorAll('#tablaBody tr.enc-row'));
    var lines = [['Código','Título','Estado','Cierre','Votos','Tipo']];
    rows.forEach(function(r) {
        var cells = Array.from(r.querySelectorAll('td')).map(function(td) {
            return '"' + td.innerText.replaceAll('"','""').replaceAll('\n',' ').trim() + '"';
        });
        if (cells.length) lines.push(cells);
    });
    var csv  = lines.map(function(l) { return l.join(','); }).join('\n');
    var blob = new Blob(["﻿" + csv], { type: 'text/csv;charset=utf-8;' });
    var url  = URL.createObjectURL(blob);
    var a    = document.createElement('a');
    a.href   = url;
    a.download = 'encuestas_' + new Date().toISOString().slice(0,10) + '.csv';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}
/* ── Previsualización de archivos adjuntos ── */
function previsualizarFotosEncuesta(input, previewId, gridId) {
    var grid = document.getElementById(gridId);
    if (!grid) return;
    grid.innerHTML = '';
    var fotos = Array.from(input.files || []);
    fotos.forEach(function(file) {
        var img = document.createElement('img');
        img.className = 'w-full h-16 object-cover rounded-lg bg-slate-100 border border-slate-200';
        img.alt = file.name;
        var reader = new FileReader();
        reader.onload = function(e) { img.src = e.target.result; };
        reader.readAsDataURL(file);
        grid.appendChild(img);
    });
    document.getElementById(previewId)?.classList.toggle('hidden', fotos.length === 0);
}

function listarDocsEncuesta(input, previewId, listaId) {
    var lista = document.getElementById(listaId);
    if (!lista) return;
    lista.innerHTML = '';
    var docs = Array.from(input.files || []);
    docs.forEach(function(file) {
        var li = document.createElement('li');
        li.className = 'text-xs text-slate-600 flex items-center justify-between bg-slate-50 px-2.5 py-1.5 rounded-lg border border-slate-200';
        li.innerHTML = '<span class="truncate max-w-[200px]"><i class="fa-solid fa-file mr-1 text-slate-400"></i> ' + file.name + '</span>' +
                       '<span class="text-slate-400 text-[11px]">' + (file.size / 1024 / 1024).toFixed(1) + ' MB</span>';
        lista.appendChild(li);
    });
    document.getElementById(previewId)?.classList.toggle('hidden', docs.length === 0);
}

function limpiarArchivosEncuesta(inputId, previewId, contId) {
    var input = document.getElementById(inputId);
    if (input) input.value = '';
    var cont = document.getElementById(contId);
    if (cont) cont.innerHTML = '';
    document.getElementById(previewId)?.classList.add('hidden');
}
</script>

</div><!-- cierre ml-64 sidebar -->
</body>
</html>
