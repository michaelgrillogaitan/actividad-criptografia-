<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/FacturaModel.php';
require_once __DIR__ . '/../../models/UsuarioModel.php';
require_once __DIR__ . '/../../models/AuditoriaModel.php';

Auth::requerir('administrador');

$fm      = new FacturaModel();
$fm->actualizarMora();
$um      = new UsuarioModel();
$auditoria = new AuditoriaModel();
$resumen = $fm->getResumenGlobal();

$residentes  = $um->getResidentes();
$apartamentos = $um->getApartamentos();
$conceptos   = $fm->getConceptosFacturables();

$stats  = ['pagado' => 0, 'pendiente' => 0, 'mora' => 0];
$montos = ['pagado' => 0, 'pendiente' => 0, 'mora' => 0];
foreach ($resumen as $r) {
    $stats[$r['estado']]  = $r['total'];
    $montos[$r['estado']] = $r['monto_total'];
}

$db     = Database::getConnection();
$filtro = filter_input(INPUT_GET, 'estado', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
$sql    = "SELECT f.*, cc.nombre AS concepto, u.nombre, u.apellido,
                  t.nombre AS torre, a.numero AS apartamento
           FROM facturas f
           JOIN conceptos_cobro cc ON cc.id = f.concepto_id
           JOIN usuarios u         ON u.id  = f.usuario_id
           JOIN apartamentos a     ON a.id  = f.apartamento_id
           JOIN torres t           ON t.id  = a.torre_id
           WHERE f.status_archivado = 0" .
           ($filtro ? " AND f.estado = " . $db->quote($filtro) : '') .
           " ORDER BY f.creado_en DESC LIMIT 100";
$facturas = $db->query($sql)->fetchAll();

$tasaInteresMora   = $fm->getParametro('tasa_interes_mora');
$topeLegal         = $fm->getParametro('tope_legal_mora');
$tarifaCarro       = $fm->getParametro('cargo_parqueadero_carro');
$tarifaMoto        = $fm->getParametro('cargo_parqueadero_moto');
$tarifaAmbos       = $fm->getParametro('cargo_parqueadero_ambos');
$cargoAdmin        = $fm->getParametro('cargo_administracion');
$diasPago          = (int) ($fm->getParametro('dias_pago') ?: 30);

// Generación automática según día de cobro de cada titular
try { $autoAdmin   = $fm->generarMesAutomatico();        } catch (PDOException) { $autoAdmin   = 0; }
try { $autoParqueo = $fm->generarParqueaderoAutomatico(); } catch (PDOException) { $autoParqueo = 0; }
if ($autoAdmin   > 0) $auditoria->registrar(null, 'cobro_automatico_administracion', 'facturas', null, null, (float)$autoAdmin);
if ($autoParqueo > 0) $auditoria->registrar(null, 'cobro_automatico_parqueadero',    'facturas', null, null, (float)$autoParqueo);
if (($autoAdmin + $autoParqueo) > 0 && empty($_SESSION['success'])) {
    $partes = [];
    if ($autoAdmin   > 0) $partes[] = "{$autoAdmin} factura(s) de administración";
    if ($autoParqueo > 0) $partes[] = "{$autoParqueo} cobro(s) de parqueadero";
    $_SESSION['success'] = 'Generación automática (' . date('d/m/Y') . '): ' . implode(' y ', $partes) . '.';
    $resumen = $fm->getResumenGlobal();
    foreach (['pagado','pendiente','mora'] as $e) { $stats[$e] = 0; $montos[$e] = 0; }
    foreach ($resumen as $r) { $stats[$r['estado']] = $r['total']; $montos[$r['estado']] = $r['monto_total']; }
    $facturas = $db->query($sql)->fetchAll();
}

$pageTitle = 'Facturas – Kabash Retail';
?>
<?php include __DIR__ . '/../layouts/head.php'; ?>
<?php include __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-4 sm:p-6 min-h-screen">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Facturas</h1>
            <p class="text-slate-500">Monitor global de cobros y morosidad.</p>
        </div>
        <button onclick="toggleModal('modalCrearFactura')"
                class="bg-primary hover:bg-blue-500 text-white px-4 py-2.5 rounded-xl text-sm font-medium transition shadow-lg shadow-primary/30 flex items-center gap-2">
            <i class="fa-solid fa-file-circle-plus"></i> Nueva factura
        </button>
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

    <!-- KPIs semáforo -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <?php
        $kpis = [
            'pagado'    => ['label' => 'Pagados',    'icon' => 'fa-circle-check',         'bg' => 'bg-success/10', 'text' => 'text-success'],
            'pendiente' => ['label' => 'Pendientes', 'icon' => 'fa-clock',                'bg' => 'bg-warning/10', 'text' => 'text-warning'],
            'mora'      => ['label' => 'En mora',    'icon' => 'fa-triangle-exclamation', 'bg' => 'bg-danger/10',  'text' => 'text-danger'],
        ];
        foreach ($kpis as $est => $k):
        ?>
        <a href="?estado=<?= $est ?>"
           class="bg-white rounded-2xl p-5 shadow-sm border border-slate-100 hover:shadow-md transition flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl <?= $k['bg'] ?> flex items-center justify-center">
                <i class="fa-solid <?= $k['icon'] ?> <?= $k['text'] ?> text-xl"></i>
            </div>
            <div>
                <p class="text-2xl font-black text-dark"><?= $stats[$est] ?></p>
                <p class="text-sm text-slate-500"><?= $k['label'] ?></p>
                <p class="text-xs font-medium <?= $k['text'] ?>">$<?= number_format($montos[$est], 0, ',', '.') ?></p>
            </div>
        </a>
        <?php endforeach; ?>
    </div>

    <!-- Panel de tipos de multa -->
    <details class="bg-white rounded-2xl shadow-sm border border-slate-100 mb-5 group">
        <summary class="px-5 py-3.5 flex items-center justify-between cursor-pointer list-none select-none">
            <div class="flex items-center gap-2 text-sm font-medium text-slate-700">
                <i class="fa-solid fa-gavel text-warning"></i> Tipos de multa
                <span class="text-xs font-normal text-slate-400">(<?= count(array_filter($conceptos, fn($c) => $c['tipo'] === 'multa')) ?> registrados)</span>
            </div>
            <i class="fa-solid fa-chevron-down text-slate-400 text-xs transition-transform group-open:rotate-180"></i>
        </summary>
        <div class="px-5 pb-5 border-t border-slate-100 pt-4">
            <div class="flex flex-wrap gap-2 mb-4">
                <?php foreach ($conceptos as $c): if ($c['tipo'] !== 'multa') continue; ?>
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
                <?php if (empty(array_filter($conceptos, fn($c) => $c['tipo'] === 'multa'))): ?>
                <p class="text-xs text-slate-400">Sin tipos de multa registrados.</p>
                <?php endif; ?>
            </div>
            <form method="POST" action="<?= BASE_URL ?>routes/facturas.php" class="flex gap-2 flex-wrap">
                <input type="hidden" name="action" value="agregar_tipo_multa">
                <input type="text" name="nombre_multa" required maxlength="80"
                       placeholder="Ej: Multa por mascota, Multa por ruido nocturno…"
                       class="flex-1 min-w-[200px] px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-warning/40">
                <input type="number" name="valor_multa" min="1" step="0.01"
                       placeholder="Valor ($)"
                       class="w-36 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-warning/40">
                <button type="submit"
                        class="px-4 py-2 bg-warning text-white text-sm font-medium rounded-xl hover:bg-amber-500 transition whitespace-nowrap">
                    <i class="fa-solid fa-plus mr-1"></i> Agregar tipo
                </button>
            </form>
        </div>
    </details>

    <!-- Configuración financiera -->
    <details class="bg-white rounded-2xl shadow-sm border border-slate-100 mb-5 group">
        <summary class="px-5 py-3.5 flex items-center justify-between cursor-pointer list-none select-none">
            <div class="flex items-center gap-2 text-sm font-medium text-slate-700">
                <i class="fa-solid fa-sliders text-primary"></i> Configuración financiera
                <span class="text-xs font-normal text-slate-400">Mora, tope legal y parqueadero</span>
            </div>
            <i class="fa-solid fa-chevron-down text-slate-400 text-xs transition-transform group-open:rotate-180"></i>
        </summary>
        <div class="px-5 pb-5 border-t border-slate-100 pt-4 space-y-5">

            <!-- Días para pagar -->
            <form method="POST" action="<?= BASE_URL ?>routes/facturas.php" class="pb-4 border-b border-slate-100">
                <input type="hidden" name="action" value="actualizar_parametro">
                <input type="hidden" name="clave"  value="dias_pago">
                <label class="block text-xs font-medium text-slate-600 mb-1">
                    <i class="fa-solid fa-calendar-days text-primary mr-1"></i>Días para pagar la factura
                    <span class="text-slate-400 font-normal ml-1">— a partir de la fecha de generación</span>
                </label>
                <div class="flex gap-2 items-center">
                    <input type="number" name="valor" value="<?= $diasPago ?>" min="1" max="365" required
                           class="w-32 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <span class="text-sm text-slate-400">días</span>
                    <button type="submit"
                            class="px-4 py-2 bg-primary hover:bg-blue-500 text-white text-sm font-medium rounded-xl transition whitespace-nowrap">
                        <i class="fa-solid fa-floppy-disk mr-1"></i> Guardar
                    </button>
                </div>
                <p class="text-xs text-slate-400 mt-1">Actual: <strong><?= $diasPago ?> días</strong> — vence el <?= date('d/m/Y', strtotime("+{$diasPago} days")) ?></p>
            </form>

            <!-- Cargo de gestión fijo -->
            <div class="pb-4 border-b border-slate-100">
                <label class="block text-xs font-medium text-slate-600 mb-1">
                    <i class="fa-solid fa-lock text-slate-400 mr-1"></i>Cargo de gestión por factura ($)
                    <span class="text-slate-400 font-normal ml-1">— valor fijo del sistema, no editable</span>
                </label>
                <p class="w-full px-3 py-2.5 border border-slate-100 bg-slate-50 rounded-xl text-sm text-slate-600 font-semibold inline-block">
                    $1.000
                </p>
            </div>

            <!-- Cuota de administración mensual -->
            <form method="POST" action="<?= BASE_URL ?>routes/facturas.php" class="pb-4 border-b border-slate-100">
                <input type="hidden" name="action" value="actualizar_parametro">
                <input type="hidden" name="clave"  value="cargo_administracion">
                <label class="block text-xs font-medium text-slate-600 mb-1">
                    <i class="fa-solid fa-building text-primary mr-1"></i>Cuota de administración mensual ($)
                    <span class="text-slate-400 font-normal ml-1">— se aplica automáticamente según el día de cobro de cada titular</span>
                </label>
                <div class="flex gap-2">
                    <input type="number" name="valor" value="<?= $cargoAdmin ?>" min="0" step="0.01" required
                           class="flex-1 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <button type="submit"
                            class="px-4 py-2 bg-primary hover:bg-blue-500 text-white text-sm font-medium rounded-xl transition whitespace-nowrap">
                        <i class="fa-solid fa-floppy-disk mr-1"></i> Guardar
                    </button>
                </div>
                <p class="text-xs text-slate-400 mt-1">Actual: $<?= number_format($cargoAdmin, 0, ',', '.') ?>/mes</p>
            </form>

            <!-- Mora -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <form method="POST" action="<?= BASE_URL ?>routes/facturas.php">
                    <input type="hidden" name="action" value="actualizar_parametro">
                    <input type="hidden" name="clave"  value="tasa_interes_mora">
                    <label class="block text-xs font-medium text-slate-600 mb-1">
                        Tasa de interés de mora mensual (decimal)
                        <span class="text-slate-400 font-normal ml-1">Ej: 0.02 = 2%</span>
                    </label>
                    <div class="flex gap-2">
                        <input type="number" name="valor" value="<?= $tasaInteresMora ?>" min="0" max="1" step="0.0001" required
                               class="flex-1 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                        <button type="submit"
                                class="px-4 py-2 bg-primary hover:bg-blue-500 text-white text-sm font-medium rounded-xl transition whitespace-nowrap">
                            <i class="fa-solid fa-floppy-disk mr-1"></i> Guardar
                        </button>
                    </div>
                    <p class="text-xs text-slate-400 mt-1">Actual: <?= number_format($tasaInteresMora * 100, 2) ?>% mensual</p>
                </form>
                <form method="POST" action="<?= BASE_URL ?>routes/facturas.php">
                    <input type="hidden" name="action" value="actualizar_parametro">
                    <input type="hidden" name="clave"  value="tope_legal_mora">
                    <label class="block text-xs font-medium text-slate-600 mb-1">
                        Tope legal diario de mora (decimal)
                        <span class="text-slate-400 font-normal ml-1">Ej: 0.015 = 1.5%</span>
                    </label>
                    <div class="flex gap-2">
                        <input type="number" name="valor" value="<?= $topeLegal ?>" min="0" max="1" step="0.0001" required
                               class="flex-1 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                        <button type="submit"
                                class="px-4 py-2 bg-primary hover:bg-blue-500 text-white text-sm font-medium rounded-xl transition whitespace-nowrap">
                            <i class="fa-solid fa-floppy-disk mr-1"></i> Guardar
                        </button>
                    </div>
                    <p class="text-xs text-slate-400 mt-1">Actual: <?= number_format($topeLegal * 100, 3) ?>% diario</p>
                </form>
            </div>

            <!-- Tarifas de parqueadero -->
            <div class="border-t border-slate-100 pt-4">
                <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-3 flex items-center gap-1.5">
                    <i class="fa-solid fa-square-parking text-primary"></i> Tarifas mensuales de parqueadero
                </p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <form method="POST" action="<?= BASE_URL ?>routes/facturas.php">
                        <input type="hidden" name="action" value="actualizar_parametro">
                        <input type="hidden" name="clave"  value="cargo_parqueadero_carro">
                        <label class="block text-xs font-medium text-slate-600 mb-1">
                            <i class="fa-solid fa-car text-slate-400 mr-1"></i>Tarifa carro ($ / mes)
                        </label>
                        <div class="flex gap-2">
                            <input type="number" name="valor" value="<?= $tarifaCarro ?>" min="0" step="0.01" required
                                   class="flex-1 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                            <button type="submit"
                                    class="px-4 py-2 bg-primary hover:bg-blue-500 text-white text-sm font-medium rounded-xl transition whitespace-nowrap">
                                <i class="fa-solid fa-floppy-disk mr-1"></i> Guardar
                            </button>
                        </div>
                        <p class="text-xs text-slate-400 mt-1">Actual: $<?= number_format($tarifaCarro, 0, ',', '.') ?>/mes</p>
                    </form>
                    <form method="POST" action="<?= BASE_URL ?>routes/facturas.php">
                        <input type="hidden" name="action" value="actualizar_parametro">
                        <input type="hidden" name="clave"  value="cargo_parqueadero_moto">
                        <label class="block text-xs font-medium text-slate-600 mb-1">
                            <i class="fa-solid fa-motorcycle text-slate-400 mr-1"></i>Tarifa moto ($ / mes)
                        </label>
                        <div class="flex gap-2">
                            <input type="number" name="valor" value="<?= $tarifaMoto ?>" min="0" step="0.01" required
                                   class="flex-1 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                            <button type="submit"
                                    class="px-4 py-2 bg-primary hover:bg-blue-500 text-white text-sm font-medium rounded-xl transition whitespace-nowrap">
                                <i class="fa-solid fa-floppy-disk mr-1"></i> Guardar
                            </button>
                        </div>
                        <p class="text-xs text-slate-400 mt-1">Actual: $<?= number_format($tarifaMoto, 0, ',', '.') ?>/mes</p>
                    </form>
                </div>
                <div class="mt-4 pt-4 border-t border-slate-100">
                    <form method="POST" action="<?= BASE_URL ?>routes/facturas.php">
                        <input type="hidden" name="action" value="actualizar_parametro">
                        <input type="hidden" name="clave"  value="cargo_parqueadero_ambos">
                        <label class="block text-xs font-medium text-slate-600 mb-1">
                            <i class="fa-solid fa-car text-slate-400 mr-0.5"></i><i class="fa-solid fa-motorcycle text-slate-400 mr-1"></i>Tarifa carro + moto ($ / mes)
                            <span class="font-normal text-slate-400 ml-1">— se aplica cuando el titular tiene ambos parqueaderos</span>
                        </label>
                        <div class="flex gap-2">
                            <input type="number" name="valor" value="<?= $tarifaAmbos ?>" min="0" step="0.01" required
                                   class="flex-1 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                            <button type="submit"
                                    class="px-4 py-2 bg-primary hover:bg-blue-500 text-white text-sm font-medium rounded-xl transition whitespace-nowrap">
                                <i class="fa-solid fa-floppy-disk mr-1"></i> Guardar
                            </button>
                        </div>
                        <p class="text-xs text-slate-400 mt-1">Actual: $<?= number_format($tarifaAmbos, 0, ',', '.') ?>/mes · Suma individual: $<?= number_format($tarifaCarro + $tarifaMoto, 0, ',', '.') ?>/mes</p>
                    </form>
                </div>
            </div>

        </div>
    </details>

    <!-- Acciones globales -->
    <div class="flex flex-wrap gap-3 mb-5">
        <div class="flex items-center gap-2 bg-primary/5 border border-primary/20 text-primary text-xs px-4 py-2 rounded-xl">
            <i class="fa-solid fa-rotate"></i>
            Las facturas se generan automáticamente en el día de cobro de cada titular
        </div>
        <a href="?estado=" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50 transition">
            Ver todas
        </a>
    </div>

    <!-- Tabla -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-5 py-3 text-left font-medium">Residente</th>
                        <th class="px-5 py-3 text-left font-medium">Unidad</th>
                        <th class="px-5 py-3 text-left font-medium">Concepto</th>
                        <th class="px-5 py-3 text-left font-medium">Período</th>
                        <th class="px-5 py-3 text-left font-medium">Generada</th>
                        <th class="px-5 py-3 text-left font-medium">Vence</th>
                        <th class="px-5 py-3 text-right font-medium">Total</th>
                        <th class="px-5 py-3 text-right font-medium">Mora</th>
                        <th class="px-5 py-3 text-center font-medium">Estado</th>
                        <th class="px-5 py-3 text-center font-medium">Acciones</th>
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
                            'pagado'    => 'bg-green-100 text-green-700',
                            'mora'      => 'bg-red-100 text-red-700',
                            default     => 'bg-yellow-100 text-yellow-700',
                        };
                    ?>
                    <tr class="hover:bg-slate-50 transition">
                        <td class="px-5 py-3 font-medium text-dark"><?= htmlspecialchars($f['nombre'] . ' ' . $f['apellido']) ?></td>
                        <td class="px-5 py-3 text-slate-500 text-xs"><?= htmlspecialchars($f['torre'] . ' – ' . $f['apartamento']) ?></td>
                        <td class="px-5 py-3">
                            <?php
                            $concBadge = match(true) {
                                str_contains(strtolower($f['concepto']), 'multa')       => 'bg-warning/10 text-warning',
                                str_contains(strtolower($f['concepto']), 'parqueadero') => 'bg-indigo-50 text-indigo-600',
                                default => 'bg-slate-100 text-slate-600',
                            };
                            ?>
                            <span class="<?= $concBadge ?> text-xs font-medium px-2 py-1 rounded-full">
                                <?= htmlspecialchars($f['concepto']) ?>
                            </span>
                        </td>
                        <td class="px-5 py-3 text-slate-500"><?= date('M Y', strtotime($f['periodo'])) ?></td>
                        <td class="px-5 py-3 text-slate-500 text-xs whitespace-nowrap">
                            <?= date('d/m/Y', strtotime($f['creado_en'])) ?>
                            <?php if (!empty($f['generada_auto'])): ?>
                            <span class="ml-1 text-[10px] bg-indigo-50 text-indigo-500 px-1.5 py-0.5 rounded font-medium" title="Generada automáticamente">
                                <i class="fa-solid fa-rotate"></i> Auto
                            </span>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3 text-slate-500 text-xs"><?= date('d/m/Y', strtotime($f['fecha_limite'])) ?></td>
                        <td class="px-5 py-3 text-right font-bold text-dark">$<?= number_format($f['total'], 0, ',', '.') ?></td>
                        <td class="px-5 py-3 text-right <?= $f['mora_acumulada'] > 0 ? 'text-red-600 font-medium' : 'text-slate-300' ?>">
                            $<?= number_format($f['mora_acumulada'], 0, ',', '.') ?>
                        </td>
                        <td class="px-5 py-3 text-center">
                            <span class="<?= $badge ?> text-xs font-medium px-2.5 py-1 rounded-full capitalize"><?= $f['estado'] ?></span>
                        </td>
                        <td class="px-5 py-3 text-center">
                            <div class="flex items-center justify-center gap-1.5">
                                <button onclick="abrirEditarFactura(<?= htmlspecialchars(json_encode($f)) ?>)"
                                        class="text-xs px-2.5 py-1 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 transition" title="Editar factura">
                                    <i class="fa-solid fa-pen-to-square"></i>
                                </button>
                                <form method="POST" action="<?= BASE_URL ?>routes/facturas.php"
                                      onsubmit="return confirm('¿Eliminar esta factura? Esta acción no se puede deshacer.')">
                                    <input type="hidden" name="action"     value="eliminar">
                                    <input type="hidden" name="factura_id" value="<?= $f['id'] ?>">
                                    <button class="text-xs px-2.5 py-1 rounded-lg bg-red-50 text-red-500 hover:bg-red-100 transition" title="Eliminar factura">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                                <?php if ($f['estado'] !== 'pagado'): ?>
                                <form method="POST" action="<?= BASE_URL ?>routes/facturas.php">
                                    <input type="hidden" name="action"     value="mora">
                                    <input type="hidden" name="factura_id" value="<?= $f['id'] ?>">
                                    <button class="text-xs px-2.5 py-1 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 transition" title="Aplicar mora">
                                        Mora
                                    </button>
                                </form>
                                <form method="POST" action="<?= BASE_URL ?>routes/facturas.php" onsubmit="return confirm('¿Marcar como pagado?')">
                                    <input type="hidden" name="action"     value="marcar_pagado">
                                    <input type="hidden" name="factura_id" value="<?= $f['id'] ?>">
                                    <button class="text-xs px-2.5 py-1 rounded-lg bg-green-50 text-green-700 hover:bg-green-100 transition">
                                        Pagado
                                    </button>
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

