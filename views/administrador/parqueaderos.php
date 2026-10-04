<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/ParqueaderoModel.php';

Auth::requerir(['administrador', 'celador']);
$esCelador = $_SESSION['usuario_rol'] === 'celador';

$pm             = new ParqueaderoModel();
$zonas          = $pm->getZonasConParqueaderos();
$stats          = $pm->getEstadisticas();
$resumenTit     = $pm->getResumenTitulares();
$titularesCarro = $pm->getTitularesParaAsignar('carro');
$titularesMoto  = $pm->getTitularesParaAsignar('moto');
$resultado      = $_SESSION['sorteo_resultado'] ?? null;
unset($_SESSION['sorteo_resultado']);

// Construir JSON de datos para JS
$zonasJS = [];
foreach ($zonas as $z) {
    $zonasJS[$z['id']] = [
        'nombre' => $z['nombre'],
        'tipo'   => $z['tipo'],
        'spots'  => array_map(fn($p) => [
            'id'             => $p['id'],
            'numero'         => $p['numero'],
            'asignacion_id'  => $p['asignacion_id'],
            'fecha_inicio'   => $p['fecha_inicio'] ?? null,
            'tipo_asignacion'=> $p['tipo_asignacion'],
            'titular_id'     => $p['titular_id'],
            'nombre'         => $p['nombre'],
            'apellido'       => $p['apellido'],
            'email'          => $p['email'] ?? '',
            'telefono'       => $p['telefono'] ?? '',
            'documento'      => $p['documento_identidad'] ?? '',
            'tipo_vehiculo'  => $p['tipo_vehiculo'] ?? 'ninguno',
            'placa'          => $p['placa_vehiculo'] ?? null,
        ], $z['parqueaderos']),
    ];
}

