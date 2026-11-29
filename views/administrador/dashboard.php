<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/UsuarioModel.php';
require_once __DIR__ . '/../../models/DetalleApartamentoModel.php';
require_once __DIR__ . '/../../models/LlamadoAtencionModel.php';
require_once __DIR__ . '/../../models/EncuestaModel.php';
require_once __DIR__ . '/../../models/ReservaModel.php';

Auth::requerir('administrador');

$rolLabel = ucfirst(Auth::rolActual()); // "Administrador" o "Ingeniero" (solo lo ve el propio usuario)

$um        = new UsuarioModel();
$dm        = new DetalleApartamentoModel();
$lm        = new LlamadoAtencionModel();
$em        = new EncuestaModel();
$rm        = new ReservaModel();

$usuarios  = $um->getTodos();
$mapaData  = $dm->getMapaTorres();
$llamados  = $lm->getTodos(true);
$encuestas = $em->getTodas(['estado' => 'activa']);
$reservas  = $rm->getTodasReservas();

$usuariosActivos = count(array_filter($usuarios, fn($u) => (int)($u['activo'] ?? 1) === 1));
$aptosOcupados   = count(array_filter($mapaData, fn($a) => !empty($a['titular_id'])));
$reservasActivas = count(array_filter(
    $reservas,
    fn($r) => $r['estado'] === 'confirmada' && $r['fecha_reserva'] >= date('Y-m-d')
));

// Agrupar apartamentos por torre para el mapa
$torres = [];
foreach ($mapaData as $row) {
    $tid = $row['torre_id'];
    if (!isset($torres[$tid])) {
        $torres[$tid] = ['nombre' => $row['torre'], 'apartamentos' => []];
    }
    $torres[$tid]['apartamentos'][] = $row;
}

$pageTitle = 'Panel Administrador – Habbit';

