<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/FacturaModel.php';
require_once __DIR__ . '/../../models/TicketModel.php';
require_once __DIR__ . '/../../models/UsuarioModel.php';
require_once __DIR__ . '/../../models/LlamadoAtencionModel.php';

Auth::requerir('titular');

$fm         = new FacturaModel();
$tm         = new TicketModel();
$um         = new UsuarioModel();
$lam        = new LlamadoAtencionModel();
$facturas   = $fm->getByUsuario($_SESSION['usuario_id']);
$tickets    = $tm->getByUsuario($_SESSION['usuario_id']);
$residentes = $um->getResidentesHogar($_SESSION['usuario_id']);
$llamados   = $lam->getActivosPorUsuario((int) $_SESSION['usuario_id']);

$pagadas   = count(array_filter($facturas, fn($f) => $f['estado'] === 'pagado'));
$pendientes= count(array_filter($facturas, fn($f) => $f['estado'] === 'pendiente'));
$mora      = count(array_filter($facturas, fn($f) => $f['estado'] === 'mora'));
$totalDeuda= array_sum(array_map(fn($f) => $f['estado'] !== 'pagado' ? $f['total'] : 0, $facturas));

$usuarioActual   = $um->getById($_SESSION['usuario_id']);
$sinPlaca        = ($usuarioActual['tipo_vehiculo'] ?? 'ninguno') !== 'ninguno'
                   && empty($usuarioActual['placa_vehiculo']);
$ubicacion       = $um->getApartamentoTitular((int) $_SESSION['usuario_id']);