$pageTitle = 'Parqueaderos – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-4 sm:p-6 min-h-screen">

    <!-- Cabecera -->
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Parqueaderos</h1>
            <p class="text-slate-500">Gestión de zonas, asignaciones y sorteo.</p>
        </div>
        <?php if (!$esCelador): ?>
        <div class="flex flex-wrap gap-2">
            <a href="<?= BASE_URL ?>routes/parqueaderos.php?action=reporte" target="_blank"
               class="bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 px-4 py-2.5 rounded-xl text-sm font-medium transition flex items-center gap-2">
                <i class="fa-solid fa-file-lines"></i> Reporte
            </a>

            <form method="POST" action="<?= BASE_URL ?>routes/parqueaderos.php"
                  onsubmit="return confirm('¿Ejecutar el SORTEO TOTAL de carros y motos? Se liberarán TODAS las asignaciones actuales de ambos tipos y se sortearán desde cero. Se publicará una única noticia con el resultado.')">
                <input type="hidden" name="action" value="sortear_total">
                <?= Auth::campoCsrf() ?>
                <button type="submit"
                        class="bg-slate-700 hover:bg-dark text-white px-4 py-2.5 rounded-xl text-sm font-medium transition flex items-center gap-2">
                    <i class="fa-solid fa-dice"></i> Sorteo total
                </button>
            </form>

            <button onclick="toggleModal('modalNuevaZona')"
                    class="bg-primary hover:bg-blue-500 text-white px-4 py-2.5 rounded-xl text-sm font-medium transition shadow-lg shadow-primary/30 flex items-center gap-2">
                <i class="fa-solid fa-square-parking"></i> Nueva zona
            </button>
        </div>
        <?php endif; ?>
    </div>

    <!-- Alertas -->
    <?php foreach (['success' => 'green', 'error' => 'red'] as $key => $color): ?>
    <?php if (!empty($_SESSION[$key])): ?>
    <div class="bg-<?= $color ?>-50 border border-<?= $color ?>-200 text-<?= $color ?>-700 rounded-xl px-4 py-3 mb-5 flex items-center gap-2">
        <i class="fa-solid fa-<?= $color === 'green' ? 'circle-check' : 'circle-exclamation' ?>"></i>
        <?= htmlspecialchars($_SESSION[$key]); unset($_SESSION[$key]); ?>
    </div>
    <?php endif; ?>
    <?php endforeach; ?>

    <!-- Resultado sorteo -->
    <?php if ($resultado): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5 mb-6">
        <h2 class="font-bold text-dark mb-3 flex items-center gap-2">
            <i class="fa-solid fa-dice text-primary"></i>
            Resultado sorteo — <?= match ($resultado['tipo']) {
                'carro' => 'Carros',
                'moto'  => 'Motos',
                default => 'Carros y Motos',   // sorteo total
            } ?>
        </h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <?php if (!empty($resultado['asignados'])): ?>
            <div>
                <p class="text-xs font-semibold text-green-600 uppercase tracking-wide mb-2">
                    <i class="fa-solid fa-circle-check mr-1"></i> Asignados (<?= count($resultado['asignados']) ?>)
                </p>
                <div class="space-y-1 max-h-48 overflow-y-auto">
                    <?php foreach ($resultado['asignados'] as $a): ?>
                    <div class="bg-green-50 rounded-lg px-3 py-1.5 text-xs">
                        <span class="font-medium text-dark"><?= htmlspecialchars($a['titular']) ?></span>
                        <span class="text-slate-400 ml-1">→ <?= htmlspecialchars($a['puesto']) ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            <?php if (!empty($resultado['sin_espacio'])): ?>
            <div>
                <p class="text-xs font-semibold text-red-600 uppercase tracking-wide mb-2">
                    <i class="fa-solid fa-circle-xmark mr-1"></i> Sin espacio (<?= count($resultado['sin_espacio']) ?>)
                </p>
                <div class="space-y-1 max-h-48 overflow-y-auto">
                    <?php foreach ($resultado['sin_espacio'] as $s): ?>
                    <div class="bg-red-50 rounded-lg px-3 py-1.5 text-xs text-red-700"><?= htmlspecialchars($s) ?></div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            <?php if (empty($resultado['asignados']) && empty($resultado['sin_espacio'])): ?>
            <p class="text-slate-400 text-sm col-span-2">No había titulares elegibles sin puesto asignado.</p>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- KPIs -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
        <?php
        $kpis = [
            ['label' => 'Total carros',  'val' => $stats['carro']['total'],    'icon' => 'fa-car',          'color' => 'text-blue-600',  'bg' => 'bg-blue-50'],
            ['label' => 'Libres carros', 'val' => $stats['carro']['libres'],   'icon' => 'fa-door-open',    'color' => 'text-green-600', 'bg' => 'bg-green-50'],
            ['label' => 'Total motos',   'val' => $stats['moto']['total'],     'icon' => 'fa-motorcycle',   'color' => 'text-indigo-600','bg' => 'bg-indigo-50'],
            ['label' => 'Libres motos',  'val' => $stats['moto']['libres'],    'icon' => 'fa-door-open',    'color' => 'text-teal-600',  'bg' => 'bg-teal-50'],
        ];
        foreach ($kpis as $k):
        ?>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-4 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl <?= $k['bg'] ?> flex items-center justify-center flex-shrink-0">
                <i class="fa-solid <?= $k['icon'] ?> <?= $k['color'] ?>"></i>
            </div>
            <div>
                <p class="text-2xl font-black text-dark leading-none"><?= $k['val'] ?></p>
                <p class="text-xs text-slate-400 mt-0.5"><?= $k['label'] ?></p>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Resumen de titulares con vehículo -->
    <?php
    $conVehiculoConSpot = $resumenTit['con_vehiculo'] - $resumenTit['con_vehiculo_sin_spot'];
    $pctCubiertos = $resumenTit['con_vehiculo'] > 0
        ? round($conVehiculoConSpot / $resumenTit['con_vehiculo'] * 100) : 0;
    ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5 mb-6">
        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-4 flex items-center gap-1.5">
            <i class="fa-solid fa-car text-slate-300"></i> Usuarios con vehículo
        </p>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">

            <!-- Total con vehículo -->
            <div class="flex items-center gap-4 bg-slate-50 rounded-xl p-4">
                <div class="w-12 h-12 rounded-xl bg-indigo-50 flex items-center justify-center flex-shrink-0">
                    <i class="fa-solid fa-car text-indigo-500 text-lg"></i>
                </div>
                <div>
                    <p class="text-3xl font-black text-dark leading-none"><?= $resumenTit['con_vehiculo'] ?></p>
                    <p class="text-xs text-slate-400 mt-1">Total con vehículo</p>
                    <p class="text-[10px] text-slate-300">de <?= $resumenTit['total'] ?> titulares</p>
                </div>
            </div>

            <!-- Con parqueadero asignado -->
            <div class="flex items-center gap-4 bg-green-50 rounded-xl p-4 border border-green-100">
                <div class="w-12 h-12 rounded-xl bg-green-100 flex items-center justify-center flex-shrink-0">
                    <i class="fa-solid fa-square-parking text-green-600 text-lg"></i>
                </div>
                <div>
                    <p class="text-3xl font-black text-green-600 leading-none"><?= $conVehiculoConSpot ?></p>
                    <p class="text-xs text-green-700 mt-1 font-medium">Con parqueadero asignado</p>
                    <p class="text-[10px] text-green-400">tienen vehículo y puesto</p>
                </div>
            </div>

            <!-- Sin parqueadero asignado -->
            <div class="flex items-center gap-4 <?= $resumenTit['con_vehiculo_sin_spot'] > 0 ? 'bg-amber-50 border border-amber-100' : 'bg-slate-50' ?> rounded-xl p-4">
                <div class="w-12 h-12 rounded-xl <?= $resumenTit['con_vehiculo_sin_spot'] > 0 ? 'bg-amber-100' : 'bg-slate-100' ?> flex items-center justify-center flex-shrink-0">
                    <i class="fa-solid fa-circle-xmark <?= $resumenTit['con_vehiculo_sin_spot'] > 0 ? 'text-amber-500' : 'text-slate-300' ?> text-lg"></i>
                </div>
                <div>
                    <p class="text-3xl font-black <?= $resumenTit['con_vehiculo_sin_spot'] > 0 ? 'text-amber-500' : 'text-slate-300' ?> leading-none">
                        <?= $resumenTit['con_vehiculo_sin_spot'] ?>
                    </p>
                    <p class="text-xs <?= $resumenTit['con_vehiculo_sin_spot'] > 0 ? 'text-amber-700 font-medium' : 'text-slate-400' ?> mt-1">
                        Sin parqueadero asignado
                    </p>
                    <p class="text-[10px] <?= $resumenTit['con_vehiculo_sin_spot'] > 0 ? 'text-amber-400' : 'text-slate-300' ?>">
                        <?= $resumenTit['con_vehiculo_sin_spot'] > 0 ? 'pendientes de asignar' : 'todos cubiertos ✓' ?>
                    </p>
                </div>
            </div>
        </div>

    </div>

    <?php if ($esCelador): ?>
    <!-- Buscador celador -->
    <div class="mb-6 relative">
        <div class="relative">
            <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
            <label for="buscadorParqueaderos" class="sr-only">Buscar por placa o número de parqueadero</label>
            <input type="text" id="buscadorParqueaderos"
                   placeholder="Buscar por placa o número de parqueadero..."
                   autocomplete="off"
                   aria-label="Buscar por placa o número de parqueadero"
                   class="w-full pl-10 pr-4 py-3 border border-slate-200 rounded-2xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 bg-white shadow-sm">
        </div>
        <div id="buscadorParqResultados"
             class="hidden absolute left-0 right-0 mt-2 bg-white rounded-2xl shadow-xl border border-slate-100 z-30 max-h-80 overflow-y-auto"></div>
    </div>
    <?php endif; ?>

    <!-- Panel de sorteo -->
    <?php if (!$esCelador): ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
        <?php foreach (['carro' => ['label'=>'Carros','icon'=>'fa-car','color'=>'blue'], 'moto' => ['label'=>'Motos','icon'=>'fa-motorcycle','color'=>'indigo']] as $tipo => $cfg):
            $s = $stats[$tipo];
            $bloqueado = !$s['necesita_sorteo'];
        ?>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
            <div class="flex items-center gap-2 mb-3">
                <i class="fa-solid <?= $cfg['icon'] ?> text-<?= $cfg['color'] ?>-500"></i>
                <h3 class="font-semibold text-dark text-sm"><?= $cfg['label'] ?></h3>
            </div>
            <div class="grid grid-cols-3 gap-2 text-center mb-4">
                <div class="bg-slate-50 rounded-xl p-2">
                    <p class="text-lg font-black text-dark"><?= $s['total'] ?></p>
                    <p class="text-[10px] text-slate-400">Total</p>
                </div>
                <div class="bg-<?= $cfg['color'] ?>-50 rounded-xl p-2">
                    <p class="text-lg font-black text-<?= $cfg['color'] ?>-600"><?= $s['titulares_vehiculo'] ?></p>
                    <p class="text-[10px] text-slate-400">Con vehículo</p>
                </div>
                <div class="<?= $s['libres'] > 0 ? 'bg-green-50' : 'bg-red-50' ?> rounded-xl p-2">
                    <p class="text-lg font-black <?= $s['libres'] > 0 ? 'text-green-600' : 'text-red-600' ?>"><?= $s['libres'] ?></p>
                    <p class="text-[10px] text-slate-400">Libres</p>
                </div>
            </div>
            <?php if ($bloqueado): ?>
            <button disabled
                    class="w-full py-2 rounded-xl bg-slate-100 text-slate-400 text-sm font-medium cursor-not-allowed flex items-center justify-center gap-2">
                <i class="fa-solid fa-lock text-xs"></i>
                Hay suficientes parqueaderos
            </button>
            <?php else: ?>
            <form method="POST" action="<?= BASE_URL ?>routes/parqueaderos.php"
                  onsubmit="return confirm('¿Ejecutar nuevo sorteo de <?= $cfg['label'] ?>? Se liberarán TODAS las asignaciones actuales y se realizará un sorteo desde cero.')">
                <input type="hidden" name="action" value="sortear">
                <input type="hidden" name="tipo"   value="<?= $tipo ?>">
                <?= Auth::campoCsrf() ?>
                <button type="submit"
                        class="w-full py-2 rounded-xl bg-<?= $cfg['color'] ?>-500 hover:bg-<?= $cfg['color'] ?>-600 text-white text-sm font-semibold transition flex items-center justify-center gap-2">
                    <i class="fa-solid fa-dice"></i> Sortear <?= $cfg['label'] ?>
                    <span class="text-xs font-normal opacity-80">(<?= $s['titulares_vehiculo'] - $s['ocupados'] ?> elegibles, <?= $s['libres'] ?> libres)</span>
                </button>
            </form>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Mapa de zonas -->
    <?php if (empty($zonas)): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-12 text-center">
        <i class="fa-solid fa-square-parking text-slate-200 text-6xl mb-4"></i>
        <p class="text-slate-500 font-medium">No hay zonas de parqueadero registradas.</p>
        <?php if (!$esCelador): ?>
        <button onclick="toggleModal('modalNuevaZona')" class="mt-4 text-primary hover:underline text-sm">
            Crear la primera zona →
        </button>
        <?php endif; ?>
    </div>
    <?php else: ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <?php foreach ($zonas as $z):
            $ocupados = count(array_filter($z['parqueaderos'], fn($p) => !empty($p['asignacion_id'])));
            $esCarro  = $z['tipo'] === 'carro';
        ?>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5 hover:shadow-md hover:border-primary/40 transition group cursor-pointer"
             role="button" tabindex="0"
             onclick="abrirZona(<?= $z['id'] ?>)"
             onkeydown="if(event.key==='Enter'||event.key===' ')abrirZona(<?= $z['id'] ?>)">
            <div class="flex items-center gap-3 mb-3">
                <div class="w-10 h-10 rounded-xl <?= $esCarro ? 'bg-blue-50' : 'bg-indigo-50' ?> flex items-center justify-center">
                    <i class="fa-solid <?= $esCarro ? 'fa-car text-blue-500' : 'fa-motorcycle text-indigo-500' ?>"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="font-bold text-dark truncate"><?= htmlspecialchars($z['nombre']) ?></p>
                    <p class="text-xs text-slate-400"><?= $esCarro ? 'Carros' : 'Motos' ?> · <?= $ocupados ?>/<?= count($z['parqueaderos']) ?> ocupados</p>
                </div>
                <div class="flex items-center gap-1.5 flex-shrink-0">
                    <?php if (!$esCelador): ?>
                    <button onclick="event.stopPropagation(); abrirEditarZona(<?= $z['id'] ?>, '<?= htmlspecialchars(addslashes($z['nombre'])) ?>', '<?= $z['tipo'] ?>', <?= count($z['parqueaderos']) ?>, <?= $ocupados ?>)"
                            class="p-1.5 rounded-lg text-slate-400 hover:text-primary hover:bg-primary/10 transition" title="Editar zona">
                        <i class="fa-solid fa-pen-to-square text-sm"></i>
                    </button>
                    <?php endif; ?>
                    <span class="bg-primary/10 text-primary text-sm font-bold px-3 py-1.5 rounded-full">
                        <?= count($z['parqueaderos']) ?>
                    </span>
                </div>
            </div>
            <!-- Mini-mapa rápido -->
            <div class="flex flex-wrap gap-1">
                <?php foreach (array_slice($z['parqueaderos'], 0, 12) as $p): ?>
                <div class="w-7 h-7 rounded-lg text-[9px] font-bold flex items-center justify-center
                            <?= $p['asignacion_id'] ? 'bg-primary/20 text-primary' : 'bg-slate-100 text-slate-400' ?>">
                    <?= htmlspecialchars($p['numero']) ?>
                </div>
                <?php endforeach; ?>
                <?php if (count($z['parqueaderos']) > 12): ?>
                <div class="w-7 h-7 rounded-lg bg-slate-50 text-slate-400 text-[9px] font-bold flex items-center justify-center">
                    +<?= count($z['parqueaderos']) - 12 ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</main>