// Logo del conjunto — misma detección que usan los demás roles vía el partial
// views/layouts/_logo_conjunto.php. Aquí no se usa ese partial porque este
// encabezado añade el botón de cámara para cambiarlo.
$logoUrl = habbit_logo_conjunto();
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">

    <?php include_once __DIR__ . '/../layouts/_alert.php'; ?>

    <?php
    // El cron diario publica las encuestas programadas y hace la limpieza automática:
    // si lleva más de 36 h sin correr (o nunca corrió), se avisa aquí.
    $cronUltimo = habbit_cron_ultima_ejecucion();
    if (!$cronUltimo || time() - $cronUltimo['fecha'] > 36 * 3600): ?>
    <div class="mb-5 bg-amber-50 border border-amber-200 text-amber-800 rounded-xl px-4 py-3 flex items-start gap-2 text-sm">
        <i class="fa-solid fa-clock-rotate-left mt-0.5"></i>
        <p>
            <b>Las tareas automáticas diarias no se están ejecutando.</b>
            <?= $cronUltimo
                ? 'La última vez fue el ' . date('d/m/Y \a \l\a\s g:i a', $cronUltimo['fecha']) . '.'
                : 'Todavía no se han ejecutado nunca.' ?>
            Mientras tanto no se publican las encuestas programadas ni se borra la información antigua.
            Hay que programar el cron diario en el hosting.
        </p>
    </div>
    <?php endif; ?>

    <!-- ── Encabezado ── -->
    <div class="flex items-start justify-between mb-6 gap-4">
        <div>
            <h1 class="text-2xl font-bold text-dark">Panel de Administración</h1>
            <p class="text-sm font-medium text-primary">Rol: <?= htmlspecialchars($rolLabel) ?></p>
        </div>

        <!-- Logo del conjunto -->
        <div class="flex-shrink-0">
            <div class="flex items-center gap-3 mb-1">
                <?php if ($logoUrl): ?>
                <img src="<?= htmlspecialchars($logoUrl) ?>" alt="Logo conjunto"
                     class="h-24 max-w-[220px] object-contain">
                <?php else: ?>
                <div class="w-12 h-12 rounded-xl bg-primary/10 flex items-center justify-center">
                    <i class="fa-solid fa-building text-primary text-xl"></i>
                </div>
                <?php endif; ?>
                <button onclick="toggleModal('modalLogo')"
                        title="Cambiar logo"
                        class="w-7 h-7 rounded-full bg-slate-100 hover:bg-slate-200 flex items-center justify-center transition">
                    <i class="fa-solid fa-camera text-slate-500 text-xs"></i>
                </button>
            </div>
            <div class="flex items-center gap-2">
                <p class="text-sm font-semibold text-dark"><?= htmlspecialchars(habbit_nombre_conjunto()) ?></p>
                <button onclick="toggleModal('modalLogo')"
                        title="Editar nombre del conjunto"
                        class="w-6 h-6 rounded-full bg-slate-100 hover:bg-slate-200 flex items-center justify-center transition">
                    <i class="fa-solid fa-pen text-slate-500 text-[10px]"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- ── Saludo ── -->
    <div class="mb-8">
        <h2 class="text-xl font-bold text-dark">Hola, <?= htmlspecialchars($_SESSION['usuario_nombre']) ?> 👋</h2>
        <p class="text-slate-500 text-sm">Aquí encontrarás un resumen de tu panel de control como <?= htmlspecialchars($rolLabel) ?></p>
    </div>

    <!-- ── KPI Cards ── -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5 mb-8">

        <!-- Usuarios -->
        <a href="usuarios.php" class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6 flex flex-col hover:shadow-md transition">
            <div class="flex items-center gap-3 mb-5">
                <div class="w-11 h-11 rounded-full bg-indigo-50 flex items-center justify-center flex-shrink-0">
                    <i class="fa-solid fa-users text-indigo-500 text-lg"></i>
                </div>
                <div>
                    <p class="font-bold text-dark text-sm leading-tight">Usuarios</p>
                    <p class="text-xs text-slate-400">Miembros registrados</p>
                </div>
            </div>
            <div class="flex-1">
                <p class="text-4xl font-black text-dark leading-none mb-1"><?= $usuariosActivos ?></p>
                <p class="text-base font-semibold text-slate-500 mb-5">Usuarios activos</p>
            </div>
            <span class="text-sm text-primary font-medium flex items-center gap-1.5 mt-auto">
                Ver todos los usuarios <i class="fa-solid fa-arrow-right text-xs"></i>
            </span>
        </a>

        <!-- Apartamentos -->
        <a href="apartamentos.php" class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6 flex flex-col hover:shadow-md transition">
            <div class="flex items-center gap-3 mb-5">
                <div class="w-11 h-11 rounded-full bg-primary/10 flex items-center justify-center flex-shrink-0">
                    <i class="fa-solid fa-building text-primary text-lg"></i>
                </div>
                <div>
                    <p class="font-bold text-dark text-sm leading-tight">Apartamentos</p>
                    <p class="text-xs text-slate-400">Unidades del conjunto</p>
                </div>
            </div>
            <div class="flex-1">
                <p class="text-4xl font-black text-dark leading-none mb-1"><?= $aptosOcupados ?></p>
                <p class="text-base font-semibold text-slate-500 mb-5">de <?= count($mapaData) ?> ocupados</p>
            </div>
            <span class="text-sm text-primary font-medium flex items-center gap-1.5 mt-auto">
                Gestionar apartamentos <i class="fa-solid fa-arrow-right text-xs"></i>
            </span>
        </a>

        <!-- Llamados de atención -->
        <a href="llamados.php" class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6 flex flex-col hover:shadow-md transition">
            <div class="flex items-center gap-3 mb-5">
                <div class="w-11 h-11 rounded-full bg-danger/10 flex items-center justify-center flex-shrink-0">
                    <i class="fa-solid fa-triangle-exclamation text-danger text-lg"></i>
                </div>
                <div>
                    <p class="font-bold text-dark text-sm leading-tight">Llamados de atención</p>
                    <p class="text-xs text-slate-400">Vigentes</p>
                </div>
            </div>
            <div class="flex-1">
                <p class="text-4xl font-black text-dark leading-none mb-1"><?= count($llamados) ?></p>
                <p class="text-base font-semibold text-slate-500 mb-5">Llamados activos</p>
            </div>
            <span class="text-sm text-primary font-medium flex items-center gap-1.5 mt-auto">
                Ver llamados <i class="fa-solid fa-arrow-right text-xs"></i>
            </span>
        </a>

        <!-- Reservas -->
        <a href="reservas.php" class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6 flex flex-col hover:shadow-md transition">
            <div class="flex items-center gap-3 mb-5">
                <div class="w-11 h-11 rounded-full bg-success/10 flex items-center justify-center flex-shrink-0">
                    <i class="fa-solid fa-calendar-check text-success text-lg"></i>
                </div>
                <div>
                    <p class="font-bold text-dark text-sm leading-tight">Reservas</p>
                    <p class="text-xs text-slate-400">Espacios comunes</p>
                </div>
            </div>
            <div class="flex-1">
                <p class="text-4xl font-black text-dark leading-none mb-1"><?= $reservasActivas ?></p>
                <p class="text-base font-semibold text-slate-500 mb-5">Reservas próximas</p>
            </div>
            <span class="text-sm text-primary font-medium flex items-center gap-1.5 mt-auto">
                Gestionar reservas <i class="fa-solid fa-arrow-right text-xs"></i>
            </span>
        </a>
    </div>

    <!-- ── Accesos rápidos ── -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <button onclick="toggleModal('modalMapaTorres')"
                class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5 flex items-center justify-between hover:border-primary/40 hover:shadow-md transition text-left w-full group">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-primary/10 flex items-center justify-center group-hover:bg-primary/20 transition">
                    <i class="fa-solid fa-building text-primary"></i>
                </div>
                <div>
                    <p class="font-bold text-dark text-sm">Mapa de Torres</p>
                    <p class="text-xs text-slate-400">Estado de apartamentos</p>
                </div>
            </div>
            <span class="bg-primary/10 text-primary text-sm font-bold px-3 py-1.5 rounded-full">
                <?= count($mapaData) ?>
            </span>
        </button>

        <a href="encuestas.php"
           class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5 flex items-center justify-between hover:border-primary/40 hover:shadow-md transition text-left w-full group">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-primary/10 flex items-center justify-center group-hover:bg-primary/20 transition">
                    <i class="fa-solid fa-square-poll-vertical text-primary"></i>
                </div>
                <div>
                    <p class="font-bold text-dark text-sm">Encuestas</p>
                    <p class="text-xs text-slate-400">Consulta la opinión de los titulares</p>
                </div>
            </div>
            <span class="bg-primary/10 text-primary text-sm font-bold px-3 py-1.5 rounded-full">
                <?= count($encuestas) ?>
            </span>
        </a>
    </div>
