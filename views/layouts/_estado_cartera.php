<?php
/**
 * Tarjeta «Estado actual de cartera» (donut + leyenda) de administrador/facturas.php y
 * contador/dashboard.php. Espera $cartera (FacturaModel::getEstadisticasCartera()).
 */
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
?>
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
                    <?php if ($cartera['total'] === 0): ?>
                    <p class="text-xs text-slate-400 italic">Sin datos de apartamentos.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