<?php if (!$esCelador): ?>
<!-- ─── Modal Nueva Zona ──────────────────────────────────────────── -->
<div id="modalNuevaZona" class="modal-back fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark">Nueva zona de parqueadero</h3>
            <button onclick="toggleModal('modalNuevaZona')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form method="POST" action="<?= BASE_URL ?>routes/parqueaderos.php" class="space-y-4">
            <input type="hidden" name="action" value="crear_zona">
            <?= Auth::campoCsrf() ?>
            <div>
                <label for="zonaFormNombre" class="block text-sm font-medium text-slate-700 mb-1.5">Nombre de la zona *</label>
                <input type="text" id="zonaFormNombre" name="nombre" required placeholder="Ej: Zona A, Sótano 1"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <div>
                <p class="block text-sm font-medium text-slate-700 mb-1.5">Tipo *</p>
                <div class="grid grid-cols-2 gap-3">
                    <label class="flex items-center gap-2 border border-slate-200 rounded-xl px-4 py-3 cursor-pointer hover:border-blue-400 has-[:checked]:border-blue-500 has-[:checked]:bg-blue-50">
                        <input type="radio" name="tipo" value="carro" required class="accent-blue-500">
                        <span class="text-sm font-medium"><i class="fa-solid fa-car text-blue-500 mr-1.5"></i>Carros</span>
                    </label>
                    <label class="flex items-center gap-2 border border-slate-200 rounded-xl px-4 py-3 cursor-pointer hover:border-indigo-400 has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-50">
                        <input type="radio" name="tipo" value="moto" required class="accent-indigo-500">
                        <span class="text-sm font-medium"><i class="fa-solid fa-motorcycle text-indigo-500 mr-1.5"></i>Motos</span>
                    </label>
                </div>
            </div>
            <div>
                <label for="cantZona" class="block text-sm font-medium text-slate-700 mb-1.5">Crear parqueaderos automáticamente</label>
                <input type="number" name="cantidad" min="0" max="100" value="0" id="cantZona" oninput="prevZona(this)"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <p class="text-xs text-slate-400 mt-1">Pon 0 para crear los parqueaderos manualmente.</p>
                <div id="prevZonaBox" class="bg-slate-50 rounded-xl p-3 text-xs text-slate-500 mt-2 hidden"></div>
            </div>
            <div class="flex gap-3">
                <button type="button" onclick="toggleModal('modalNuevaZona')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm">Cancelar</button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white text-sm font-semibold hover:bg-blue-500 transition">Crear</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- ─── Modal Editar Zona ─────────────────────────────────────────── -->