$pageTitle = 'Mi Dashboard – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <!-- Encabezado -->
    <div class="flex flex-wrap items-start justify-between gap-4 mb-8">
        <div>
            <h1 class="text-2xl font-bold text-dark">
                Hola, <?= htmlspecialchars($_SESSION['usuario_nombre']) ?> 👋
            </h1>
            <p class="text-slate-500">Aquí tienes el resumen de tu estado de cuenta.</p>
        </div>

        <?php if ($ubicacion): ?>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 px-5 py-3 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-primary/10 flex items-center justify-center">
                <i class="fa-solid fa-building text-primary"></i>
            </div>
            <div>
                <p class="text-[11px] uppercase tracking-wide text-slate-400 font-semibold">Tu unidad</p>
                <p class="text-sm font-bold text-dark">
                    <?= htmlspecialchars($ubicacion['torre']) ?> · Apto <?= htmlspecialchars($ubicacion['numero']) ?>
                </p>
            </div>
        </div>
        <?php else: ?>
        <div class="bg-amber-50 border border-amber-200 rounded-2xl px-5 py-3 flex items-center gap-3">
            <i class="fa-solid fa-circle-info text-amber-500"></i>
            <p class="text-xs text-amber-700">Aún no tienes un apartamento asignado. Contacta a la administración.</p>
        </div>
        <?php endif; ?>
    </div>

    <!-- Llamados de atención vigentes -->
    <?php if (!empty($llamados)): ?>
    <div class="bg-red-50 border border-red-300 rounded-2xl px-5 py-4 mb-6">
        <div class="flex items-start gap-4">
            <div class="w-10 h-10 rounded-xl bg-red-100 flex items-center justify-center flex-shrink-0 mt-0.5">
                <i class="fa-solid fa-triangle-exclamation text-red-500 text-lg"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="font-bold text-red-800 text-sm mb-0.5">
                    Tienes <?= count($llamados) ?> llamado<?= count($llamados) === 1 ? '' : 's' ?> de atención
                </p>
                <p class="text-xs text-red-700 leading-relaxed">
                    Permanecerá<?= count($llamados) === 1 ? '' : 'n' ?> visible<?= count($llamados) === 1 ? '' : 's' ?>
                    aquí hasta que la administración, el comité de convivencia o la portería lo<?= count($llamados) === 1 ? '' : 's' ?> retire<?= count($llamados) === 1 ? '' : 'n' ?>.
                </p>

                <div class="mt-3 space-y-2">
                    <?php foreach ($llamados as $l): ?>
                    <div class="bg-white border border-red-200 rounded-xl px-4 py-3">
                        <p class="text-sm font-semibold text-red-800"><?= htmlspecialchars($l['motivo']) ?></p>
                        <p class="text-sm text-slate-600 mt-1 leading-relaxed whitespace-pre-line"><?= htmlspecialchars($l['descripcion']) ?></p>
                        <p class="text-[11px] text-slate-400 mt-2">
                            <?= date('d/m/Y', strtotime($l['creado_en'])) ?>
                            · Emitido por <?= htmlspecialchars($l['emisor_nombre'] . ' ' . $l['emisor_apellido']) ?>
                            (<?= htmlspecialchars(ucfirst($l['emisor_rol'])) ?>)
                        </p>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Advertencia: sin residentes registrados -->
    <?php if (empty($residentes)): ?>
    <div class="bg-amber-50 border border-amber-300 rounded-2xl px-5 py-4 mb-6 flex items-start gap-4">
        <div class="w-10 h-10 rounded-xl bg-amber-100 flex items-center justify-center flex-shrink-0 mt-0.5">
            <i class="fa-solid fa-triangle-exclamation text-amber-500 text-lg"></i>
        </div>
        <div class="flex-1">
            <p class="font-bold text-amber-800 text-sm mb-0.5">Aún no has registrado los residentes de tu hogar</p>
            <p class="text-xs text-amber-700 leading-relaxed">
                Registra a todas las personas que viven en tu apartamento. Es un requisito de la administración para el control de acceso del conjunto.
            </p>
        </div>
        <a href="mis_residentes.php"
           class="flex-shrink-0 bg-amber-500 hover:bg-amber-600 text-white text-xs font-semibold px-4 py-2 rounded-xl transition whitespace-nowrap">
            Registrar ahora
        </a>
    </div>
    <?php endif; ?>

    <!-- Advertencia: vehículo sin placa registrada -->
    <?php if ($sinPlaca): ?>
    <div class="bg-amber-50 border border-amber-300 rounded-2xl px-5 py-4 mb-6 flex items-start gap-4">
        <div class="w-10 h-10 rounded-xl bg-amber-100 flex items-center justify-center flex-shrink-0 mt-0.5">
            <i class="fa-solid fa-triangle-exclamation text-amber-500 text-lg"></i>
        </div>
        <div class="flex-1">
            <p class="font-bold text-amber-800 text-sm mb-0.5">Tienes un vehículo sin placa registrada</p>
            <p class="text-xs text-amber-700 leading-relaxed">
                Registra la placa de tu vehículo para que la administración pueda identificarlo en el parqueadero y los accesos del conjunto.
            </p>
        </div>
        <a href="<?= BASE_URL ?>views/perfil.php"
           class="flex-shrink-0 bg-amber-500 hover:bg-amber-600 text-white text-xs font-semibold px-4 py-2 rounded-xl transition whitespace-nowrap">
            Registrar placa
        </a>
    </div>
    <?php endif; ?>

    <!-- Semáforo de cuotas -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-8">
        <div class="bg-white rounded-2xl p-5 shadow-sm border border-slate-100 flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-success/15 flex items-center justify-center">
                <i class="fa-solid fa-circle-check text-success text-xl"></i>
            </div>
            <div>
                <p class="text-2xl font-bold text-dark"><?= $pagadas ?></p>
                <p class="text-sm text-slate-500">Cuotas pagadas</p>
            </div>
            <div class="ml-auto w-3 h-3 rounded-full semaforo-verde"></div>
        </div>

        <div class="bg-white rounded-2xl p-5 shadow-sm border border-slate-100 flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-warning/15 flex items-center justify-center">
                <i class="fa-solid fa-clock text-warning text-xl"></i>
            </div>
            <div>
                <p class="text-2xl font-bold text-dark"><?= $pendientes ?></p>
                <p class="text-sm text-slate-500">Pendientes</p>
            </div>
            <div class="ml-auto w-3 h-3 rounded-full semaforo-amarillo"></div>
        </div>

        <div class="bg-white rounded-2xl p-5 shadow-sm border border-slate-100 flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-danger/15 flex items-center justify-center">
                <i class="fa-solid fa-triangle-exclamation text-danger text-xl"></i>
            </div>
            <div>
                <p class="text-2xl font-bold text-dark"><?= $mora ?></p>
                <p class="text-sm text-slate-500">En mora</p>
            </div>
            <div class="ml-auto w-3 h-3 rounded-full semaforo-rojo"></div>
        </div>
    </div>

    <!-- Deuda total -->
    <?php if ($totalDeuda > 0): ?>
    <div class="bg-red-50 border border-red-200 rounded-2xl p-5 mb-8 flex items-center justify-between">
        <div>
            <p class="text-sm text-red-600 font-medium">Saldo pendiente total</p>
            <p class="text-3xl font-bold text-red-700">$<?= number_format($totalDeuda, 0, ',', '.') ?></p>
        </div>
        <a href="estado_cuenta.php"
           class="bg-red-600 hover:bg-red-700 text-white px-5 py-2.5 rounded-xl text-sm font-medium transition">
            Pagar ahora
        </a>
    </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Últimas facturas -->
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-bold text-dark">Últimas facturas</h2>
                <a href="estado_cuenta.php" class="text-primary text-sm hover:underline">Ver todas</a>
            </div>
            <div class="space-y-3">
                <?php foreach (array_slice($facturas, 0, 4) as $f): ?>
                <div class="flex items-center justify-between py-2 border-b border-slate-50 last:border-0">
                    <div class="flex items-center gap-3">
                        <div class="w-2.5 h-2.5 rounded-full semaforo-<?= $f['semaforo'] ?>"></div>
                        <div>
                            <p class="text-sm font-medium text-dark"><?= htmlspecialchars($f['concepto']) ?></p>
                            <p class="text-xs text-slate-400"><?= date('M Y', strtotime($f['periodo'])) ?></p>
                        </div>
                    </div>
                    <p class="text-sm font-bold text-dark">$<?= number_format($f['total'], 0, ',', '.') ?></p>
                </div>
                <?php endforeach; ?>
                <?php if (empty($facturas)): ?>
                <p class="text-slate-400 text-sm text-center py-4">No hay facturas registradas.</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Últimos tickets -->
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-bold text-dark">Mis solicitudes</h2>
                <a href="mis_tickets.php" class="text-primary text-sm hover:underline">Ver todos</a>
            </div>
            <div class="space-y-3">
                <?php foreach (array_slice($tickets, 0, 4) as $t): ?>
                <?php
                $estadoInfo = habbit_catalogo_estados_ticket()[$t['estado']]
                              ?? ['bg' => 'bg-slate-100', 'text' => 'text-slate-600', 'label' => ucfirst($t['estado'])];
                $badgeColor = $estadoInfo['bg'] . ' ' . $estadoInfo['text'];
                ?>
                <div class="flex items-center justify-between py-2 border-b border-slate-50 last:border-0">
                    <div>
                        <p class="text-sm font-medium text-dark"><?= htmlspecialchars($t['titulo']) ?></p>
                        <p class="text-xs text-slate-400"><?= date('d/m/Y', strtotime($t['creado_en'])) ?></p>
                    </div>
                    <span class="text-xs px-2.5 py-1 rounded-full font-medium <?= $badgeColor ?>">
                        <?= htmlspecialchars($estadoInfo['label']) ?>
                    </span>
                </div>
                <?php endforeach; ?>
                <?php if (empty($tickets)): ?>
                <p class="text-slate-400 text-sm text-center py-4">No hay solicitudes registradas.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>

</div><!-- cierre ml-64 del sidebar -->
</body>
</html>