</main>

<!-- Modal identidad del conjunto -->
<div id="modalLogo" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm p-6 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">Identidad del conjunto</h3>
            <button onclick="toggleModal('modalLogo')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>

        <!-- Nombre del conjunto -->
        <form method="POST" action="<?= BASE_URL ?>routes/admin.php" class="space-y-3 mb-5">
            <input type="hidden" name="action" value="actualizar_nombre_conjunto">
            <?= Auth::campoCsrf() ?>
            <div>
                <label for="input-nombre-conjunto" class="block text-xs font-medium text-slate-600 mb-1.5">
                    Nombre del conjunto
                </label>
                <input type="text" id="input-nombre-conjunto" name="nombre_conjunto" required maxlength="120"
                       value="<?= htmlspecialchars(habbit_nombre_conjunto()) ?>"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <p class="text-[11px] text-slate-400 mt-1.5">Se muestra en el inicio de todos los roles y en los correos.</p>
            </div>
            <button type="submit"
                    class="w-full py-2.5 rounded-xl bg-primary hover:bg-blue-500 text-white font-semibold text-sm transition">
                <i class="fa-solid fa-floppy-disk mr-2"></i>Guardar nombre
            </button>
        </form>

        <hr class="border-slate-100 mb-4">
        <p class="text-xs font-semibold text-slate-500 mb-3">Logo</p>
        <?php if ($logoUrl): ?>
        <div class="flex justify-center mb-4">
            <img src="<?= htmlspecialchars($logoUrl) ?>" alt="Logo actual" class="h-28 object-contain">
        </div>
        <?php endif; ?>
        <form method="POST" action="<?= BASE_URL ?>routes/admin.php" enctype="multipart/form-data" class="space-y-4">
            <input type="hidden" name="action" value="subir_logo">
            <?= Auth::campoCsrf() ?>
            <div>
                <label for="input-logo" class="block text-xs font-medium text-slate-600 mb-1.5">
                    Imagen (PNG, JPG, WEBP o SVG · máx. 2 MB)
                </label>
                <input type="file" id="input-logo" name="logo" accept="image/png,image/jpeg,image/webp,image/svg+xml" required
                       class="w-full text-sm text-slate-500 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-sm file:font-medium file:bg-primary/10 file:text-primary hover:file:bg-primary/20 transition">
            </div>
            <button type="submit"
                    class="w-full py-2.5 rounded-xl bg-primary hover:bg-blue-500 text-white font-semibold text-sm transition">
                <i class="fa-solid fa-upload mr-2"></i>Subir logo
            </button>
        </form>
    </div>
</div>