<div id="modalEditarZona" class="modal-back fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark">Editar zona de parqueadero</h3>
            <button onclick="toggleModal('modalEditarZona')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form method="POST" action="<?= BASE_URL ?>routes/parqueaderos.php" class="space-y-4">
            <input type="hidden" name="action"  value="editar_zona">
            <input type="hidden" name="zona_id" id="editZonaId">
            <?= Auth::campoCsrf() ?>
            <div>
                <label for="editZonaNombre" class="block text-sm font-medium text-slate-700 mb-1.5">Nombre de la zona *</label>
                <input type="text" id="editZonaNombre" name="nombre" required placeholder="Ej: Zona A, Sótano 1"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <div>
                <p class="block text-sm font-medium text-slate-700 mb-1.5">Tipo *</p>
                <div class="grid grid-cols-2 gap-3">
                    <label class="flex items-center gap-2 border border-slate-200 rounded-xl px-4 py-3 cursor-pointer hover:border-blue-400 has-[:checked]:border-blue-500 has-[:checked]:bg-blue-50">
                        <input type="radio" name="tipo" value="carro" id="editTipoCarro" class="accent-blue-500">
                        <span class="text-sm font-medium"><i class="fa-solid fa-car text-blue-500 mr-1.5"></i>Carros</span>
                    </label>
                    <label class="flex items-center gap-2 border border-slate-200 rounded-xl px-4 py-3 cursor-pointer hover:border-indigo-400 has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-50">
                        <input type="radio" name="tipo" value="moto" id="editTipoMoto" class="accent-indigo-500">
                        <span class="text-sm font-medium"><i class="fa-solid fa-motorcycle text-indigo-500 mr-1.5"></i>Motos</span>
                    </label>
                </div>
            </div>
            <div>
                <label for="editZonaTotal" class="block text-sm font-medium text-slate-700 mb-1.5">
                    Total de parqueaderos
                </label>
                <input type="number" id="editZonaTotal" name="nuevo_total" min="0"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <p id="editZonaInfoAsignados" class="text-xs text-slate-400 mt-1"></p>
                <p class="text-xs text-amber-600 mt-0.5"><i class="fa-solid fa-triangle-exclamation mr-1"></i>Solo se eliminan puestos libres; los asignados no se tocan.</p>
            </div>
            <div class="flex gap-3">
                <button type="button" onclick="toggleModal('modalEditarZona')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm">Cancelar</button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white text-sm font-semibold hover:bg-blue-500 transition">Guardar</button>
            </div>
        </form>

        <!-- Eliminar la zona con todos sus puestos: solo si ninguno está asignado (lo decide
             ParqueaderoModel::eliminarZona() en el servidor). -->
        <form method="POST" action="<?= BASE_URL ?>routes/parqueaderos.php" class="mt-5 pt-4 border-t border-slate-100"
              onsubmit="return confirm('¿Eliminar esta zona y TODOS sus puestos? Esta acción no se puede deshacer.')">
            <input type="hidden" name="action"  value="eliminar_zona">
            <input type="hidden" name="zona_id" id="elimZonaId">
            <?= Auth::campoCsrf() ?>
            <button type="submit" id="elimZonaBtn"
                    class="w-full py-2.5 rounded-xl border border-red-200 text-red-600 text-sm font-medium hover:bg-red-50 transition disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:bg-transparent">
                <i class="fa-solid fa-trash mr-1.5"></i>Eliminar zona y sus puestos
            </button>
            <p id="elimZonaMotivo" class="text-xs text-slate-400 mt-2"></p>
        </form>
    </div>
