<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/FacturaModel.php';
require_once __DIR__ . '/../../models/UsuarioModel.php';
require_once __DIR__ . '/../../models/AuditoriaModel.php';

// Compartida con el contador, que tiene todas sus funciones menos la configuración
// financiera (botón y modal ocultos aquí; los endpoints siguen exigiendo administrador).
Auth::requerir(['administrador', 'contador']);
$puedeConfigurar = Auth::esAdmin();
session_write_close();

$fm        = new FacturaModel();
$fm->actualizarMora();
// El aviso de mora por correo NO se envía aquí: lo despacha cron/diario.php.
// Enviarlo en la carga de la página dejaba al usuario esperando un lote de
// cientos de correos ajenos, y un corte a mitad provocaba reenvíos.
$um        = new UsuarioModel();
$auditoria = new AuditoriaModel();

// Stats cartera
$cartera     = $fm->getEstadisticasCartera();
$recaudado   = $fm->getRecaudadoMes();
$moraTotal   = $fm->getMoraTotal();
$moraPromedio= $fm->getMoraPromedio();
$mayorDeuda  = $fm->getMayorDeuda();
$torreMora   = $fm->getTorreConMayorMora();
$ultimoPago  = $fm->getUltimoPago();
$torres      = $fm->getTorres();

// Semáforo de facturas
$resumen = $fm->getResumenGlobal();
$stats   = ['pagado' => 0, 'pendiente' => 0, 'mora' => 0];
$montos  = ['pagado' => 0, 'pendiente' => 0, 'mora' => 0];
foreach ($resumen as $r) {
    $stats[$r['estado']]  = $r['total'];
    $montos[$r['estado']] = $r['monto_total'];
}

// Parámetros financieros
$cargoAdmin      = $fm->getParametro('cargo_administracion');
$tarifaCarro     = $fm->getParametro('cargo_parqueadero_carro');
$tarifaMoto      = $fm->getParametro('cargo_parqueadero_moto');
$tarifaAmbos     = $fm->getParametro('cargo_parqueadero_ambos');
$tasaInteresMora = $fm->getParametro('tasa_interes_mora');
$topeLegal       = $fm->getParametro('tope_legal_mora');
$diasPago        = (int)($fm->getParametro('dias_pago') ?: 30);
$diasDescuento   = (int)$fm->getParametro('dias_descuento_puntual');
$montoDescuento  = $fm->getParametro('descuento_puntual');
$esIngeniero        = Auth::rolActual() === 'ingeniero';
$cargoGestionSistema = $esIngeniero ? $fm->getParametro('cargo_gestion_sistema') : null;

// Generación automática
try { $autoAdmin   = $fm->generarMesAutomatico();        } catch (PDOException) { $autoAdmin   = 0; }
try { $autoParqueo = $fm->generarParqueaderoAutomatico(); } catch (PDOException) { $autoParqueo = 0; }
if ($autoAdmin + $autoParqueo > 0 && empty($_SESSION['success'])) {
    $partes = [];
    if ($autoAdmin   > 0) $partes[] = "{$autoAdmin} factura(s) de administración";
    if ($autoParqueo > 0) $partes[] = "{$autoParqueo} cobro(s) de parqueadero";
    $_SESSION['success'] = 'Generación automática (' . date('d/m/Y') . '): ' . implode(' y ', $partes) . '.';
    $cartera   = $fm->getEstadisticasCartera();
    $recaudado = $fm->getRecaudadoMes();
    $moraTotal = $fm->getMoraTotal();

    $auditoria->registrar(
        $_SESSION['usuario_id'],
        'generar_automatico',
        'facturas',
        null,
        null,
        (float)($autoAdmin + $autoParqueo),
        ['admin' => $autoAdmin, 'parqueo' => $autoParqueo, 'periodo' => date('Y-m-01')]
    );
}

// Datos para formularios
$residentes   = $um->getResidentes();
$apartamentos = $um->getApartamentos();
$conceptos    = $fm->getConceptosFacturables();
$tiposMulta   = array_values(array_filter($conceptos, fn($c) => $c['tipo'] === 'multa'));
$todosConceptos = array_merge(
    $conceptos,
    $fm->getConceptosFacturables() // ya incluye multas y parqueadero
);

