<?php
/**
 * Las tres tarjetas de cartera por apartamento: al día, en mora y pendientes.
 * Van dentro de la grilla de KPIs de administrador/facturas.php y contador/dashboard.php.
 * Espera $cartera (FacturaModel::getEstadisticasCartera()).
 */
?>
        <!-- Al día -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">Apartamentos al día</p>
                <div class="w-9 h-9 bg-green-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-circle-check text-green-500"></i>
                </div>
            </div>
            <p class="text-3xl font-black text-green-600 leading-none mb-1"><?= $cartera['al_dia'] ?></p>
            <p class="text-xs text-slate-400">de <?= $cartera['total'] ?> apartamentos</p>
        </div>
        <!-- En mora -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">Apartamentos en mora</p>
                <div class="w-9 h-9 bg-red-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-triangle-exclamation text-red-500"></i>
                </div>
            </div>
            <p class="text-3xl font-black text-red-600 leading-none mb-1"><?= $cartera['en_mora'] ?></p>
            <p class="text-xs text-slate-400">
                <?= $cartera['total'] > 0 ? round($cartera['en_mora'] / $cartera['total'] * 100, 1) : 0 ?>% del conjunto
            </p>
        </div>
        <!-- Pendientes -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
            <div class="flex items-start justify-between mb-3">
                <p class="text-sm text-slate-500 font-medium">Apartamentos pendientes</p>
                <div class="w-9 h-9 bg-yellow-50 rounded-xl flex items-center justify-center">
                    <i class="fa-solid fa-clock text-warning"></i>
                </div>
            </div>
            <p class="text-3xl font-black text-warning leading-none mb-1"><?= $cartera['pendiente'] ?></p>
            <p class="text-xs text-slate-400">
                <?= $cartera['total'] > 0 ? round($cartera['pendiente'] / $cartera['total'] * 100, 1) : 0 ?>% del conjunto
            </p>
        </div>
