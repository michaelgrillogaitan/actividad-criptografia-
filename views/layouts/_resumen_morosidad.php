<?php
/**
 * Tarjeta «Resumen de morosidad» de administrador/facturas.php y contador/dashboard.php.
 * Espera los datos de cartera que ya calculan las dos vistas con FacturaModel:
 * $cartera, $moraPromedio, $mayorDeuda, $torreMora y $ultimoPago.
 *
 * $resumenConPendientes (opcional, por defecto false) agrega la fila «Apartamentos
 * pendientes», que solo muestra el admin.
 */
$filasMorosidad = [
    ['fa-users', 'Apartamentos en mora', $cartera['en_mora']],
];
if (!empty($resumenConPendientes)) {
    $filasMorosidad[] = ['fa-clock', 'Apartamentos pendientes', $cartera['pendiente']];
}
$filasMorosidad[] = ['fa-circle-dollar-to-slot', 'Deuda promedio en mora', '$' . number_format($moraPromedio, 0, ',', '.')];
$filasMorosidad[] = ['fa-arrow-trend-up', 'Mayor deuda', $mayorDeuda
    ? '$' . number_format($mayorDeuda['deuda_total'], 0, ',', '.') . ' (' . $mayorDeuda['torre'] . ' ' . $mayorDeuda['apto'] . ')'
    : '—'];
$filasMorosidad[] = ['fa-building', 'Torre con mayor mora', $torreMora
    ? $torreMora['torre'] . ' (' . $torreMora['cant_aptos'] . ' aptos)'
    : '—'];
$filasMorosidad[] = ['fa-calendar-check', 'Último pago registrado', $ultimoPago
    ? date('d/m/Y', strtotime($ultimoPago['fecha_pago'])) . ' (' . $ultimoPago['torre'] . ' ' . $ultimoPago['apto'] . ')'
    : '—'];
?>
        <!-- Resumen morosidad -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
            <p class="font-bold text-dark mb-5">Resumen de morosidad</p>
            <div class="space-y-3.5">
                <?php foreach ($filasMorosidad as [$icono, $etiqueta, $valor]): ?>
                <div class="flex items-start justify-between gap-3 py-2 border-b border-slate-50 last:border-0">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="w-7 h-7 rounded-lg bg-slate-50 flex items-center justify-center flex-shrink-0">
                            <i class="fa-solid <?= $icono ?> text-slate-400 text-xs"></i>
                        </div>
                        <span class="text-sm text-slate-500 truncate"><?= $etiqueta ?></span>
                    </div>
                    <span class="text-sm font-semibold text-dark text-right flex-shrink-0"><?= htmlspecialchars((string) $valor) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