</div>

<!-- ─── Modal Mapa de Zona ────────────────────────────────────────── -->
<div id="modalZona" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[92vh] overflow-y-auto">
        <!-- Cabecera sticky -->
        <div class="sticky top-0 bg-white rounded-t-2xl z-10 flex items-center justify-between px-6 py-4 border-b border-slate-100">
            <div class="flex items-center gap-3">
                <div id="zonaIcono" class="w-10 h-10 rounded-xl flex items-center justify-center"></div>
                <div>
                    <p id="zonaNombre" class="font-bold text-dark text-lg leading-none"></p>
                    <p id="zonaStats" class="text-xs text-slate-400 mt-0.5"></p>
                </div>
            </div>
            <button onclick="cerrarModalZona()" class="text-slate-400 hover:text-slate-600 p-1">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>

        <div class="px-6 py-5">
            <!-- Leyenda -->
            <div class="flex gap-4 mb-4 flex-wrap">
                <span class="flex items-center gap-1.5 text-xs text-slate-500">
                    <span class="w-3 h-3 rounded bg-primary/20 border border-primary/40 inline-block"></span> Ocupado
                </span>
                <span class="flex items-center gap-1.5 text-xs text-slate-500">
                    <span class="w-3 h-3 rounded bg-slate-100 border border-slate-300 inline-block"></span> Libre
                </span>
                <span class="flex items-center gap-1.5 text-xs text-slate-500">
                    <i class="fa-solid fa-dice text-yellow-500 text-[10px]"></i> Asignado por sorteo
                </span>
            </div>

            <!-- Grid de spots -->
            <div id="zonaGrid" class="grid grid-cols-4 sm:grid-cols-6 lg:grid-cols-8 gap-2 mb-5"></div>

            <!-- Panel de acción (aparece al seleccionar un spot) -->
            <div id="panelAccion" class="hidden border-t border-slate-100 pt-4">
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-3" id="panelTitulo"></p>
                <div id="panelContenido"></div>
            </div>

            <!-- Botón agregar parqueadero — el celador no crea puestos.
                 El bloqueo real está en ParqueaderoController::crearParqueadero(),
                 que exige rol administrador; esto solo evita mostrarle un botón muerto. -->
            <?php if (!$esCelador): ?>
            <div class="border-t border-slate-100 pt-4 mt-2">
                <form method="POST" action="<?= BASE_URL ?>routes/parqueaderos.php" class="flex gap-2">
                    <input type="hidden" name="action"  value="crear_parqueadero">
                    <input type="hidden" name="zona_id" id="agregarZonaId">
                    <?= Auth::campoCsrf() ?>
                    <input type="text" name="numero" required placeholder="Número del nuevo parqueadero"
                           aria-label="Número del nuevo parqueadero"
                           class="flex-1 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <button type="submit"
                            class="px-4 py-2 bg-slate-700 hover:bg-dark text-white text-sm font-medium rounded-xl transition whitespace-nowrap">
                        <i class="fa-solid fa-plus mr-1"></i> Agregar
                    </button>
                </form>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
const zonasData        = <?= json_encode($zonasJS, JSON_UNESCAPED_UNICODE) ?>;
const titularesPorTipo = {
    carro: <?= json_encode($titularesCarro, JSON_UNESCAPED_UNICODE) ?>,
    moto:  <?= json_encode($titularesMoto,  JSON_UNESCAPED_UNICODE) ?>,
};
const esCelador = <?= $esCelador ? 'true' : 'false' ?>;

let zonaActual = null;
let spotSeleccionado = null;

function cerrarModalZona() {
    document.getElementById('modalZona')?.classList.add('hidden');
    zonaActual = null;
    spotSeleccionado = null;
}

