<?php
/**
 * Encabezado con el logo del conjunto que sube el administrador
 * (uploads/logo_conjunto.<ext>, ver routes/admin.php?action=subir_logo).
 *
 * Se incluye al principio del <main> en el inicio de titular, contador,
 * celador y convivencia. El dashboard del administrador NO lo usa: tiene su
 * propia versión con el botón de cámara para cambiar el logo.
 *
 * Si todavía no se ha subido ninguno, cae al ícono de edificio para que el
 * encabezado no quede vacío ni descuadrado.
 */
$logoConjunto = habbit_logo_conjunto();
?>
<div class="bg-white rounded-2xl shadow-sm border border-slate-100 px-5 py-3 mb-6 flex items-center gap-4">
    <?php if ($logoConjunto): ?>
    <img src="<?= htmlspecialchars($logoConjunto) ?>"
         alt="<?= htmlspecialchars(habbit_nombre_conjunto()) ?>"
         class="h-14 max-w-[200px] object-contain flex-shrink-0">
    <?php else: ?>
    <div class="w-12 h-12 rounded-xl bg-primary/10 flex items-center justify-center flex-shrink-0">
        <i class="fa-solid fa-building text-primary text-xl"></i>
    </div>
    <?php endif; ?>
    <div class="min-w-0">
        <p class="text-[11px] uppercase tracking-wide text-slate-400 font-semibold">Conjunto</p>
        <p class="text-sm font-bold text-dark"><?= htmlspecialchars(habbit_nombre_conjunto()) ?></p>
    </div>
</div>
