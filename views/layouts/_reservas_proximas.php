<?php
// «Espacios Reservados» de la pestaña Noticias: reservas confirmadas próximas del conjunto.
// Espera $reservas (ReservaModel::getReservasActivasProximas()). Lo usan la vista de noticias
// del admin y la compartida de titular / contador / celador.
?>
    <!-- ── Espacios Reservados ──────────────────────────────────── -->
    <?php if (!empty($reservas)): ?>
    <div class="mt-8 max-w-2xl">
        <h2 class="text-lg font-bold text-dark mb-3 flex items-center gap-2">
            <i class="fa-solid fa-calendar-check text-primary"></i> Espacios Reservados
        </h2>
        <div class="space-y-2">
            <?php foreach ($reservas as $r): ?>
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 px-5 py-4 flex items-center gap-4">
                <div class="w-11 h-11 rounded-xl bg-primary/10 flex flex-col items-center justify-center shrink-0 text-primary">
                    <span class="text-[10px] font-bold leading-none uppercase"><?= habbit_fecha_es('M', $r['fecha_reserva']) ?></span>
                    <span class="text-base font-extrabold leading-none"><?= date('d', strtotime($r['fecha_reserva'])) ?></span>
                </div>
                <div>
                    <p class="font-semibold text-dark text-sm"><?= htmlspecialchars($r['espacio']) ?></p>
                    <p class="text-xs text-slate-500 mt-0.5">
                        <?= habbit_fecha_es('d \d\e F \d\e Y', $r['fecha_reserva']) ?>
                        &nbsp;·&nbsp;
                        <?= substr($r['hora_inicio'], 0, 5) ?> – <?= substr($r['hora_fin'], 0, 5) ?>
                    </p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