function abrirZona(zonaId) {
    const z = zonasData[zonaId];
    if (!z) return;
    zonaActual = zonaId;
    spotSeleccionado = null;

    // Cabecera
    const icono = document.getElementById('zonaIcono');
    const esCarro = z.tipo === 'carro';
    if (icono) {
        icono.className = `w-10 h-10 rounded-xl flex items-center justify-center ${esCarro ? 'bg-blue-50' : 'bg-indigo-50'}`;
        icono.innerHTML = `<i class="fa-solid ${esCarro ? 'fa-car text-blue-500' : 'fa-motorcycle text-indigo-500'}"></i>`;
    }
    const ocupados = z.spots.filter(p => p.asignacion_id).length;
    setTxt('zonaNombre',  z.nombre);
    setTxt('zonaStats',   `${ocupados}/${z.spots.length} ocupados`);
    setVal('agregarZonaId', zonaId);

    // Grid de spots
    const grid = document.getElementById('zonaGrid');
    if (!grid) return;
    grid.innerHTML = '';
    z.spots.forEach(spot => {
        const ocupado = !!spot.asignacion_id;
        const esSorteo = spot.tipo_asignacion === 'sorteo';
        const div = document.createElement('div');
        div.className = `border rounded-xl p-2.5 text-center cursor-pointer transition select-none
            ${ocupado ? 'bg-primary/10 border-primary/30 hover:bg-primary/20' : 'bg-slate-50 border-slate-200 hover:bg-slate-100'}`;
        div.innerHTML = `
            <p class="font-bold text-dark text-sm leading-tight">${escHtml(spot.numero)}</p>
            ${ocupado ? `<p class="text-primary text-[10px] truncate mt-0.5">${escHtml(spot.nombre)}</p>` : '<p class="text-slate-400 text-[10px] mt-0.5">Libre</p>'}
            ${esSorteo ? '<i class="fa-solid fa-dice text-yellow-400 text-[9px] mt-0.5 block"></i>' : ''}
        `;
        div.addEventListener('click', () => seleccionarSpot(spot, div));
        grid.appendChild(div);
    });

    document.getElementById('panelAccion')?.classList.add('hidden');
    document.getElementById('modalZona')?.classList.remove('hidden');
}

function seleccionarSpot(spot, el) {
    // Reset visual anterior
    document.querySelectorAll('#zonaGrid > div').forEach(d => d.classList.remove('ring-2','ring-primary'));
    el.classList.add('ring-2','ring-primary');
    spotSeleccionado = spot;

    const panel   = document.getElementById('panelAccion');
    const titulo  = document.getElementById('panelTitulo');
    const contenido = document.getElementById('panelContenido');
    panel.classList.remove('hidden');

    const vehiculoInfo = {
        ninguno: null,
        carro:   { texto: 'Carro',       icon: 'fa-car',        clase: 'bg-blue-50 text-blue-600' },
        moto:    { texto: 'Moto',         icon: 'fa-motorcycle', clase: 'bg-indigo-50 text-indigo-600' },
        ambos:   { texto: 'Carro y moto', icon: 'fa-car-side',   clase: 'bg-purple-50 text-purple-600' },
    };

    if (spot.asignacion_id) {
        // Ocupado → mostrar tarjeta completa del titular
        titulo.textContent = `Parqueadero #${spot.numero} — Ocupado`;
        const initials = spot.nombre && spot.apellido
            ? (spot.nombre[0] + spot.apellido[0]).toUpperCase() : '?';
        const vInfo  = vehiculoInfo[spot.tipo_vehiculo] ?? null;
        const placaBadge = spot.placa
            ? `<span class="bg-slate-100 text-slate-600 text-[10px] font-mono font-semibold px-2 py-0.5 rounded-full">
                   <i class="fa-solid fa-hashtag mr-0.5 text-[8px]"></i>${escHtml(spot.placa)}
               </span>` : '';
        const vBadge = vInfo
            ? `<span class="${vInfo.clase} text-[10px] font-semibold px-2 py-0.5 rounded-full inline-flex items-center gap-1">
                   <i class="fa-solid ${vInfo.icon}"></i>${vInfo.texto}
               </span>` : '';
        const sorteoTag = spot.tipo_asignacion === 'sorteo'
            ? `<span class="text-[10px] bg-yellow-50 text-yellow-600 px-2 py-0.5 rounded-full font-medium">
                   <i class="fa-solid fa-dice mr-0.5"></i>Sorteo
               </span>` : '';
        const fechaAsig = spot.fecha_inicio
            ? new Date(spot.fecha_inicio + 'T12:00:00').toLocaleDateString('es-CO') : '';

        contenido.innerHTML = `
            <div class="bg-slate-50 rounded-xl p-4 space-y-3">
                <!-- Titular -->
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-primary/20 flex items-center justify-center text-primary font-bold text-sm flex-shrink-0">
                        ${initials}
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-dark text-sm">${escHtml(spot.nombre + ' ' + spot.apellido)}</p>
                        <p class="text-xs text-slate-500 truncate">${escHtml(spot.email)}</p>
                        <div class="flex flex-wrap gap-x-3 mt-0.5">
                            ${spot.telefono ? `<span class="text-xs text-slate-400"><i class="fa-solid fa-phone mr-1"></i>${escHtml(spot.telefono)}</span>` : ''}
                            ${spot.documento ? `<span class="text-xs text-slate-400"><i class="fa-solid fa-id-card mr-1"></i>${escHtml(spot.documento)}</span>` : ''}
                        </div>
                    </div>
                </div>
                <!-- Badges -->
                <div class="flex flex-wrap items-center gap-2 border-t border-slate-200 pt-2">
                    ${vBadge}
                    ${placaBadge}
                    ${sorteoTag}
                    ${fechaAsig ? `<span class="text-[10px] text-slate-400"><i class="fa-solid fa-calendar mr-1"></i>Desde ${fechaAsig}</span>` : ''}
                </div>
                ${spot.tipo_vehiculo !== 'ninguno' && !spot.placa ? `
                <div class="mt-2 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2 flex items-center gap-2">
                    <i class="fa-solid fa-triangle-exclamation text-amber-500 text-xs"></i>
                    <p class="text-xs text-amber-700 font-medium">Sin placa registrada</p>
                </div>` : ''}
                <!-- Desasignar — solo para quien puede: ParqueaderoController::desasignar()
                     exige administrador, así que al celador se le ocultaba el formulario de
                     asignar pero no este, y le quedaba un botón que siempre fallaba. -->
                ${esCelador ? '' : `
                <form method="POST" action="<?= BASE_URL ?>routes/parqueaderos.php"
                      onsubmit="return confirm('¿Liberar este parqueadero?')" class="pt-1">
                    <input type="hidden" name="action"         value="desasignar">
                    <input type="hidden" name="parqueadero_id" value="${spot.id}">
                    <input type="hidden" name="_csrf"          value="${document.querySelector('meta[name=csrf-token]').content}">
                    <button class="w-full py-2 bg-red-50 text-red-600 hover:bg-red-100 rounded-xl text-xs font-medium transition">
                        <i class="fa-solid fa-user-xmark mr-1"></i> Liberar parqueadero
                    </button>
                </form>`}
            </div>`;
    } else {
        // Libre
        titulo.textContent = `Parqueadero #${spot.numero} — Libre`;
        if (esCelador) {
            contenido.innerHTML = '<p class="text-sm text-slate-400 text-center py-2">Parqueadero disponible</p>';
        } else {
            const titulares = titularesPorTipo[zonasData[zonaActual].tipo] ?? [];
            // Solo las torres que tienen candidatos para este tipo de zona
            const torres = [...new Map(
                titulares.filter(t => t.torre_id).map(t => [String(t.torre_id), t.torre])
            )].sort((a, b) => a[1].localeCompare(b[1], 'es', { numeric: true }));
            const optsTorre = torres
                .map(([id, nombre]) => `<option value="${id}">${escHtml(nombre)}</option>`).join('');
            contenido.innerHTML = `
                <form method="POST" action="<?= BASE_URL ?>routes/parqueaderos.php" class="space-y-2">
                    <input type="hidden" name="action"         value="asignar">
                    <input type="hidden" name="parqueadero_id" value="${spot.id}">
                    <input type="hidden" name="_csrf"          value="${document.querySelector('meta[name=csrf-token]').content}">
                    <div class="grid grid-cols-2 gap-2">
                        <select id="filtroTorreSpot" onchange="filtrarTitularesSpot()" aria-label="Filtrar por torre"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary/40">
                            <option value="">Todas las torres</option>
                            ${optsTorre}
                        </select>
                        <select id="filtroAptoSpot" onchange="filtrarTitularesSpot()" aria-label="Filtrar por apartamento"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary/40">
                            <option value="">Todos los apartamentos</option>
                        </select>
                    </div>
                    <div class="flex items-baseline justify-between">
                        <label for="titularSpot" class="text-xs font-medium text-slate-500">Titular</label>
                        <span id="contadorTitularesSpot" class="text-xs text-slate-400"></span>
                    </div>
                    <div class="flex gap-2">
                        <select name="usuario_id" id="titularSpot" required
                                class="flex-1 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                        </select>
                        <button type="submit"
                                class="px-4 py-2 bg-primary hover:bg-blue-500 text-white text-sm font-medium rounded-xl transition whitespace-nowrap">
                            <i class="fa-solid fa-user-plus mr-1"></i> Asignar
                        </button>
                    </div>
                </form>`;
            filtrarTitularesSpot();
        }
    }
}

