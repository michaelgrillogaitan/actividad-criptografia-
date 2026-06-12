<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/FacturaModel.php';
require_once __DIR__ . '/../../models/TicketModel.php';
require_once __DIR__ . '/../../models/UsuarioModel.php';

Auth::requerir('titular');

$fm         = new FacturaModel();
$tm         = new TicketModel();
$um         = new UsuarioModel();
$facturas   = $fm->getByUsuario($_SESSION['usuario_id']);
$tickets    = $tm->getByUsuario($_SESSION['usuario_id']);
$residentes = $um->getResidentesHogar($_SESSION['usuario_id']);

$pagadas   = count(array_filter($facturas, fn($f) => $f['estado'] === 'pagado'));
$pendientes= count(array_filter($facturas, fn($f) => $f['estado'] === 'pendiente'));
$mora      = count(array_filter($facturas, fn($f) => $f['estado'] === 'mora'));
$totalDeuda= array_sum(array_map(fn($f) => $f['estado'] !== 'pagado' ? $f['total'] : 0, $facturas));

$usuarioActual   = $um->getById($_SESSION['usuario_id']);
$sinPlaca        = ($usuarioActual['tipo_vehiculo'] ?? 'ninguno') !== 'ninguno'
                   && empty($usuarioActual['placa_vehiculo']);

$pageTitle = 'Mi Dashboard – Kabash Retail';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <!-- Encabezado -->
    <div class="mb-8">
        <h1 class="text-2xl font-bold text-dark">
            Hola, <?= htmlspecialchars($_SESSION['usuario_nombre']) ?> 👋
        </h1>
        <p class="text-slate-500">Aquí tienes el resumen de tu estado de cuenta.</p>
    </div>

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
                $badgeColor = match($t['estado']) {
                    'abierto'    => 'bg-blue-100 text-blue-700',
                    'en_proceso' => 'bg-yellow-100 text-yellow-700',
                    'cerrado'    => 'bg-green-100 text-green-700',
                    default      => 'bg-slate-100 text-slate-600',
                };
                ?>
                <div class="flex items-center justify-between py-2 border-b border-slate-50 last:border-0">
                    <div>
                        <p class="text-sm font-medium text-dark"><?= htmlspecialchars($t['titulo']) ?></p>
                        <p class="text-xs text-slate-400"><?= date('d/m/Y', strtotime($t['creado_en'])) ?></p>
                    </div>
                    <span class="text-xs px-2.5 py-1 rounded-full font-medium <?= $badgeColor ?>">
                        <?= ucfirst(str_replace('_', ' ', $t['estado'])) ?>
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
