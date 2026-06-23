<?php
/**
 * Runner de pruebas — Habbit
 *
 * Uso desde navegador: http://localhost/Kabash%20Retail_1/tests/run_all.php
 * Uso desde CLI:       php tests/run_all.php
 *
 * Ejecuta todas las suites y muestra resultado visual.
 */

if (php_sapi_name() === 'cli') {
    ini_set('session.use_cookies', '0');
    ini_set('session.use_only_cookies', '0');
}
@session_start();

$root = dirname(__DIR__);

// ── Cargar suites ─────────────────────────────────────────────────────────────
require_once __DIR__ . '/framework/TestCase.php';
require_once __DIR__ . '/unit/AuthClassTest.php';
require_once __DIR__ . '/unit/PasswordSecurityTest.php';
require_once __DIR__ . '/integration/LoginFlowTest.php';
require_once __DIR__ . '/integration/UserRegistrationTest.php';

$suites = [
    'Unit › Auth::class'             => new AuthClassTest(),
    'Unit › Seguridad de contraseñas' => new PasswordSecurityTest(),
    'Integration › Flujo de login'   => new LoginFlowTest(),
    'Integration › Registro usuarios'=> new UserRegistrationTest(),
];

// ── Ejecutar ──────────────────────────────────────────────────────────────────
$globalPassed = 0;
$globalFailed = 0;
$allResults   = [];

foreach ($suites as $nombre => $suite) {
    $results = $suite->run();
    $summary = $suite->summary();
    $globalPassed += $summary['passed'];
    $globalFailed += $summary['failed'];
    $allResults[$nombre] = ['results' => $results, 'summary' => $summary];
}

// ── Salida CLI ────────────────────────────────────────────────────────────────
if (php_sapi_name() === 'cli') {
    echo "\n╔══════════════════════════════════════════════════════════╗\n";
    echo "║           HABBIT — RESULTADOS DE PRUEBAS                ║\n";
    echo "╚══════════════════════════════════════════════════════════╝\n\n";

    foreach ($allResults as $suite => $data) {
        $s = $data['summary'];
        $icon = $s['failed'] === 0 ? '✓' : '✗';
        echo "  {$icon} {$suite} ({$s['passed']}/{$s['total']})\n";
        foreach ($data['results'] as $r) {
            $marca = $r['status'] === 'PASS' ? '    [OK]' : '  [FAIL]';
            echo "{$marca} {$r['nombre']}\n";
            if (!empty($r['razon'])) echo "         → {$r['razon']}\n";
        }
        echo "\n";
    }

    $total = $globalPassed + $globalFailed;
    echo "──────────────────────────────────────────────────────────\n";
    echo "  TOTAL: {$globalPassed}/{$total} pruebas pasadas";
    echo $globalFailed > 0 ? " | {$globalFailed} fallidas\n\n" : " ✓ TODAS PASARON\n\n";
    exit($globalFailed > 0 ? 1 : 0);
}

// ── Salida Web ────────────────────────────────────────────────────────────────
$total      = $globalPassed + $globalFailed;
$porcentaje = $total > 0 ? round($globalPassed / $total * 100) : 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pruebas – Habbit</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config={theme:{extend:{colors:{primary:'#38b6ff',success:'#3bc155',danger:'#ef4444'}}}}</script>
</head>
<body class="bg-slate-50 min-h-screen p-6">
<div class="max-w-4xl mx-auto">

    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">Runner de pruebas · Habbit</h1>
            <p class="text-sm text-slate-400 mt-1"><?= date('d/m/Y H:i:s') ?></p>
        </div>
        <div class="text-right">
            <?php if ($globalFailed === 0): ?>
            <span class="bg-green-100 text-green-700 font-bold px-4 py-2 rounded-xl text-sm">
                ✓ TODAS PASARON
            </span>
            <?php else: ?>
            <span class="bg-red-100 text-red-700 font-bold px-4 py-2 rounded-xl text-sm">
                <?= $globalFailed ?> FALLIDA(S)
            </span>
            <?php endif; ?>
        </div>
    </div>

    <!-- Resumen global -->
    <div class="grid grid-cols-3 gap-4 mb-6">
        <div class="bg-white rounded-xl p-4 border border-slate-100 shadow-sm text-center">
            <p class="text-3xl font-black text-slate-800"><?= $total ?></p>
            <p class="text-xs text-slate-400 mt-1">Total pruebas</p>
        </div>
        <div class="bg-white rounded-xl p-4 border border-slate-100 shadow-sm text-center">
            <p class="text-3xl font-black text-green-600"><?= $globalPassed ?></p>
            <p class="text-xs text-slate-400 mt-1">Pasadas</p>
        </div>
        <div class="bg-white rounded-xl p-4 border border-slate-100 shadow-sm text-center">
            <p class="text-3xl font-black <?= $globalFailed > 0 ? 'text-red-600' : 'text-slate-300' ?>"><?= $globalFailed ?></p>
            <p class="text-xs text-slate-400 mt-1">Fallidas</p>
        </div>
    </div>

    <!-- Barra de progreso -->
    <div class="mb-6">
        <div class="flex justify-between text-xs text-slate-500 mb-1">
            <span>Cobertura de pruebas</span>
            <span><?= $porcentaje ?>%</span>
        </div>
        <div class="w-full h-3 bg-slate-100 rounded-full overflow-hidden">
            <div class="h-full rounded-full <?= $globalFailed === 0 ? 'bg-green-500' : 'bg-primary' ?>"
                 style="width:<?= $porcentaje ?>%"></div>
        </div>
    </div>

    <!-- Suites -->
    <?php foreach ($allResults as $suite => $data): ?>
    <?php $s = $data['summary']; $ok = $s['failed'] === 0; ?>
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm mb-4 overflow-hidden">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-slate-50
                    <?= $ok ? 'bg-green-50' : 'bg-red-50' ?>">
            <div class="flex items-center gap-2">
                <span class="text-lg"><?= $ok ? '✅' : '❌' ?></span>
                <span class="font-semibold text-slate-700 text-sm"><?= htmlspecialchars($suite) ?></span>
            </div>
            <span class="text-sm font-bold <?= $ok ? 'text-green-600' : 'text-red-600' ?>">
                <?= $s['passed'] ?>/<?= $s['total'] ?>
            </span>
        </div>
        <div class="divide-y divide-slate-50">
        <?php foreach ($data['results'] as $r): ?>
            <div class="flex items-start gap-3 px-5 py-2.5">
                <span class="text-xs font-bold mt-0.5 w-10 flex-shrink-0
                             <?= $r['status'] === 'PASS' ? 'text-green-600' : ($r['status'] === 'FAIL' ? 'text-red-600' : 'text-orange-500') ?>">
                    <?= $r['status'] ?>
                </span>
                <div class="min-w-0">
                    <p class="text-sm text-slate-700"><?= htmlspecialchars($r['nombre']) ?></p>
                    <?php if (!empty($r['razon'])): ?>
                    <p class="text-xs text-red-400 mt-0.5"><?= htmlspecialchars($r['razon']) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>

</div>
</body>
</html>
