<?php
// Fotos y documentos de una noticia. Espera $adjNoticia = ['imagen' => [...], 'documento' => [...]]
// (NoticiaAdjuntoModel::getPorNoticias()). Se llama en cada noticia del foreach.
// Las fotos se abren a tamaño completo en otra pestaña; los documentos salen por
// routes/noticias.php?action=descargar.
// Se carga con include_once y se llama a habbit_vista_adjuntos_noticia() en cada uso: antes era un partial que
// se incluía con include dentro de un bucle (SonarQube pide include_once, y con
// include_once un partial solo se pintaría la primera vez).
if (!function_exists('habbit_vista_adjuntos_noticia')) {
    function habbit_vista_adjuntos_noticia(array $adjNoticia): void
    {
        $fotosN = $adjNoticia['imagen']    ?? [];
        $docsN  = $adjNoticia['documento'] ?? [];
        if (!$fotosN && !$docsN) { return; }
?>
<div class="px-6 py-4 space-y-3 border-t border-slate-100">
    <?php if ($fotosN): ?>
    <div class="grid <?= count($fotosN) === 1 ? 'grid-cols-1' : 'grid-cols-2 sm:grid-cols-3' ?> gap-2">
        <?php foreach ($fotosN as $foto): ?>
        <a href="<?= BASE_URL ?>uploads/noticias/<?= htmlspecialchars($foto['archivo']) ?>" target="_blank" rel="noopener"
           class="block rounded-xl overflow-hidden bg-slate-100 hover:opacity-90 transition">
            <img src="<?= BASE_URL ?>uploads/noticias/<?= htmlspecialchars($foto['archivo']) ?>"
                 alt="<?= htmlspecialchars($foto['nombre_original']) ?>" loading="lazy"
                 class="w-full <?= count($fotosN) === 1 ? 'max-h-80' : 'h-32' ?> object-cover">
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($docsN): ?>
    <div class="flex flex-wrap gap-2">
        <?php foreach ($docsN as $doc): ?>
        <?php
        $iconoDocN = match ($doc['extension']) {
            'pdf'         => 'fa-file-pdf text-red-500',
            'xls', 'xlsx' => 'fa-file-excel text-green-600',
            default       => 'fa-file-word text-blue-500',
        };
        ?>
        <a href="<?= BASE_URL ?>routes/noticias.php?action=descargar&amp;id=<?= (int) $doc['id'] ?>"
           target="_blank" rel="noopener"
           class="inline-flex items-center gap-2 text-xs bg-slate-50 border border-slate-200 hover:border-primary hover:text-primary text-slate-600 px-3 py-1.5 rounded-lg transition max-w-full">
            <i class="fa-solid <?= $iconoDocN ?>"></i>
            <span class="truncate max-w-[16rem]"><?= htmlspecialchars($doc['nombre_original']) ?></span>
            <span class="text-slate-400"><?= number_format($doc['tamano'] / 1024 / 1024, 1, ',', '.') ?> MB</span>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
<?php
    }
}