// Tabla de facturas
$db     = Database::getConnection();
$filtro = filter_input(INPUT_GET, 'estado', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
$sql    = "SELECT f.*, cc.nombre AS concepto, u.nombre, u.apellido,
                  t.nombre AS torre, a.numero AS apartamento
           FROM facturas f
           JOIN conceptos_cobro cc ON cc.id = f.concepto_id
           JOIN usuarios u         ON u.id  = f.usuario_id
           JOIN apartamentos a     ON a.id  = f.apartamento_id
           JOIN torres t           ON t.id  = a.torre_id
           WHERE f.status_archivado = 0";
$params = [];
if ($filtro && in_array($filtro, ['pagado','pendiente','mora'], true)) {
    $sql    .= " AND f.estado = ?";
    $params[] = $filtro;
}
$sql    .= " ORDER BY f.creado_en DESC LIMIT 100";
$stmt    = $db->prepare($sql);
$stmt->execute($params);
$facturas = $stmt->fetchAll();

// SVG donut (3 segmentos: al día, pendiente, mora)
$circum       = round(2 * M_PI * 54, 2);
$alDiaPct     = $cartera['total'] > 0 ? $cartera['al_dia']    / $cartera['total'] : 0;
$pendientePct = $cartera['total'] > 0 ? $cartera['pendiente'] / $cartera['total'] : 0;
$enMoraPct    = $cartera['total'] > 0 ? $cartera['en_mora']   / $cartera['total'] : 0;
$alDiaLen     = round($alDiaPct     * $circum, 2);
$pendienteLen = round($pendientePct * $circum, 2);
$enMoraLen    = round($enMoraPct    * $circum, 2);
$alDiaDeg     = round($alDiaPct     * 360, 2);
$pendienteDeg = round($pendientePct * 360, 2);

$csrfToken = Auth::generarCsrf();
$tipoLabel = ['administracion' => 'Administración', 'multa' => 'Multa', 'parqueadero' => 'Parqueadero'];

$pageTitle = 'Cartera y Finanzas – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-4 sm:p-6 min-h-screen">

    <!-- ═══ HEADER ═══ -->
    <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Cartera y Finanzas</h1>
            <p class="text-slate-500 text-sm mt-0.5">Control de recaudos, morosidad y reportes financieros del conjunto residencial</p>
        </div>
        <div class="flex flex-wrap gap-2 items-center">
            <?php
            $rDesde = date('Y-m-01');
            $rHasta = date('Y-m-d');
            $rBase  = BASE_URL . 'views/contador/exportar.php?desde=' . $rDesde . '&hasta=' . $rHasta;
            ?>
            <a href="<?= BASE_URL ?>views/contador/reporte.php?desde=<?= $rDesde ?>&hasta=<?= $rHasta ?>"
               class="flex items-center gap-2 bg-white border border-slate-200 hover:border-primary text-slate-600 hover:text-primary px-4 py-2.5 rounded-xl text-sm font-medium transition shadow-sm">
                <i class="fa-solid fa-chart-bar text-primary"></i> Reportes
            </a>
            <a href="<?= $rBase ?>&format=pdf"
               class="flex items-center gap-2 bg-white border border-slate-200 hover:border-danger text-slate-600 hover:text-danger px-4 py-2.5 rounded-xl text-sm font-medium transition shadow-sm">
                <i class="fa-solid fa-file-pdf text-danger"></i> PDF
            </a>
            <a href="<?= $rBase ?>&format=excel"
               class="flex items-center gap-2 bg-white border border-slate-200 hover:border-green-600 text-slate-600 hover:text-green-700 px-4 py-2.5 rounded-xl text-sm font-medium transition shadow-sm">
                <i class="fa-solid fa-file-excel text-green-600"></i> Excel
            </a>
            <?php if ($puedeConfigurar): ?>
            <button onclick="toggleModal('modalConfigFinanciera')"
                    class="bg-primary hover:bg-blue-500 text-white px-5 py-2.5 rounded-xl text-sm font-semibold transition shadow-lg shadow-primary/30 flex items-center gap-2">
                <i class="fa-solid fa-sliders"></i> Configuración financiera
            </button>
            <?php endif; ?>
        </div>
    </div>

    <?php include_once __DIR__ . '/../layouts/_alert.php'; ?>

    <!-- ═══ KPI CARDS ═══ -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4 mb-6">
        <!-- Al día -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">Apartamentos al día</p>
                <div class="w-9 h-9 bg-green-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-circle-check text-green-500"></i>
                </div>
            </div>
            <p class="text-3xl font-black text-green-600 leading-none mb-1"><?= $cartera['al_dia'] ?></p>
            <p class="text-xs text-slate-400">de <?= $cartera['total'] ?> apartamentos</p>
        </div>
        <!-- En mora -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">Apartamentos en mora</p>
                <div class="w-9 h-9 bg-red-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-triangle-exclamation text-red-500"></i>
                </div>
            </div>
            <p class="text-3xl font-black text-red-600 leading-none mb-1"><?= $cartera['en_mora'] ?></p>
            <p class="text-xs text-slate-400">
                <?= $cartera['total'] > 0 ? round($cartera['en_mora'] / $cartera['total'] * 100, 1) : 0 ?>% del conjunto
            </p>
        </div>
        <!-- Pendientes -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">Apartamentos pendientes</p>
                <div class="w-9 h-9 bg-yellow-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-clock text-warning"></i>
                </div>
            </div>
            <p class="text-3xl font-black text-warning leading-none mb-1"><?= $cartera['pendiente'] ?></p>
            <p class="text-xs text-slate-400">
                <?= $cartera['total'] > 0 ? round($cartera['pendiente'] / $cartera['total'] * 100, 1) : 0 ?>% del conjunto
            </p>
        </div>
        <!-- Recaudado -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">Recaudado en el mes</p>
                <div class="w-9 h-9 bg-blue-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-dollar-sign text-primary"></i>
                </div>
            </div>
            <p class="text-2xl font-black text-dark leading-none mb-1">$<?= number_format($recaudado, 0, ',', '.') ?></p>
            <p class="text-xs text-slate-400"><?= date('F Y') ?></p>
        </div>
        <!-- Mora total -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">Mora total actual</p>
                <div class="w-9 h-9 bg-red-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-triangle-exclamation text-red-500"></i>
                </div>
            </div>
            <p class="text-2xl font-black text-red-600 leading-none mb-1">$<?= number_format($moraTotal, 0, ',', '.') ?></p>
            <p class="text-xs text-slate-400">acumulada</p>
            <?php if ($moraTotal > 0): ?>
            <form method="POST" action="<?= BASE_URL ?>routes/facturas.php?action=notificar_mora" class="mt-3"
                  onsubmit="return confirm('¿Enviar email de aviso de mora a todos los residentes con cartera vencida?')">
                <?= Auth::campoCsrf() ?>
                <button type="submit"
                        class="w-full text-xs font-semibold py-1.5 px-3 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 transition border border-red-200">
                    <i class="fa-solid fa-envelope mr-1"></i>Notificar mora
                </button>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- ═══ ESTADO DE CARTERA + RESUMEN MOROSIDAD ═══ -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-6">

        <!-- Donut chart -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
            <p class="font-bold text-dark mb-5">Estado actual de cartera</p>
            <div class="flex items-center gap-8">
                <!-- SVG donut -->
                <div class="flex-shrink-0">
                    <svg width="140" height="140" viewBox="0 0 140 140">
                        <circle cx="70" cy="70" r="54" fill="none" stroke="#f1f5f9" stroke-width="16"/>
                        <?php if ($alDiaLen > 0): ?>
                        <circle cx="70" cy="70" r="54" fill="none" stroke="#22c55e" stroke-width="16"
                                stroke-dasharray="<?= $alDiaLen ?> 999"
                                stroke-linecap="butt"
                                transform="rotate(-90 70 70)"/>
                        <?php endif; ?>
                        <?php if ($pendienteLen > 0): ?>
                        <circle cx="70" cy="70" r="54" fill="none" stroke="#f59e0b" stroke-width="16"
                                stroke-dasharray="<?= $pendienteLen ?> 999"
                                stroke-linecap="butt"
                                transform="rotate(<?= round($alDiaDeg - 90, 2) ?> 70 70)"/>
                        <?php endif; ?>
                        <?php if ($enMoraLen > 0): ?>
                        <circle cx="70" cy="70" r="54" fill="none" stroke="#ef4444" stroke-width="16"
                                stroke-dasharray="<?= $enMoraLen ?> 999"
                                stroke-linecap="butt"
                                transform="rotate(<?= round($alDiaDeg + $pendienteDeg - 90, 2) ?> 70 70)"/>
                        <?php endif; ?>
                        <text x="70" y="64" text-anchor="middle" fill="#1e293b"
                              font-size="22" font-weight="bold" font-family="sans-serif"><?= $cartera['total'] ?></text>
                        <text x="70" y="80" text-anchor="middle" fill="#94a3b8"
                              font-size="10" font-family="sans-serif">apartamentos</text>
                    </svg>
                </div>
                <!-- Leyenda -->
                <div class="space-y-3 flex-1">
                    <div>
                        <div class="flex items-center gap-2 mb-0.5">
                            <div class="w-3 h-3 rounded-full bg-green-500 flex-shrink-0"></div>
                            <span class="text-sm font-semibold text-dark">Al día</span>
                        </div>
                        <p class="text-xs text-slate-400 ml-5">
                            <?= $cartera['al_dia'] ?> apartamentos
                            (<?= $cartera['total'] > 0 ? round($alDiaPct * 100, 1) : 0 ?>%)
                        </p>
                    </div>
                    <div>
                        <div class="flex items-center gap-2 mb-0.5">
                            <div class="w-3 h-3 rounded-full bg-yellow-400 flex-shrink-0"></div>
                            <span class="text-sm font-semibold text-dark">Pendientes</span>
                        </div>
                        <p class="text-xs text-slate-400 ml-5">
                            <?= $cartera['pendiente'] ?> apartamentos
                            (<?= $cartera['total'] > 0 ? round($pendientePct * 100, 1) : 0 ?>%)
                        </p>
                    </div>
                    <div>
                        <div class="flex items-center gap-2 mb-0.5">
                            <div class="w-3 h-3 rounded-full bg-red-500 flex-shrink-0"></div>
                            <span class="text-sm font-semibold text-dark">En mora</span>
                        </div>
                        <p class="text-xs text-slate-400 ml-5">
                            <?= $cartera['en_mora'] ?> apartamentos
                            (<?= $cartera['total'] > 0 ? round($enMoraPct * 100, 1) : 0 ?>%)
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Resumen morosidad -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
            <p class="font-bold text-dark mb-5">Resumen de morosidad</p>
            <div class="space-y-3.5">
                <?php
                $filas = [
                    ['icon'=>'fa-users','label'=>'Apartamentos en mora','value'=> $cartera['en_mora']],
                    ['icon'=>'fa-clock','label'=>'Apartamentos pendientes','value'=> $cartera['pendiente']],
                    ['icon'=>'fa-circle-dollar-to-slot','label'=>'Mora promedio','value'=> '$'.number_format($moraPromedio,0,',','.')],
                    ['icon'=>'fa-arrow-trend-up','label'=>'Mayor deuda',
                     'value'=> $mayorDeuda
                         ? '$'.number_format($mayorDeuda['deuda_total'],0,',','.').' ('.$mayorDeuda['torre'].' '.$mayorDeuda['apto'].')'
                         : '—'],
                    ['icon'=>'fa-building','label'=>'Torre con mayor mora',
                     'value'=> $torreMora
                         ? $torreMora['torre'].' ('.$torreMora['cant_aptos'].' apartamentos)'
                         : '—'],
                    ['icon'=>'fa-calendar-check','label'=>'Último pago registrado',
                     'value'=> $ultimoPago
                         ? date('d/m/Y', strtotime($ultimoPago['fecha_pago'])).' ('.$ultimoPago['torre'].' '.$ultimoPago['apto'].')'
                         : '—'],
                ];
                foreach ($filas as $f): ?>
                <div class="flex items-start justify-between gap-3 py-2 border-b border-slate-50 last:border-0">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="w-7 h-7 rounded-lg bg-slate-50 flex items-center justify-center flex-shrink-0">
                            <i class="fa-solid <?= $f['icon'] ?> text-slate-400 text-xs"></i>
                        </div>
                        <span class="text-sm text-slate-500 truncate"><?= $f['label'] ?></span>
                    </div>
                    <span class="text-sm font-semibold text-dark text-right flex-shrink-0"><?= $f['value'] ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- ═══ VALORES ACTUALES DE COBRO ═══ -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 mb-6">
        <p class="font-bold text-dark mb-4">Valores actuales de cobro</p>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            <?php
            $cobros = [
                ['label'=>'Administración',  'value'=>$cargoAdmin,  'icon'=>'fa-building'],
                ['label'=>'Parqueadero Carro','value'=>$tarifaCarro,'icon'=>'fa-car'],
                ['label'=>'Parqueadero Moto', 'value'=>$tarifaMoto, 'icon'=>'fa-motorcycle'],
                ['label'=>'Parqueadero Mixto','value'=>$tarifaAmbos,'icon'=>'fa-square-parking'],
            ];
            foreach ($cobros as $c): ?>
            <div class="bg-slate-50 rounded-xl p-4 text-center border border-slate-100">
                <i class="fa-solid <?= $c['icon'] ?> text-slate-400 text-sm mb-2 block"></i>
                <p class="text-xs text-slate-500 mb-1.5"><?= $c['label'] ?></p>
                <p class="text-lg font-black text-dark">$<?= number_format($c['value'], 0, ',', '.') ?></p>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ═══ AGREGAR NUEVO COBRO ═══ -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 mb-6">
        <p class="font-bold text-dark mb-4">Agregar nuevo cobro</p>
        <form method="POST" action="<?= BASE_URL ?>routes/facturas.php" id="formNuevoCobro">
            <input type="hidden" name="action" value="crear_cobro">
            <?= Auth::campoCsrf() ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 items-end">
                <!-- Tipo de cobro -->
                <div>
                    <label for="cobroConceptoId" class="block text-xs font-medium text-slate-600 mb-1.5">Tipo de cobro</label>
                    <select id="cobroConceptoId" name="concepto_id" required
                            class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                        <option value="">— Selecciona —</option>
                        <?php foreach ($conceptos as $c): ?>
                        <option value="<?= $c['id'] ?>"
                                data-valor="<?= $c['valor_defecto'] !== null ? (float)$c['valor_defecto'] : '' ?>">
                            <?= htmlspecialchars($c['nombre']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <!-- Aplicar a -->
                <div>
                    <label for="selectAlcance" class="block text-xs font-medium text-slate-600 mb-1.5">Aplicar a</label>
                    <select name="alcance" id="selectAlcance" required
                            onchange="cambiarAlcance(this.value)"
                            class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                        <option value="todos">Todos los apartamentos</option>
                        <option value="torre">Por torre</option>
                        <option value="apto">Apartamento individual</option>
                    </select>
                    <!-- Torre selector -->
                    <div id="selectorTorre" class="hidden mt-2">
                        <select name="torre_id" id="torreIdCobro"
                                aria-label="Torre para el cobro"
                                onchange="cargarAptosCobro(this.value)"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs focus:outline-none">
                            <option value="">— Torre —</option>
                            <?php foreach ($torres as $t): ?>
                            <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <!-- Apartamento selector -->
                    <div id="selectorApto" class="hidden mt-2 space-y-2">
                        <select name="torre_id" id="torreIdApto"
                                aria-label="Torre del apartamento"
                                onchange="cargarResidentesCobro(this.value)"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs focus:outline-none">
                            <option value="">— Torre —</option>
                            <?php foreach ($torres as $t): ?>
                            <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="usuario_id" id="residenteCobro"
                                aria-label="Residente destinatario del cobro"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs focus:outline-none">
                            <option value="">— Residente —</option>
                            <?php foreach ($residentes as $res): ?>
                            <option value="<?= $res['id'] ?>"
                                    data-apto="<?= $res['apartamento_id'] ?? '' ?>"
                                    data-torre="<?= $res['torre_nombre'] ?? '' ?>"
                                    class="residente-opt">
                                <?= htmlspecialchars($res['nombre'].' '.$res['apellido']) ?>
                                <?= $res['torre_nombre'] ? ' ('.$res['torre_nombre'].' '.$res['numero_apto'].')' : '' ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="hidden" name="apartamento_id" id="aptoCobro">
                    </div>
                </div>
                <!-- Valor -->
                <div>
                    <label for="montoCobro" class="block text-xs font-medium text-slate-600 mb-1.5">Valor del cobro</label>
                    <div class="relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm font-semibold">$</span>
                        <input type="number" name="monto_base" id="montoCobro" required min="1" step="0.01"
                               placeholder="0"
                               class="w-full pl-7 pr-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    </div>
                </div>
                <!-- Fecha límite -->
                <div>
                    <label for="cobroFechaLimite" class="block text-xs font-medium text-slate-600 mb-1.5">Fecha límite</label>
                    <input type="date" id="cobroFechaLimite" name="fecha_limite" required value="<?= date('Y-m-t') ?>"
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
                <!-- Botón -->
                <div>
                    <button type="submit"
                            class="w-full py-2.5 bg-primary hover:bg-blue-500 text-white font-semibold text-sm rounded-xl transition shadow-sm shadow-primary/20">
                        <i class="fa-solid fa-circle-plus mr-1.5"></i> Crear cobro
                    </button>
                    <button type="button" onclick="toggleModal('modalCrearFactura')"
                            class="w-full mt-1.5 py-2 border border-slate-200 text-slate-500 text-xs rounded-xl hover:bg-slate-50 transition">
                        Factura individual (modal)
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- ═══ REPORTES FINANCIEROS ═══ -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 mb-6">
        <p class="font-bold text-dark mb-5">Reportes financieros</p>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">

            <!-- Col 1: Pagos recibidos por periodo -->
            <div>
                <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-3">Pagos recibidos por periodo</p>
                <div class="space-y-3">
                    <div>
                        <label for="rptDesde" class="block text-xs text-slate-400 mb-1">Fecha inicial</label>
                        <input type="date" id="rptDesde" value="<?= date('Y-m-01') ?>"
                               class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    </div>
                    <div>
                        <label for="rptHasta" class="block text-xs text-slate-400 mb-1">Fecha final</label>
                        <input type="date" id="rptHasta" value="<?= date('Y-m-d') ?>"
                               class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    </div>
                    <div>
                        <label for="rptEstado" class="block text-xs text-slate-400 mb-1">Estado del pago</label>
                        <select id="rptEstado"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                            <option value="">Todos</option>
                            <option value="pagado">Pagados</option>
                            <option value="pendiente">Pendientes</option>
                            <option value="mora">En mora</option>
                        </select>
                    </div>
                    <button onclick="descargarReportePeriodo()"
                            class="w-full flex items-center justify-center gap-2 bg-slate-100 hover:bg-slate-200 text-slate-700 py-2.5 rounded-xl text-sm font-medium transition">
                        <i class="fa-solid fa-download text-primary"></i> Descargar
                    </button>
                </div>
            </div>

            <!-- Col 2: Por alcance -->
            <div>
                <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-3">Pagos recibidos por alcance</p>
                <div class="space-y-2 mb-4">
                    <?php
                    $alcances = [
                        'todos' => 'Todos los apartamentos',
                        'torre' => 'Por torre',
                        'apto'  => 'Apartamento individual',
                    ];
                    foreach ($alcances as $val => $lbl): ?>
                    <label class="flex items-center gap-2.5 cursor-pointer group">
                        <div class="relative">
                            <input type="radio" name="rptAlcance" value="<?= $val ?>"
                                   <?= $val === 'todos' ? 'checked' : '' ?>
                                   class="sr-only peer">
                            <div class="w-4 h-4 rounded-full border-2 border-slate-300 peer-checked:border-primary peer-checked:bg-primary transition flex items-center justify-center">
                                <div class="w-1.5 h-1.5 rounded-full bg-white"></div>
                            </div>
                        </div>
                        <span class="text-sm text-slate-600"><?= $lbl ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <a href="<?= BASE_URL ?>views/contador/reporte.php"
                   class="w-full flex items-center justify-center gap-2 bg-slate-100 hover:bg-slate-200 text-slate-700 py-2.5 rounded-xl text-sm font-medium transition">
                    <i class="fa-solid fa-chart-bar text-primary"></i> Generar reporte
                </a>
            </div>

            <!-- Col 3: Estado por apartamento -->
            <div>
                <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-3">Estado de cartera por apartamento</p>
                <div class="space-y-3">
                    <div>
                        <label for="rptTorre" class="block text-xs text-slate-400 mb-1">Torre</label>
                        <select id="rptTorre" onchange="cargarAptosReporte(this.value)"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                            <option value="">Seleccione torre</option>
                            <?php foreach ($torres as $t): ?>
                            <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="rptApto" class="block text-xs text-slate-400 mb-1">Apartamento</label>
                        <select id="rptApto"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                            <option value="">Seleccione apto</option>
                        </select>
                    </div>
                    <div class="space-y-2">
                        <label class="flex items-center justify-between">
                            <span class="text-xs text-slate-600">Incluir historial de pagos</span>
                            <div class="relative">
                                <input type="checkbox" id="chkHistorial" checked class="sr-only peer">
                                <div class="w-9 h-5 bg-slate-200 peer-checked:bg-primary rounded-full transition cursor-pointer"></div>
                                <div class="absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow peer-checked:translate-x-4 transition pointer-events-none"></div>
                            </div>
                        </label>
                        <label class="flex items-center justify-between">
                            <span class="text-xs text-slate-600">Incluir cobros pendientes</span>
                            <div class="relative">
                                <input type="checkbox" id="chkPendientes" checked class="sr-only peer">
                                <div class="w-9 h-5 bg-slate-200 peer-checked:bg-primary rounded-full transition cursor-pointer"></div>
                                <div class="absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow peer-checked:translate-x-4 transition pointer-events-none"></div>
                            </div>
                        </label>
                    </div>
                    <a href="<?= BASE_URL ?>views/contador/exportar.php?format=csv&desde=<?= date('Y-01-01') ?>&hasta=<?= date('Y-m-d') ?>"
                       id="btnDescargaEstado"
                       class="w-full flex items-center justify-center gap-2 bg-slate-100 hover:bg-slate-200 text-slate-700 py-2.5 rounded-xl text-sm font-medium transition">
                        <i class="fa-solid fa-download text-primary"></i> Descargar estado
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- ═══ TIPOS DE MULTA ═══ -->
    <details class="bg-white rounded-2xl shadow-sm border border-slate-100 mb-5 group">
        <summary class="px-5 py-3.5 flex items-center justify-between cursor-pointer list-none select-none">
            <div class="flex items-center gap-2 text-sm font-medium text-slate-700">
                <i class="fa-solid fa-gavel text-warning"></i> Tipos de multa
                <span class="text-xs font-normal text-slate-400">(<?= count($tiposMulta) ?> registrados)</span>
            </div>
            <i class="fa-solid fa-chevron-down text-slate-400 text-xs transition-transform group-open:rotate-180"></i>
        </summary>
        <div class="px-5 pb-5 border-t border-slate-100 pt-4">
            <div class="flex flex-wrap gap-2 mb-4">
                <?php foreach ($tiposMulta as $c): ?>
                <span class="bg-warning/10 text-warning text-xs font-medium px-3 py-1.5 rounded-full flex items-center gap-1.5">
                    <i class="fa-solid fa-gavel text-[10px]"></i>
                    <?= htmlspecialchars($c['nombre']) ?>
                    <?php if ($c['valor_defecto'] !== null): ?>
                    · <span class="font-semibold">$<?= number_format((float)$c['valor_defecto'], 0, ',', '.') ?></span>
                    <?php endif; ?>
                    <button type="button"
                            onclick="abrirEditarMulta(<?= $c['id'] ?>, <?= htmlspecialchars(json_encode($c['nombre'])) ?>, <?= $c['valor_defecto'] !== null ? (float)$c['valor_defecto'] : 'null' ?>)"
                            class="ml-0.5 hover:text-amber-700 transition" title="Editar">
                        <i class="fa-solid fa-pen text-[10px]"></i>
                    </button>
                </span>
                <?php endforeach; ?>
                <?php if (empty($tiposMulta)): ?>
                <p class="text-xs text-slate-400">Sin tipos de multa registrados.</p>
                <?php endif; ?>
            </div>
            <form method="POST" action="<?= BASE_URL ?>routes/facturas.php" class="flex gap-2 flex-wrap">
                <input type="hidden" name="action" value="agregar_tipo_multa">
                <?= Auth::campoCsrf() ?>
                <input type="text" name="nombre_multa" required maxlength="80"
                       aria-label="Nombre del tipo de multa"
                       placeholder="Nombre del tipo de multa…"
                       class="flex-1 min-w-[200px] px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-warning/40">
                <input type="number" name="valor_multa" min="1" step="0.01"
                       aria-label="Valor por defecto del tipo de multa ($)"
                       placeholder="Valor ($)"
                       class="w-36 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-warning/40">
                <button type="submit"
                        class="px-4 py-2 bg-warning text-white text-sm font-medium rounded-xl hover:bg-amber-500 transition whitespace-nowrap">
                    <i class="fa-solid fa-plus mr-1"></i> Agregar tipo
                </button>
            </form>
        </div>
    </details>

    <!-- ═══ TABLA DE FACTURAS ═══ -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between flex-wrap gap-3">
            <div>
                <h2 class="font-bold text-dark">Facturas activas</h2>
                <p class="text-xs text-slate-400 mt-0.5">Últimas 100 · sin archivar</p>
            </div>
            <div class="flex gap-2 flex-wrap">
                <?php foreach ([''=>'Todas','pagado'=>'Pagadas','pendiente'=>'Pendientes','mora'=>'En mora'] as $v=>$l): ?>
                <a href="?estado=<?= $v ?>"
                   class="text-xs px-3 py-1.5 rounded-lg font-medium transition
                          <?= $filtro === $v ? 'bg-primary text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' ?>">
                    <?= $l ?>
                </a>
                <?php endforeach; ?>
                <button onclick="toggleModal('modalCrearFactura')"
                        class="text-xs px-3 py-1.5 rounded-lg bg-primary/10 text-primary hover:bg-primary/20 font-medium transition">
                    <i class="fa-solid fa-plus mr-1"></i> Nueva
                </button>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-400 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-4 py-3 text-left font-medium">Residente</th>
                        <th class="px-4 py-3 text-left font-medium">Unidad</th>
                        <th class="px-4 py-3 text-left font-medium">Concepto</th>
                        <th class="px-4 py-3 text-left font-medium">Período</th>
                        <th class="px-4 py-3 text-left font-medium">Vence</th>
                        <th class="px-4 py-3 text-left font-medium">Pagada</th>
                        <th class="px-4 py-3 text-right font-medium">Total</th>
                        <th class="px-4 py-3 text-right font-medium">Mora</th>
                        <th class="px-4 py-3 text-center font-medium">Estado</th>
                        <th class="px-4 py-3 text-center font-medium">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    <?php if (empty($facturas)): ?>
                    <tr><td colspan="10" class="px-5 py-12 text-center text-slate-400">
                        <i class="fa-solid fa-inbox text-3xl mb-2 block"></i>Sin facturas registradas.
                    </td></tr>
                    <?php endif; ?>
                    <?php foreach ($facturas as $f):
                        $badge = match($f['estado']) {
                            'pagado'  => 'bg-green-100 text-green-700',
                            'mora'    => 'bg-red-100 text-red-700',
                            default   => 'bg-yellow-100 text-yellow-700',
                        };
                    ?>
                    <tr class="hover:bg-slate-50 transition">
                        <td class="px-4 py-3 font-medium text-dark text-sm"><?= htmlspecialchars($f['nombre'].' '.$f['apellido']) ?></td>
                        <td class="px-4 py-3 text-slate-500 text-xs"><?= htmlspecialchars($f['torre'].' – '.$f['apartamento']) ?></td>
                        <td class="px-4 py-3">
                            <?php $concBadge = match(true) {
                                str_contains(strtolower($f['concepto']),'multa') => 'bg-warning/10 text-warning',
                                str_contains(strtolower($f['concepto']),'parqueadero') => 'bg-indigo-50 text-indigo-600',
                                default => 'bg-slate-100 text-slate-600',
                            }; ?>
                            <span class="<?= $concBadge ?> text-xs font-medium px-2 py-1 rounded-full">
                                <?= htmlspecialchars($f['concepto']) ?>
                            </span>
                        </td>
                        <td class="px-4 py-3 text-slate-500 text-xs"><?= date('M Y', strtotime($f['periodo'])) ?></td>
                        <td class="px-4 py-3 text-slate-500 text-xs"><?= date('d/m/Y', strtotime($f['fecha_limite'])) ?></td>
                        <td class="px-4 py-3 text-xs <?= !empty($f['fecha_pago']) ? 'text-green-600 font-medium' : 'text-slate-300' ?>"><?= !empty($f['fecha_pago']) ? date('d/m/Y', strtotime($f['fecha_pago'])) : '—' ?></td>
                        <td class="px-4 py-3 text-right font-bold text-dark">$<?= number_format($f['total'],0,',','.') ?></td>
                        <td class="px-4 py-3 text-right <?= $f['mora_acumulada'] > 0 ? 'text-red-600 font-medium' : 'text-slate-300' ?>">
                            $<?= number_format($f['mora_acumulada'],0,',','.') ?>
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="<?= $badge ?> text-xs font-medium px-2.5 py-1 rounded-full capitalize"><?= $f['estado'] ?></span>
                        </td>
                        <td class="px-4 py-3 text-center">
                            <div class="flex items-center justify-center gap-1">
                                <button onclick="abrirEditarFactura(<?= htmlspecialchars(json_encode($f)) ?>)"
                                        class="text-xs px-2.5 py-1 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 transition" title="Editar">
                                    <i class="fa-solid fa-pen-to-square"></i>
                                </button>
                                <form method="POST" action="<?= BASE_URL ?>routes/facturas.php"
                                      onsubmit="return confirm('¿Eliminar esta factura?')">
                                    <input type="hidden" name="action"     value="eliminar">
                                    <input type="hidden" name="factura_id" value="<?= $f['id'] ?>">
                                    <?= Auth::campoCsrf() ?>
                                    <button class="text-xs px-2.5 py-1 rounded-lg bg-red-50 text-red-500 hover:bg-red-100 transition">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                                <?php if ($f['estado'] !== 'pagado'): ?>
                                <form method="POST" action="<?= BASE_URL ?>routes/facturas.php">
                                    <input type="hidden" name="action"     value="mora">
                                    <input type="hidden" name="factura_id" value="<?= $f['id'] ?>">
                                    <?= Auth::campoCsrf() ?>
                                    <button class="text-xs px-2.5 py-1 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 transition">Mora</button>
                                </form>
                                <form method="POST" action="<?= BASE_URL ?>routes/facturas.php"
                                      onsubmit="return confirm('¿Marcar como pagado?')">
                                    <input type="hidden" name="action"     value="marcar_pagado">
                                    <input type="hidden" name="factura_id" value="<?= $f['id'] ?>">
                                    <?= Auth::campoCsrf() ?>
                                    <button class="text-xs px-2.5 py-1 rounded-lg bg-green-50 text-green-700 hover:bg-green-100 transition">Pagado</button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<?php if ($puedeConfigurar): ?>
<!-- ═══ MODAL CONFIGURACIÓN FINANCIERA ═══ -->
<div id="modalConfigFinanciera" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between p-6 border-b border-slate-100">
            <h3 class="font-bold text-dark text-lg">Configuración financiera</h3>
            <button onclick="toggleModal('modalConfigFinanciera')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form method="POST" action="<?= BASE_URL ?>routes/facturas.php">
        <input type="hidden" name="action" value="actualizar_config_financiera">
        <?= Auth::campoCsrf() ?>
        <div class="p-6 space-y-5">
            <!-- Días para entrar en mora (fecha límite) -->
            <div class="pb-4 border-b border-slate-100">
                <label for="pDiasPago" class="block text-xs font-semibold text-slate-600 mb-2">
                    <i class="fa-solid fa-calendar-days text-primary mr-1"></i>Días para entrar en mora (fecha límite de las facturas)
                </label>
                <div class="flex gap-2 items-center">
                    <input id="pDiasPago" type="number" name="parametros[dias_pago]" value="<?= $diasPago ?>" min="1" max="365" required
                           class="w-28 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <span class="text-sm text-slate-400">días · actual: <strong><?= $diasPago ?> días</strong></span>
                </div>
                <p class="text-xs text-slate-400 mt-1">
                    <i class="fa-solid fa-circle-info mr-1"></i>
                    Las facturas generadas automáticamente vencen <strong><?= $diasPago ?> día(s)</strong> después de su fecha de creación.
                    Pasada esa fecha, la factura entra en mora.
                </p>
            </div>
            <!-- Descuento puntual -->
            <div class="pb-4 border-b border-slate-100">
                <p class="block text-xs font-semibold text-slate-600 mb-2">
                    <i class="fa-solid fa-tag text-green-500 mr-1"></i>Descuento por pago puntual
                </p>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="pDiasDescuento" class="block text-xs text-slate-500 mb-1">Días plazo para descuento</label>
                        <input id="pDiasDescuento" type="number" name="parametros[dias_descuento_puntual]" value="<?= $diasDescuento ?>" min="0" max="60" required
                               class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    </div>
                    <div>
                        <label for="pMontoDescuento" class="block text-xs text-slate-500 mb-1">Monto a descontar ($)</label>
                        <input id="pMontoDescuento" type="number" name="parametros[descuento_puntual]" value="<?= $montoDescuento ?>" min="0" step="0.01" required
                               class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    </div>
                </div>
            </div>
            <!-- Cuota admin -->
            <div class="pb-4 border-b border-slate-100">
                <label for="pCargoAdmin" class="block text-xs font-semibold text-slate-600 mb-2">
                    <i class="fa-solid fa-building text-primary mr-1"></i>Cuota de administración mensual ($)
                </label>
                <input id="pCargoAdmin" type="number" name="parametros[cargo_administracion]" value="<?= $cargoAdmin ?>" min="0" step="0.01" required
                       class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <p class="text-xs text-slate-400 mt-1">Actual: $<?= number_format($cargoAdmin,0,',','.') ?>/mes</p>
            </div>
            <!-- Mora -->
            <div class="pb-4 border-b border-slate-100 grid grid-cols-2 gap-4">
                <div>
                    <label for="pTasaMora" class="block text-xs font-semibold text-slate-600 mb-2">Tasa mora mensual (decimal)</label>
                    <input id="pTasaMora" type="number" name="parametros[tasa_interes_mora]" value="<?= $tasaInteresMora ?>" min="0" max="1" step="0.0001" required
                           class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <p class="text-xs text-slate-400 mt-1">Actual: <?= number_format($tasaInteresMora*100,2) ?>%</p>
                </div>
                <div>
                    <label for="pTopeLegal" class="block text-xs font-semibold text-slate-600 mb-2">Tope legal diario (decimal)</label>
                    <input id="pTopeLegal" type="number" name="parametros[tope_legal_mora]" value="<?= $topeLegal ?>" min="0" max="1" step="0.0001" required
                           class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <p class="text-xs text-slate-400 mt-1">Actual: <?= number_format($topeLegal*100,3) ?>%</p>
                </div>
            </div>
            <!-- Parqueadero -->
            <div>
                <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-3">
                    <i class="fa-solid fa-square-parking text-primary mr-1"></i>Tarifas de parqueadero
                </p>
                <div class="grid grid-cols-3 gap-4">
                    <div>
                        <label for="pCargoCarro" class="block text-xs text-slate-500 mb-1"><i class="fa-solid fa-car mr-1"></i>Carro ($/mes)</label>
                        <input id="pCargoCarro" type="number" name="parametros[cargo_parqueadero_carro]" value="<?= $tarifaCarro ?>" min="0" step="0.01" required
                               class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    </div>
                    <div>
                        <label for="pCargoMoto" class="block text-xs text-slate-500 mb-1"><i class="fa-solid fa-motorcycle mr-1"></i>Moto ($/mes)</label>
                        <input id="pCargoMoto" type="number" name="parametros[cargo_parqueadero_moto]" value="<?= $tarifaMoto ?>" min="0" step="0.01" required
                               class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    </div>
                    <div>
                        <label for="pCargoAmbos" class="block text-xs text-slate-500 mb-1">Carro + Moto ($/mes)</label>
                        <input id="pCargoAmbos" type="number" name="parametros[cargo_parqueadero_ambos]" value="<?= $tarifaAmbos ?>" min="0" step="0.01" required
                               class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    </div>
                </div>
            </div>
        </div>
        <div class="px-6 pb-6">
            <button type="submit"
                    class="w-full py-2.5 bg-primary hover:bg-blue-500 text-white font-semibold text-sm rounded-xl transition shadow-sm shadow-primary/20">
                <i class="fa-solid fa-floppy-disk mr-1.5"></i> Guardar configuración
            </button>
        </div>
        </form>
        <?php if ($esIngeniero): ?>
        <div class="px-6 pb-6 pt-2 border-t border-slate-100">
            <form method="POST" action="<?= BASE_URL ?>routes/facturas.php">
                <input type="hidden" name="action" value="actualizar_cargo_gestion_sistema">
                <?= Auth::campoCsrf() ?>
                <label for="pCargoGestionSistema" class="block text-xs font-semibold text-slate-600 mb-2">
                    <i class="fa-solid fa-gear text-primary mr-1"></i>Cargo de gestión del sistema ($/factura)
                </label>
                <div class="flex gap-2 items-center">
                    <input id="pCargoGestionSistema" type="number" name="valor" value="<?= $cargoGestionSistema ?>" min="0" step="0.01" required
                           class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <button type="submit"
                            class="px-4 py-2 bg-dark hover:bg-slate-700 text-white text-sm font-medium rounded-xl transition whitespace-nowrap">
                        Actualizar
                    </button>
                </div>
                <p class="text-xs text-slate-400 mt-1">Actual: $<?= number_format($cargoGestionSistema,0,',','.') ?>/factura</p>
            </form>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- ═══ MODAL EDITAR FACTURA ═══ -->
<div id="modalEditarFactura" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg p-6 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">Editar factura</h3>
            <button onclick="toggleModal('modalEditarFactura')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form method="POST" action="<?= BASE_URL ?>routes/facturas.php" class="space-y-4">
            <input type="hidden" name="action" value="editar">
            <input type="hidden" name="id" id="editFacturaId">
            <?= Auth::campoCsrf() ?>
            <div class="bg-slate-50 rounded-xl px-4 py-3 text-sm text-slate-600">
                <p class="text-xs font-semibold text-slate-400 uppercase mb-1">Residente · Unidad</p>
                <p id="editFacturaResidente" class="font-medium text-dark"></p>
            </div>
            <div>
                <label for="editConceptoId" class="block text-xs font-medium text-slate-600 mb-1">Concepto *</label>
                <select name="concepto_id" id="editConceptoId" required
                        class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <?php foreach ($conceptos as $c): ?>
                    <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['nombre']) ?> (<?= $tipoLabel[$c['tipo']] ?? ucfirst($c['tipo']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label for="editMontoBase" class="block text-xs font-medium text-slate-600 mb-1">Valor del cobro * ($)</label>
                    <input type="number" name="monto_base" id="editMontoBase" required min="1" step="0.01"
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
                <div>
                    <p class="block text-xs font-medium text-slate-600 mb-1">Cargo gestión ($)</p>
                    <p id="editCargoGestionDisplay" class="px-3 py-2.5 border border-slate-100 bg-slate-50 rounded-xl text-sm text-slate-500 font-medium">—</p>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label for="editPeriodo" class="block text-xs font-medium text-slate-600 mb-1">Período *</label>
                    <input type="month" name="periodo" id="editPeriodo" required
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
                <div>
                    <label for="editFechaLimite" class="block text-xs font-medium text-slate-600 mb-1">Fecha límite *</label>
                    <input type="date" name="fecha_limite" id="editFechaLimite" required
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
            </div>
            <div>
                <label for="editEstado" class="block text-xs font-medium text-slate-600 mb-1">Estado</label>
                <select name="estado" id="editEstado"
                        class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="pendiente">Pendiente</option>
                    <option value="mora">En mora</option>
                    <option value="pagado">Pagado</option>
                </select>
            </div>
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="toggleModal('modalEditarFactura')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50 transition">Cancelar</button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition">Guardar cambios</button>
            </div>
        </form>
    </div>
</div>

<!-- ═══ MODAL NUEVA FACTURA ═══ -->
<div id="modalCrearFactura" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg p-6 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">Nueva factura individual</h3>
            <button onclick="toggleModal('modalCrearFactura')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form method="POST" action="<?= BASE_URL ?>routes/facturas.php" class="space-y-4">
            <input type="hidden" name="action" value="crear">
            <?= Auth::campoCsrf() ?>
            <div>
                <label for="selectConcepto" class="block text-xs font-medium text-slate-600 mb-1">Concepto *</label>
                <select name="concepto_id" id="selectConcepto" required onchange="filtrarResidentesPorConcepto(this)"
                        class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">— Tipo de cobro —</option>
                    <?php foreach ($conceptos as $c): ?>
                    <option value="<?= $c['id'] ?>" data-tipo="<?= $c['tipo'] ?>"
                            data-valor="<?= $c['valor_defecto'] !== null ? (float)$c['valor_defecto'] : '' ?>">
                        <?= htmlspecialchars($c['nombre']) ?> (<?= $tipoLabel[$c['tipo']] ?? ucfirst($c['tipo']) ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="selectResidente" class="block text-xs font-medium text-slate-600 mb-1">Residente *</label>
                <select name="usuario_id" id="selectResidente" required onchange="autoApartamento(this)"
                        class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">— Selecciona un residente —</option>
                    <?php foreach ($residentes as $res): ?>
                    <option value="<?= $res['id'] ?>" data-apto="<?= $res['apartamento_id'] ?? '' ?>">
                        <?= htmlspecialchars($res['nombre'].' '.$res['apellido']) ?>
                        <?= $res['torre_nombre'] ? ' ('.$res['torre_nombre'].' – Apto '.$res['numero_apto'].')' : '' ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="selectApartamento" class="block text-xs font-medium text-slate-600 mb-1">Apartamento *</label>
                <select name="apartamento_id" id="selectApartamento" required
                        class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">— Selecciona o auto-completa —</option>
                    <?php foreach ($apartamentos as $a): ?>
                    <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['torre'].' – Apto '.$a['numero']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label for="crearMontoBase" class="block text-xs font-medium text-slate-600 mb-1">Valor del cobro * ($)</label>
                    <input type="number" name="monto_base" id="crearMontoBase" required min="1" step="0.01"
                           placeholder="Ej: 350000"
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <p id="avisoValorMulta" class="hidden text-xs text-warning mt-1">
                        <i class="fa-solid fa-circle-info"></i> Pre-llenado con valor por defecto.
                    </p>
                </div>
                <div>
                    <p class="block text-xs font-medium text-slate-600 mb-1">Cargo gestión ($)</p>
                    <p class="px-3 py-2.5 border border-slate-100 bg-slate-50 rounded-xl text-sm text-slate-500 font-medium">$1.000</p>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label for="crearPeriodo" class="block text-xs font-medium text-slate-600 mb-1">Período *</label>
                    <input id="crearPeriodo" type="month" name="periodo" required value="<?= date('Y-m') ?>"
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
                <div>
                    <label for="crearFechaLimite" class="block text-xs font-medium text-slate-600 mb-1">Fecha límite *</label>
                    <input id="crearFechaLimite" type="date" name="fecha_limite" required value="<?= date('Y-m-t') ?>"
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
            </div>
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="toggleModal('modalCrearFactura')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50 transition">Cancelar</button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition">Crear factura</button>
            </div>
        </form>
    </div>
</div>

<!-- ═══ MODAL EDITAR MULTA ═══ -->
<div id="modalEditarMulta" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">Editar tipo de multa</h3>
            <button onclick="toggleModal('modalEditarMulta')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form method="POST" action="<?= BASE_URL ?>routes/facturas.php" class="space-y-4">
            <input type="hidden" name="action" value="editar_tipo_multa">
            <input type="hidden" name="concepto_id" id="editMultaId">
            <?= Auth::campoCsrf() ?>
            <div>
                <label for="editMultaNombre" class="block text-xs font-medium text-slate-600 mb-1">Nombre *</label>
                <input type="text" name="nombre_multa" id="editMultaNombre" required maxlength="80"
                       class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-warning/40">
            </div>
            <div>
                <label for="editMultaValor" class="block text-xs font-medium text-slate-600 mb-1">Precio por defecto ($)</label>
                <input type="number" name="valor_multa" id="editMultaValor" min="1" step="0.01" placeholder="Opcional"
                       class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-warning/40">
            </div>
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="toggleModal('modalEditarMulta')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50 transition">Cancelar</button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-warning text-white font-semibold text-sm hover:bg-amber-500 transition">
                    <i class="fa-solid fa-floppy-disk mr-1"></i> Guardar
                </button>
            </div>
        </form>
    </div>
</div>

<script>
const BASE_URL = '<?= addslashes(BASE_URL) ?>';

// Modales
['modalCrearFactura','modalEditarFactura','modalEditarMulta','modalConfigFinanciera'].forEach(id => {
    document.getElementById(id)?.addEventListener('click', e => { if (e.target === document.getElementById(id)) toggleModal(id); });
});

// Editar factura
function abrirEditarFactura(f) {
    const el = document.getElementById('editFacturaId');
    if (!el) return;
    el.value = f.id;
    setVal('editConceptoId',  f.concepto_id);
    setVal('editMontoBase',   f.monto_base);
    setVal('editPeriodo',     f.periodo.substring(0, 7));
    setVal('editFechaLimite', f.fecha_limite);
    setVal('editEstado',      f.estado);
    setTxt('editCargoGestionDisplay', '$' + parseFloat(f.cargo_gestion).toLocaleString('es-CO'));
    setTxt('editFacturaResidente',    f.nombre + ' ' + f.apellido + ' · ' + f.torre + ' – Apto ' + f.apartamento);
    toggleModal('modalEditarFactura');
}

// Nueva factura modal
function filtrarResidentesPorConcepto(sel) {
    const opt   = sel.options[sel.selectedIndex];
    const valor = opt?.dataset.valor ?? '';
    const aviso = document.getElementById('avisoValorMulta');
    const monto = document.getElementById('crearMontoBase');
    if (!aviso || !monto) return;
    if (opt?.dataset.tipo === 'multa' && valor) {
        monto.value = valor;
        aviso.classList.remove('hidden');
    } else {
        aviso.classList.add('hidden');
    }
}
function autoApartamento(sel) {
    const aptoId = sel.options[sel.selectedIndex].dataset.apto;
    if (aptoId) setVal('selectApartamento', aptoId);
}

// Editar multa
function abrirEditarMulta(id, nombre, valor) {
    const el = document.getElementById('editMultaId');
    if (!el) return;
    el.value = id;
    setVal('editMultaNombre', nombre);
    setVal('editMultaValor',  valor !== null ? valor : '');
    toggleModal('modalEditarMulta');
}

// ── Agregar cobro: alcance dinámico ──
function cambiarAlcance(val) {
    document.getElementById('selectorTorre')?.classList.toggle('hidden', val !== 'torre');
    document.getElementById('selectorApto')?.classList.toggle('hidden', val !== 'apto');
}

function cargarAptosCobro(torreId) {
    // En una mejora futura se cargarían vía AJAX; por ahora navega al filtro
}

function cargarResidentesCobro(torreId) {
    const sel = document.getElementById('residenteCobro');
    if (!sel) return;
    Array.from(sel.options).forEach(opt => {
        if (opt.value === '') { opt.hidden = false; return; }
        const torre = document.getElementById('torreIdApto');
        opt.hidden = torreId ? opt.dataset.torre !== torre?.options[torre?.selectedIndex]?.text : false;
    });
    sel.value = '';
    setVal('aptoCobro', '');
}

document.getElementById('residenteCobro')?.addEventListener('change', function() {
    const opt = this.options[this.selectedIndex];
    setVal('aptoCobro', opt.dataset.apto ?? '');
});

// Pre-llenar monto si el concepto tiene valor por defecto
document.getElementById('formNuevoCobro')?.querySelector('[name="concepto_id"]')?.addEventListener('change', function() {
    const val = this.options[this.selectedIndex]?.dataset.valor;
    if (val) setVal('montoCobro', val);
});

// ── Reportes: descargar CSV por periodo ──
function descargarReportePeriodo() {
    const desde  = document.getElementById('rptDesde')?.value ?? '';
    const hasta  = document.getElementById('rptHasta')?.value ?? '';
    const estado = document.getElementById('rptEstado')?.value ?? '';
    let url = BASE_URL + 'views/contador/exportar.php?format=csv&desde=' + desde + '&hasta=' + hasta;
    if (estado) url += '&estado=' + estado;
    window.location.href = url;
}

// ── Reporte: cargar aptos según torre ──
function cargarAptosReporte(torreId) {
    const sel = document.getElementById('rptApto');
    if (!sel) return;
    sel.innerHTML = '<option value="">Seleccione apto</option>';
    if (!torreId) return;
    // Filtrar desde los apartamentos ya cargados en JS
    const aptos = <?= json_encode(array_map(fn($a) => ['id'=>$a['id'],'numero'=>$a['numero'],'torre_id'=>$a['torre_id']], $apartamentos)) ?>;
    aptos.filter(a => a.torre_id == torreId).forEach(a => {
        const opt = document.createElement('option');
        opt.value = a.id;
        opt.textContent = 'Apto ' + a.numero;
        sel.appendChild(opt);
    });
}
</script>

</div></body></html>
