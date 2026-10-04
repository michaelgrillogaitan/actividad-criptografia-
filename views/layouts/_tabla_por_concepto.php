<?php
/**
 * Tabla «Desglose por concepto» (concepto, facturas, base, mora, total y % del total).
 * La usan contador/dashboard.php (año en curso) y la pestaña «Por concepto» de contador/reporte.php.
 * Se carga con include_once y se llama a la función, pasándole las filas de
 * FacturaModel::getReporteFinanciero(), el total general y el rótulo de la fila de totales.
 */
if (!function_exists('habbit_vista_tabla_por_concepto')) {
    function habbit_vista_tabla_por_concepto(array $filas, float $totalReporte, string $rotuloTotal): void
    { ?>
        <?php if (empty($filas)): ?>
        <div class="text-center py-16">
            <i class="fa-solid fa-chart-bar text-slate-200 text-5xl mb-3 block"></i>
            <p class="text-slate-400">Sin datos para el período seleccionado.</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-400 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-5 py-3 text-left font-medium">Concepto</th>
                        <th class="px-5 py-3 text-center font-medium">Facturas</th>
                        <th class="px-5 py-3 text-right font-medium">Base</th>
                        <th class="px-5 py-3 text-right font-medium">Mora</th>
                        <th class="px-5 py-3 text-right font-medium">Total</th>
                        <th class="px-5 py-3 text-right font-medium">% del total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    <?php foreach ($filas as $row):
                        $pct       = $totalReporte > 0 ? round($row['total_general'] / $totalReporte * 100, 1) : 0;
                        $tipoBadge = match($row['tipo']) {
                            'multa'       => 'bg-warning/10 text-warning',
                            'parqueadero' => 'bg-indigo-50 text-indigo-600',
                            default       => 'bg-slate-100 text-slate-600',
                        };
                    ?>
                    <tr class="hover:bg-slate-50 transition">
                        <td class="px-5 py-3.5">
                            <p class="font-medium text-dark"><?= htmlspecialchars($row['concepto']) ?></p>
                            <span class="<?= $tipoBadge ?> text-xs px-2 py-0.5 rounded-full font-medium capitalize mt-0.5 inline-block">
                                <?= $row['tipo'] ?>
                            </span>
                        </td>
                        <td class="px-5 py-3.5 text-center">
                            <span class="bg-slate-100 text-slate-600 text-xs font-bold px-2.5 py-1 rounded-full"><?= $row['cantidad'] ?></span>
                        </td>
                        <td class="px-5 py-3.5 text-right text-slate-600">$<?= number_format($row['base'], 0, ',', '.') ?></td>
                        <td class="px-5 py-3.5 text-right <?= $row['mora'] > 0 ? 'text-danger font-medium' : 'text-slate-300' ?>">
                            $<?= number_format($row['mora'], 0, ',', '.') ?>
                        </td>
                        <td class="px-5 py-3.5 text-right font-bold text-dark">$<?= number_format($row['total_general'], 0, ',', '.') ?></td>
                        <td class="px-5 py-3.5 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <div class="w-20 h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                    <div class="h-full bg-primary rounded-full" style="width:<?= $pct ?>%"></div>
                                </div>
                                <span class="text-xs text-slate-500 w-8 text-right"><?= $pct ?>%</span>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="bg-slate-50 border-t-2 border-slate-200">
                        <td class="px-5 py-3.5 font-bold text-dark" colspan="2"><?= htmlspecialchars($rotuloTotal) ?></td>
                        <td class="px-5 py-3.5 text-right font-bold text-dark">$<?= number_format(array_sum(array_column($filas,'base')), 0, ',', '.') ?></td>
                        <td class="px-5 py-3.5 text-right font-bold text-danger">$<?= number_format(array_sum(array_column($filas,'mora')), 0, ',', '.') ?></td>
                        <td class="px-5 py-3.5 text-right font-bold text-dark">$<?= number_format($totalReporte, 0, ',', '.') ?></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php endif; ?>
<?php }
}