// Ubicación del titular ("Torre 1 301"); vacía si todavía no tiene unidad vigente
function ubicacionTitular(t) {
    return [t.torre, t.apartamento].filter(Boolean).join(' ');
}

// Rehace los <select> de apartamento y de titular del panel de asignación según
// los filtros de torre y apartamento. Se reconstruyen por JS en vez de ocultar
// <option> con CSS, que varios navegadores ignoran.
function filtrarTitularesSpot() {
    const selTitular = document.getElementById('titularSpot');
    if (!selTitular || zonaActual === null) return;

    const titulares = titularesPorTipo[zonasData[zonaActual].tipo] ?? [];
    const selTorre  = document.getElementById('filtroTorreSpot');
    const selApto   = document.getElementById('filtroAptoSpot');
    const torre     = selTorre ? selTorre.value : '';

    // Apartamentos: solo los de la torre elegida. Si el apto que estaba
    // seleccionado ya no pertenece a esa torre, el filtro queda en "todos".
    if (selApto) {
        const aptoPrevio = selApto.value;
        const aptos = [...new Map(
            titulares
                .filter(t => t.apartamento_id && (torre === '' || String(t.torre_id) === torre))
                .map(t => [String(t.apartamento_id), t])
        )].sort((a, b) => ubicacionTitular(a[1]).localeCompare(ubicacionTitular(b[1]), 'es', { numeric: true }));

        selApto.innerHTML = '<option value="">Todos los apartamentos</option>';
        aptos.forEach(([id, t]) => {
            const opt       = document.createElement('option');
            opt.value       = id;
            opt.textContent = torre === '' ? ubicacionTitular(t) : t.apartamento;
            if (id === aptoPrevio) opt.selected = true;
            selApto.appendChild(opt);
        });
    }

    const apto         = selApto ? selApto.value : '';
    const seleccionado = selTitular.value;
    const filtrados    = titulares.filter(t =>
        (torre === '' || String(t.torre_id)       === torre) &&
        (apto  === '' || String(t.apartamento_id) === apto)
    );

    selTitular.innerHTML = '';
    if (!titulares.length) {
        selTitular.innerHTML = '<option value="">Sin titulares con vehículo de este tipo</option>';
    } else if (!filtrados.length) {
        selTitular.innerHTML = '<option value="">Ningún titular en esa unidad</option>';
    } else {
        selTitular.appendChild(new Option('— Selecciona titular —', ''));
        filtrados.forEach(t => {
            const opt       = document.createElement('option');
            opt.value       = t.id;
            const ubicacion = ubicacionTitular(t);
            opt.textContent = t.nombre + ' ' + t.apellido + (ubicacion ? ` — ${ubicacion}` : '');
            if (String(t.id) === seleccionado) opt.selected = true;
            selTitular.appendChild(opt);
        });
    }
    setTxt('contadorTitularesSpot', `${filtrados.length} de ${titulares.length}`);
}