<!-- Modal Editar Factura -->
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
            <input type="hidden" name="id"     id="editFacturaId">

            <!-- Info del residente (solo lectura) -->
            <div class="bg-slate-50 rounded-xl px-4 py-3 text-sm text-slate-600">
                <p class="text-xs font-semibold text-slate-400 uppercase mb-1">Residente · Unidad</p>
                <p id="editFacturaResidente" class="font-medium text-dark"></p>
            </div>

            <!-- Concepto -->
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Concepto *</label>
                <select name="concepto_id" id="editConceptoId" required
                        class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <?php
                    $tipoLabel = ['administracion' => 'Administración', 'multa' => 'Multa'];
                    foreach ($conceptos as $c): ?>
                    <option value="<?= $c['id'] ?>">
                        <?= htmlspecialchars($c['nombre']) ?>
                        (<?= $tipoLabel[$c['tipo']] ?? ucfirst($c['tipo']) ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Montos -->
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Valor del cobro * ($)</label>
                    <input type="number" name="monto_base" id="editMontoBase" required min="1" step="0.01"
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Cargo gestión ($)</label>
                    <p id="editCargoGestionDisplay"
                       class="w-full px-3 py-2.5 border border-slate-100 bg-slate-50 rounded-xl text-sm text-slate-500 font-medium">
                        —
                    </p>
                    <p class="text-xs text-slate-400 mt-1">Valor fijo del sistema, no editable.</p>
                </div>
            </div>

            <!-- Período y fecha límite -->
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Período *</label>
                    <input type="month" name="periodo" id="editPeriodo" required
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Fecha límite *</label>
                    <input type="date" name="fecha_limite" id="editFechaLimite" required
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
            </div>

            <!-- Estado -->
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Estado</label>
                <select name="estado" id="editEstado"
                        class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="pendiente">Pendiente</option>
                    <option value="mora">En mora</option>
                    <option value="pagado">Pagado</option>
                </select>
            </div>

            <div class="flex gap-3 pt-2">
                <button type="button" onclick="toggleModal('modalEditarFactura')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50 transition">
                    Cancelar
                </button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition">
                    Guardar cambios
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Nueva Factura -->
<div id="modalCrearFactura" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg p-6 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">Nueva factura</h3>
            <button onclick="toggleModal('modalCrearFactura')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form method="POST" action="<?= BASE_URL ?>routes/facturas.php" class="space-y-4">
            <input type="hidden" name="action" value="crear">

            <!-- Concepto (primero para filtrar residentes) -->
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Concepto *</label>
                <select name="concepto_id" id="selectConcepto" required onchange="filtrarResidentesPorConcepto(this)"
                        class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">— Tipo de cobro —</option>
                    <?php foreach ($conceptos as $c): ?>
                    <option value="<?= $c['id'] ?>"
                            data-tipo="<?= $c['tipo'] ?>"
                            data-valor="<?= $c['valor_defecto'] !== null ? (float)$c['valor_defecto'] : '' ?>">
                        <?= htmlspecialchars($c['nombre']) ?>
                        (<?= $tipoLabel[$c['tipo']] ?? ucfirst($c['tipo']) ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Residente -->
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Residente *</label>
                <select name="usuario_id" id="selectResidente" required onchange="autoApartamento(this)"
                        class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">— Selecciona un residente —</option>
                    <?php foreach ($residentes as $res): ?>
                    <option value="<?= $res['id'] ?>"
                            data-apto="<?= $res['apartamento_id'] ?? '' ?>"
                            data-tipo="<?= $res['tipo_relacion'] ?? '' ?>">
                        <?= htmlspecialchars($res['nombre'] . ' ' . $res['apellido']) ?>
                        <?php if ($res['torre_nombre']): ?>
                            (<?= htmlspecialchars($res['torre_nombre'] . ' – Apto ' . $res['numero_apto']) ?>)
                        <?php endif; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Apartamento -->
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Apartamento *</label>
                <select name="apartamento_id" id="selectApartamento" required
                        class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">— Selecciona o auto-completa —</option>
                    <?php foreach ($apartamentos as $a): ?>
                    <option value="<?= $a['id'] ?>" data-torre="<?= $a['torre_id'] ?>">
                        <?= htmlspecialchars($a['torre'] . ' – Apto ' . $a['numero']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <p class="text-xs text-slate-400 mt-1">Se completa automáticamente al elegir el residente.</p>
            </div>

            <!-- Monto + cargo gestión -->
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Valor del cobro * ($)</label>
                    <input type="number" name="monto_base" id="crearMontoBase" required min="1" step="0.01"
                           placeholder="Ej: 350000"
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <p id="avisoValorMulta" class="hidden text-xs text-warning mt-1 flex items-center gap-1">
                        <i class="fa-solid fa-circle-info"></i>
                        Se pre-llenó el valor por defecto de esta multa. Puedes ajustarlo.
                    </p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Cargo gestión ($)</label>
                    <p class="w-full px-3 py-2.5 border border-slate-100 bg-slate-50 rounded-xl text-sm text-slate-500 font-medium">
                        $1.000
                    </p>
                    <p class="text-xs text-slate-400 mt-1">Valor fijo del sistema, no editable.</p>
                </div>
            </div>

            <!-- Período y fecha límite -->
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Período *</label>
                    <input type="month" name="periodo" required value="<?= date('Y-m') ?>"
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Fecha límite de pago *</label>
                    <input type="date" name="fecha_limite" required value="<?= date('Y-m-t') ?>"
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
            </div>

            <div class="flex gap-3 pt-2">
                <button type="button" onclick="toggleModal('modalCrearFactura')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50 transition">
                    Cancelar
                </button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition">
                    Crear factura
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Editar Tipo de Multa -->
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
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Nombre *</label>
                <input type="text" name="nombre_multa" id="editMultaNombre" required maxlength="80"
                       class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-warning/40">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Precio por defecto ($)</label>
                <input type="number" name="valor_multa" id="editMultaValor" min="1" step="0.01"
                       placeholder="Opcional"
                       class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-warning/40">
                <p class="text-xs text-slate-400 mt-1">Si se deja vacío, no habrá precio predeterminado.</p>
            </div>
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="toggleModal('modalEditarMulta')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50 transition">
                    Cancelar
                </button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-warning text-white font-semibold text-sm hover:bg-amber-500 transition">
                    <i class="fa-solid fa-floppy-disk mr-1"></i> Guardar cambios
                </button>
            </div>
        </form>
    </div>
</div>


<script>
function toggleModal(id) {
    document.getElementById(id).classList.toggle('hidden');
}

function abrirEditarFactura(f) {
    document.getElementById('editFacturaId').value  = f.id;
    document.getElementById('editConceptoId').value = f.concepto_id;
    document.getElementById('editMontoBase').value  = f.monto_base;
    document.getElementById('editPeriodo').value    = f.periodo.substring(0, 7);
    document.getElementById('editFechaLimite').value = f.fecha_limite;
    document.getElementById('editEstado').value     = f.estado;
    document.getElementById('editCargoGestionDisplay').textContent =
        '$' + parseFloat(f.cargo_gestion).toLocaleString('es-CO');
    document.getElementById('editFacturaResidente').textContent =
        f.nombre + ' ' + f.apellido + ' · ' + f.torre + ' – Apto ' + f.apartamento;
    toggleModal('modalEditarFactura');
}

function filtrarResidentesPorConcepto(conceptoSelect) {
    const opt        = conceptoSelect.options[conceptoSelect.selectedIndex];
    const tipo       = opt?.dataset.tipo ?? '';
    const valor      = opt?.dataset.valor ?? '';
    const avisoVal   = document.getElementById('avisoValorMulta');
    const montoInput = document.getElementById('crearMontoBase');

    if (tipo === 'multa' && valor !== '') {
        montoInput.value = valor;
        avisoVal.classList.remove('hidden');
    } else {
        avisoVal.classList.add('hidden');
        if (tipo === 'multa') montoInput.value = '';
    }
}

function autoApartamento(residenteSelect) {
    const aptoId = residenteSelect.options[residenteSelect.selectedIndex].dataset.apto;
    const aptoSelect = document.getElementById('selectApartamento');
    if (aptoId) {
        aptoSelect.value = aptoId;
    } else {
        aptoSelect.value = '';
    }
}

function abrirEditarMulta(id, nombre, valor) {
    document.getElementById('editMultaId').value    = id;
    document.getElementById('editMultaNombre').value = nombre;
    document.getElementById('editMultaValor').value  = valor !== null ? valor : '';
    toggleModal('modalEditarMulta');
}

['modalCrearFactura', 'modalEditarFactura', 'modalEditarMulta'].forEach(id => {
    document.getElementById(id).addEventListener('click', function(e) {
        if (e.target === this) this.classList.add('hidden');
    });
});
</script>

</div></body></html>