<!-- Modal Mapa de Torres -->
<div id="modalMapaTorres" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-3xl p-6 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">
                <i class="fa-solid fa-building text-primary mr-2"></i>Mapa de Torres
                <span class="ml-2 bg-primary/10 text-primary text-sm font-bold px-2.5 py-1 rounded-full"><?= count($mapaData) ?></span>
            </h3>
            <button onclick="toggleModal('modalMapaTorres')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>

        <?php if (empty($torres)): ?>
        <div class="text-center py-10 text-slate-400">
            <i class="fa-solid fa-building text-3xl mb-2 block"></i>
            <p class="text-sm">No hay torres ni apartamentos registrados.</p>
            <a href="apartamentos.php" class="text-primary text-xs hover:underline mt-1 inline-block">Ir a Apartamentos →</a>
        </div>
        <?php else: ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
            <?php foreach ($torres as $torre): ?>
            <div>
                <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">
                    <i class="fa-solid fa-building-columns mr-1"></i>
                    <?= htmlspecialchars($torre['nombre']) ?>
                    <span class="font-normal normal-case text-slate-400">(<?= count($torre['apartamentos']) ?> aptos)</span>
                </p>
                <div class="grid grid-cols-4 gap-1.5">
                    <?php foreach ($torre['apartamentos'] as $apto):
                        $color = !empty($apto['titular_id']) ? 'bg-primary/70' : 'bg-slate-300';
                    ?>
                    <button type="button" onclick="abrirDetalleApto(<?= $apto['apartamento_id'] ?>)"
                            class="h-9 w-full rounded-lg <?= $color ?> flex items-center justify-center cursor-pointer transition-transform hover:scale-110 hover:brightness-110"
                            title="Apto <?= htmlspecialchars($apto['numero']) ?>">
                        <span class="text-[10px] font-bold text-white drop-shadow-sm leading-none">
                            <?= htmlspecialchars($apto['numero']) ?>
                        </span>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="flex flex-wrap items-center gap-4 mt-5 pt-4 border-t border-slate-100 text-xs text-slate-500">
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-primary/70 inline-block"></span> Ocupado</span>
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-slate-300 inline-block"></span> Vacío</span>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal detalle apartamento (se abre encima del mapa) -->
<div id="modalDetalleApto" class="fixed inset-0 bg-black/40 z-[60] hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-y-auto">
        <!-- Cabecera sticky -->
        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 sticky top-0 bg-white rounded-t-2xl z-10">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-primary/10 flex items-center justify-center">
                    <i class="fa-solid fa-door-open text-primary text-sm"></i>
                </div>
                <div>
                    <h4 class="font-bold text-dark leading-none" id="da-titulo">Apartamento</h4>
                    <span id="da-estado-badge" class="text-[10px] font-semibold px-2 py-0.5 rounded-full mt-0.5 inline-block"></span>
                </div>
            </div>
            <button onclick="document.getElementById('modalDetalleApto').classList.add('hidden')"
                    class="text-slate-400 hover:text-slate-600 p-1">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>

        <div class="px-6 py-5 space-y-5">
            <!-- Titular -->
            <div>
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                    <i class="fa-solid fa-user text-slate-300"></i> Titular y vehículos
                </p>
                <div id="da-titular"></div>
            </div>
            <!-- Residentes -->
            <div>
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                    <i class="fa-solid fa-users text-slate-300"></i> Residentes del hogar
                    <span id="da-res-count" class="bg-slate-100 text-slate-500 text-[10px] font-bold px-1.5 py-0.5 rounded-full"></span>
                </p>
                <div id="da-residentes"></div>
            </div>
        </div>
    </div>
</div>

<script>
const estadoInfo = {
    ocupado: { texto: 'Ocupado', clase: 'bg-green-100 text-green-700' },
    vacio:   { texto: 'Vacío',   clase: 'bg-slate-100 text-slate-500' },
};
async function abrirDetalleApto(id) {
    const d = await cargarDetalleApto(id);   // assets/js/common.js
    if (!d) return;

    setTxt('da-titulo', d.torre + ' – Apto ' + d.numero);
    const ei    = estadoInfo[d.estado] ?? estadoInfo.vacio;
    const badge = document.getElementById('da-estado-badge');
    if (badge) {
        badge.textContent = ei.texto;
        badge.className   = 'text-[10px] font-semibold px-2 py-0.5 rounded-full mt-0.5 inline-block ' + ei.clase;
    }

    // Titular (incluye sus vehículos) y residentes: los bloques los arma assets/js/common.js
    document.getElementById('da-titular').innerHTML = htmlTitularApto(d.titular);

    const resEl  = document.getElementById('da-residentes');
    const resCnt = document.getElementById('da-res-count');
    resCnt.textContent = d.residentes.length || '';
    resEl.innerHTML = htmlResidentesHogar(d.residentes, !!d.titular);

    document.getElementById('modalDetalleApto')?.classList.remove('hidden');
}

['modalMapaTorres'].forEach(id => {
    document.getElementById(id)?.addEventListener('click', e => {
        if (e.target === document.getElementById(id)) toggleModal(id);
    });
});
document.getElementById('modalDetalleApto')?.addEventListener('click', e => {
    if (e.target === document.getElementById('modalDetalleApto'))
        document.getElementById('modalDetalleApto')?.classList.add('hidden');
});
</script>

</div></body></html>
