<?php
// Modal «Monitor de morosidad», compartido por los dashboards de administrador y contador.
// Espera $morosidad (FacturaModel::getMonitorMorosidad()). $linkFacturasMorosidad es opcional:
// solo el admin lo pasa, porque administrador/facturas.php le da 403 al contador.
// Se abre con toggleModal('modalMorosidad') de assets/js/common.js.
?>
<!-- Modal Monitor de morosidad -->
<div id="modalMorosidad" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-5xl p-6 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">
                <i class="fa-solid fa-chart-line text-danger mr-2"></i>Monitor de morosidad
                <span class="ml-2 bg-danger/10 text-danger text-sm font-bold px-2.5 py-1 rounded-full"><?= count($morosidad) ?></span>
            </h3>
            <div class="flex items-center gap-3">
                <?php if (!empty($linkFacturasMorosidad)): ?>
                <a href="<?= htmlspecialchars($linkFacturasMorosidad) ?>" class="text-primary text-sm hover:underline">Ver todas las facturas →</a>
                <?php endif; ?>
                <button onclick="toggleModal('modalMorosidad')" class="text-slate-400 hover:text-slate-600">
                    <i class="fa-solid fa-xmark text-xl"></i>
                </button>
            </div>
        </div>

        <?php if (empty($morosidad)): ?>
        <div class="text-center py-10 text-slate-400">
            <i class="fa-solid fa-circle-check text-success text-3xl mb-2 block"></i>
            <p class="text-sm">No hay residentes registrados aún.</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-slate-400 border-b border-slate-100 text-xs uppercase tracking-wide">
                        <th class="pb-3 font-medium">Residente</th>
                        <th class="pb-3 font-medium">Unidad</th>
                        <th class="pb-3 font-medium">Tipo</th>
                        <th class="pb-3 font-medium text-center">Mora</th>
                        <th class="pb-3 font-medium text-center">Pendiente</th>
                        <th class="pb-3 font-medium text-right">Deuda total</th>
                        <th class="pb-3 font-medium text-center">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    <?php foreach ($morosidad as $r):
                        $badge = match($r['estado_peor']) {
                            'mora'      => 'bg-red-100 text-red-700',
                            'pendiente' => 'bg-yellow-100 text-yellow-700',
                            'pagado'    => 'bg-green-100 text-green-700',
                            default     => 'bg-slate-100 text-slate-500',
                        };
                        $labelEstado = match($r['estado_peor']) {
                            'mora'      => 'En mora',
                            'pendiente' => 'Pendiente',
                            'pagado'    => 'Al día',
                            default     => 'Sin facturas',
                        };
                    ?>
                    <tr class="hover:bg-slate-50 transition">
                        <td class="py-3">
                            <div class="flex items-center gap-2">
                                <div class="w-7 h-7 rounded-full bg-primary/10 flex items-center justify-center text-primary text-xs font-bold flex-shrink-0">
                                    <?= strtoupper(substr($r['nombre'], 0, 1)) ?>
                                </div>
                                <span class="font-medium text-dark"><?= htmlspecialchars($r['nombre'] . ' ' . $r['apellido']) ?></span>
                            </div>
                        </td>
                        <td class="py-3 text-slate-500 text-xs">
                            <?php if ($r['torre']): ?>
                                <?= htmlspecialchars($r['torre'] . ' – Apto ' . $r['apartamento']) ?>
                            <?php else: ?>
                                <span class="italic text-slate-300">Sin asignar</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3">
                            <?php if ($r['tipo_relacion']): ?>
                            <span class="<?= $r['tipo_relacion'] === 'propietario' ? 'bg-indigo-100 text-indigo-700' : 'bg-cyan-100 text-cyan-700' ?> text-xs font-medium px-2 py-0.5 rounded-full capitalize">
                                <?= $r['tipo_relacion'] ?>
                            </span>
                            <?php else: ?>
                            <span class="text-slate-300 text-xs">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3 text-center">
                            <?php if ($r['facturas_mora'] > 0): ?>
                            <span class="bg-red-100 text-red-700 text-xs font-bold px-2 py-0.5 rounded-full"><?= $r['facturas_mora'] ?></span>
                            <?php else: ?>
                            <span class="text-slate-300 text-xs">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3 text-center">
                            <?php if ($r['facturas_pendiente'] > 0): ?>
                            <span class="bg-yellow-100 text-yellow-700 text-xs font-bold px-2 py-0.5 rounded-full"><?= $r['facturas_pendiente'] ?></span>
                            <?php else: ?>
                            <span class="text-slate-300 text-xs">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3 text-right font-bold <?= $r['total_deuda'] > 0 ? 'text-red-600' : 'text-slate-300' ?>">
                            <?= $r['total_deuda'] > 0 ? '$' . number_format($r['total_deuda'], 0, ',', '.') : '—' ?>
                        </td>
                        <td class="py-3 text-center">
                            <span class="<?= $badge ?> text-xs font-medium px-2.5 py-1 rounded-full"><?= $labelEstado ?></span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
