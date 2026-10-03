<?php
/**
 * Documentos que el Contador dirigió al autor de la solicitud.
 * Espera $docsTicket (array de filas de documentos_ticket con visibilidad = 'titular').
 * Se llama en cada vuelta del foreach.
 */
// Se carga con include_once y se llama a habbit_vista_documentos_titular() en cada uso: antes era un partial que
// se incluía con include dentro de un bucle (SonarQube pide include_once, y con
// include_once un partial solo se pintaría la primera vez).
if (!function_exists('habbit_vista_documentos_titular')) {
    function habbit_vista_documentos_titular(array $docsTicket): void
    {
        if (!empty($docsTicket)):
?>
<div class="border-t border-slate-100 pt-3">
    <p class="text-xs font-semibold text-slate-500 mb-2 flex items-center gap-1.5">
        <i class="fa-solid fa-file-arrow-down"></i>
        Documentos para ti
        <span class="bg-primary text-white text-[10px] px-1.5 py-0.5 rounded-full"><?= count($docsTicket) ?></span>
    </p>
    <div class="space-y-1.5">
        <?php foreach ($docsTicket as $d): ?>
        <a href="<?= BASE_URL ?>routes/tickets.php?action=descargar_documento&amp;id=<?= (int) $d['id'] ?>"
           target="_blank" rel="noopener"
           class="flex items-center gap-2 bg-slate-50 border border-slate-100 rounded-xl px-3 py-2 hover:border-primary/40 transition">
            <i class="fa-solid <?= $d['extension'] === 'pdf' ? 'fa-file-pdf text-red-500' : 'fa-file-word text-blue-600' ?> text-sm flex-shrink-0"></i>
            <span class="flex-1 min-w-0">
                <span class="block text-xs font-medium text-slate-700 truncate">
                    <?= htmlspecialchars($d['nombre_original']) ?>
                </span>
                <span class="block text-[10px] text-slate-400">
                    <?= habbit_peso_archivo((int) $d['tamano']) ?>
                    · <?= htmlspecialchars($d['nombre'] . ' ' . $d['apellido']) ?>
                    · <?= date('d/m/Y H:i', strtotime($d['creado_en'])) ?>
                </span>
            </span>
            <i class="fa-solid fa-download text-slate-300 text-xs"></i>
        </a>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
<?php
    }
}
