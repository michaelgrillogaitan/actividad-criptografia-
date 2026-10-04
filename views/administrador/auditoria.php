<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/AuditoriaModel.php';

Auth::requerir('administrador');

$am   = new AuditoriaModel();
$logs = $am->getLogs(200);
$pageTitle = 'Auditoría – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-dark">Log de Auditoría</h1>
        <p class="text-slate-500">Registro de todas las acciones administrativas del sistema.</p>
    </div>

    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-5 py-3 text-left font-medium">Fecha</th>
                        <th class="px-5 py-3 text-left font-medium">Admin</th>
                        <th class="px-5 py-3 text-left font-medium">Acción</th>
                        <th class="px-5 py-3 text-left font-medium">Tabla</th>
                        <th class="px-5 py-3 text-right font-medium">Antes</th>
                        <th class="px-5 py-3 text-right font-medium">Después</th>
                        <th class="px-5 py-3 text-left font-medium">IP</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    <?php if (empty($logs)): ?>
                    <tr><td colspan="7" class="px-5 py-12 text-center text-slate-400">
                        <i class="fa-solid fa-scroll text-3xl mb-2 block"></i>Sin registros de auditoría.
                    </td></tr>
                    <?php endif; ?>
                    <?php foreach ($logs as $l): ?>
                    <?php
                    $esSistema    = empty($l['id_admin']);
                    $esCobro      = $l['accion'] === 'cobro_masivo';
                    $esGenAuto    = $l['accion'] === 'generar_automatico';
                    $esFactura    = $l['accion'] === 'crear_factura';
                    $extraJson    = ($esCobro || $esGenAuto || $esFactura) && !empty($l['datos_json'])
                                    ? json_decode($l['datos_json'], true)
                                    : [];
                    $accionColor  = match(true) {
                        $esCobro                                  => 'bg-purple-100 text-purple-700',
                        $esGenAuto                                => 'bg-indigo-100 text-indigo-700',
                        str_contains($l['accion'], 'crear')       => 'bg-blue-100 text-blue-700',
                        str_contains($l['accion'], 'eliminar'),
                        str_contains($l['accion'], 'desactivar')  => 'bg-red-100 text-red-700',
                        str_contains($l['accion'], 'pago')        => 'bg-green-100 text-green-700',
                        str_contains($l['accion'], 'mora')        => 'bg-orange-100 text-orange-700',
                        default                                   => 'bg-slate-100 text-slate-600',
                    };
                    ?>
                    <tr class="hover:bg-slate-50 transition <?= $esCobro ? 'bg-purple-50/40' : ($esSistema ? 'bg-indigo-50/40' : '') ?>">
                        <td class="px-5 py-3 text-slate-500 text-xs whitespace-nowrap">
                            <?= date('d/m/Y H:i:s', strtotime($l['fecha'])) ?>
                        </td>
                        <td class="px-5 py-3">
                            <?php if ($esSistema): ?>
                            <span class="inline-flex items-center gap-1 text-xs font-medium text-indigo-600">
                                <i class="fa-solid fa-robot text-[10px]"></i> Sistema
                            </span>
                            <?php else: ?>
                            <p class="font-medium text-dark text-xs"><?= htmlspecialchars($l['nombre'] . ' ' . $l['apellido']) ?></p>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3">
                            <span class="<?= $accionColor ?> text-xs font-medium px-2.5 py-1 rounded-full">
                                <?= htmlspecialchars(str_replace('_', ' ', $l['accion'])) ?>
                            </span>
                        </td>
                        <td class="px-5 py-3 text-xs">
                            <?php if ($esCobro): ?>
                                <p class="font-medium text-purple-700"><?= htmlspecialchars($l['tabla_afectada'] ?? '—') ?></p>
                                <?php if (!empty($extraJson['alcance'])): ?>
                                <p class="text-slate-400 mt-0.5">
                                    Alcance: <?= htmlspecialchars($extraJson['alcance']) ?>
                                    <?php if (!empty($extraJson['periodo'])): ?>
                                    · <?= habbit_fecha_es('M Y', $extraJson['periodo']) ?>
                                    <?php endif; ?>
                                </p>
                                <?php endif; ?>
                            <?php elseif ($esGenAuto): ?>
                                <p class="font-medium text-indigo-700">Generación automática</p>
                                <p class="text-slate-400 mt-0.5">
                                    <?php
                                        $partes = [];
                                        if (!empty($extraJson['admin']))   $partes[] = $extraJson['admin'] . ' adm.';
                                        if (!empty($extraJson['parqueo'])) $partes[] = $extraJson['parqueo'] . ' parq.';
                                        echo implode(' · ', $partes);
                                    ?>
                                    <?php if (!empty($extraJson['periodo'])): ?>
                                    · <?= habbit_fecha_es('M Y', $extraJson['periodo']) ?>
                                    <?php endif; ?>
                                </p>
                            <?php elseif ($esFactura): ?>
                                <p class="font-medium text-blue-700"><?= htmlspecialchars($l['tabla_afectada'] ?? '—') ?></p>
                                <?php if (!empty($extraJson['periodo'])): ?>
                                <p class="text-slate-400 mt-0.5"><?= habbit_fecha_es('M Y', $extraJson['periodo'] . '-01') ?></p>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-slate-400"><?= htmlspecialchars($l['tabla_afectada'] ?? '—') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3 text-right text-xs">
                            <?php if ($esCobro && $l['monto_anterior'] !== null): ?>
                                <span class="font-semibold text-purple-700"><?= (int)$l['monto_anterior'] ?></span>
                                <span class="text-slate-400"> usuario(s)</span>
                            <?php elseif ($l['monto_anterior'] !== null): ?>
                                <span class="text-slate-600">$<?= number_format($l['monto_anterior'], 0, ',', '.') ?></span>
                            <?php else: ?>
                                <span class="text-slate-300">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3 text-right text-xs">
                            <?php if ($esCobro && $l['monto_nuevo'] !== null): ?>
                                <span class="font-semibold text-dark">$<?= number_format($l['monto_nuevo'], 0, ',', '.') ?></span>
                                <span class="text-slate-400"> c/u</span>
                            <?php elseif ($esGenAuto && $l['monto_nuevo'] !== null): ?>
                                <span class="font-semibold text-indigo-700"><?= (int)$l['monto_nuevo'] ?></span>
                                <span class="text-slate-400"> factura(s)</span>
                            <?php elseif ($l['monto_nuevo'] !== null): ?>
                                <span class="font-medium text-dark">
                                    <?= $esSistema
                                        ? (int)$l['monto_nuevo'] . ' factura(s)'
                                        : '$' . number_format($l['monto_nuevo'], 0, ',', '.') ?>
                                </span>
                            <?php else: ?>
                                <span class="text-slate-300">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3 text-slate-400 text-xs font-mono"><?= htmlspecialchars($l['ip_origen'] ?? '') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

</div></body></html>