function abrirEditarZona(id, nombre, tipo, total, ocupados) {
    document.getElementById('editZonaId').value     = id;
    document.getElementById('editZonaNombre').value  = nombre;
    document.getElementById('editTipoCarro').checked = tipo === 'carro';
    document.getElementById('editTipoMoto').checked  = tipo === 'moto';
    const inp = document.getElementById('editZonaTotal');
    inp.value = total;
    inp.min   = ocupados;
    document.getElementById('editZonaInfoAsignados').textContent =
        `Actual: ${total} puestos · ${ocupados} asignados · ${total - ocupados} libres`;
    // Eliminar: solo con todos los puestos libres. El servidor lo revalida.
    document.getElementById('elimZonaId').value = id;
    document.getElementById('elimZonaBtn').disabled = ocupados > 0;
    document.getElementById('elimZonaMotivo').textContent = ocupados > 0
        ? `No se puede eliminar: tiene ${ocupados} puesto(s) asignado(s). Libéralos primero.`
        : 'Ningún puesto está asignado: se puede eliminar.';
    toggleModal('modalEditarZona');
}

function prevZona(input) {
    const n   = parseInt(input.value) || 0;
    const box = document.getElementById('prevZonaBox');
    if (n <= 0) { box.classList.add('hidden'); return; }
    box.classList.remove('hidden');
    const nums = Array.from({length: Math.min(n, 8)}, (_, i) =>
        `<span class="inline-block bg-white border border-slate-200 rounded px-1.5 py-0.5 mr-1">${i+1}</span>`
    ).join('');
    box.innerHTML = `<p class="font-medium text-slate-600 mb-1">Se crearán <strong>${n}</strong> parqueadero(s):</p>${nums}${n > 8 ? '<span class="text-slate-400 italic">…</span>' : ''}`;
}

// Cerrar modales al pulsar backdrop
document.getElementById('modalNuevaZona')?.addEventListener('click', function(e) {
    if (e.target === this) toggleModal('modalNuevaZona');
});
document.getElementById('modalZona')?.addEventListener('click', function(e) {
    if (e.target === this) cerrarModalZona();
});

// ── Buscador celador (Parqueaderos) ───────────────────────────────────────
(function () {
    const inp = document.getElementById('buscadorParqueaderos');
    const box = document.getElementById('buscadorParqResultados');
    if (!inp || !box) return;

    inp.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        if (!q) { box.innerHTML = ''; box.classList.add('hidden'); return; }

        const hits = [];
        for (const [zonaId, z] of Object.entries(zonasData)) {
            const esCarro = z.tipo === 'carro';
            for (const spot of z.spots) {
                const num   = (spot.numero ?? '').toLowerCase();
                const placa = (spot.placa  ?? '').toLowerCase();
                if (num.includes(q) || placa.includes(q)) {
                    hits.push({zonaId, zonaNombre: z.nombre, tipo: z.tipo, esCarro, ...spot});
                    if (hits.length >= 12) break;
                }
            }
            if (hits.length >= 12) break;
        }

        if (!hits.length) {
            box.innerHTML = '<p class="text-sm text-slate-400 text-center py-5">Sin resultados</p>';
        } else {
            box.innerHTML = hits.map(h => {
                const ocupado   = !!h.asignacion_id;
                const titular   = ocupado ? escHtml((h.nombre ?? '') + ' ' + (h.apellido ?? '')).trim() : 'Libre';
                const placaBadge = h.placa
                    ? `<span class="text-[10px] font-mono bg-slate-100 text-slate-600 px-1.5 py-0.5 rounded-full">${escHtml(h.placa)}</span>`
                    : '';
                const iconColor = h.esCarro ? 'text-blue-500' : 'text-indigo-500';
                const iconName  = h.esCarro ? 'fa-car' : 'fa-motorcycle';
                const estadoBg  = ocupado ? 'bg-primary/10' : 'bg-green-50';
                const estadoTxt = ocupado ? 'text-primary' : 'text-green-600';
                return `
                <button onclick="abrirZona(${h.zonaId}); document.getElementById('buscadorParqResultados').classList.add('hidden')"
                        class="w-full text-left flex items-center gap-3 px-4 py-3 hover:bg-slate-50 border-b border-slate-50 last:border-0 transition">
                    <div class="w-8 h-8 rounded-lg ${estadoBg} flex items-center justify-center flex-shrink-0">
                        <i class="fa-solid ${iconName} ${iconColor} text-xs"></i>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-dark leading-tight">
                            ${escHtml(h.zonaNombre)} · Puesto <span class="font-mono">${escHtml(h.numero)}</span>
                        </p>
                        <p class="text-xs text-slate-500 flex items-center gap-1.5 mt-0.5">
                            <span class="${estadoTxt} font-medium">${titular}</span>
                            ${placaBadge}
                        </p>
                    </div>
                </button>`;
            }).join('');
        }
        box.classList.remove('hidden');
    });

    document.addEventListener('click', e => {
        if (!inp.contains(e.target) && !box.contains(e.target)) box.classList.add('hidden');
    });
})();
</script>

</div></body></html>
