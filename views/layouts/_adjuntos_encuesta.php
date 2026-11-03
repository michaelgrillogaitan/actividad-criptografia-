<?php
// Fotos y documentos de una encuesta. Espera $adjEncuesta = ['imagen' => [...], 'documento' => [...]]
// (EncuestaAdjuntoModel::getPorEncuestas() o getPorEncuesta()).
// Las fotos se abren a tamaño completo en otra pestaña; los documentos salen por
// routes/encuestas.php?action=descargar.
// Si $permitirBorrar = true, muestra el botón para eliminar individualmente el archivo (modo edición/admin).
if (!function_exists('habbit_vista_adjuntos_encuesta')) {
    function habbit_vista_adjuntos_encuesta(array $adjEncuesta, bool $permitirBorrar = false, string $csrfToken = ''): void
    {
        $fotosE = $adjEncuesta['imagen']    ?? [];
        $docsE  = $adjEncuesta['documento'] ?? [];
        if (!$fotosE && !$docsE) { return; }
?>
<div class="mt-3 pt-3 border-t border-slate-100 space-y-3">
    <?php if ($fotosE): ?>
    <div class="grid <?= count($fotosE) === 1 ? 'grid-cols-1' : 'grid-cols-2 sm:grid-cols-3' ?> gap-2">
        <?php foreach ($fotosE as $foto): ?>
        <div class="relative group">
            <a href="<?= BASE_URL ?>uploads/encuestas/<?= htmlspecialchars($foto['archivo']) ?>" target="_blank" rel="noopener"
               class="block rounded-xl overflow-hidden bg-slate-100 hover:opacity-95 transition border border-slate-200">
                <img src="<?= BASE_URL ?>uploads/encuestas/<?= htmlspecialchars($foto['archivo']) ?>"
                     alt="<?= htmlspecialchars($foto['nombre_original']) ?>" loading="lazy"
                     class="w-full <?= count($fotosE) === 1 ? 'max-h-80' : 'h-32' ?> object-cover">
            </a>
            <?php if ($permitirBorrar): ?>
            <form method="POST" action="<?= BASE_URL ?>routes/encuestas.php" class="absolute top-2 right-2"
                  onsubmit="return confirm('¿Eliminar esta foto adjunta?')">
                <input type="hidden" name="_csrf" value="<?= $csrfToken ?>">
                <input type="hidden" name="action" value="eliminar_adjunto">
                <input type="hidden" name="adjunto_id" value="<?= (int) $foto['id'] ?>">
                <input type="hidden" name="encuesta_id" value="<?= (int) $foto['encuesta_id'] ?>">
                <button type="submit" class="w-7 h-7 bg-white/90 hover:bg-white text-red-600 rounded-lg shadow flex items-center justify-center transition" title="Eliminar foto">
                    <i class="fa-solid fa-trash-can text-xs"></i>
                </button>
            </form>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($docsE): ?>
    <div class="flex flex-wrap gap-2">
        <?php foreach ($docsE as $doc): ?>
        <?php
        $iconoDocE = match ($doc['extension']) {
            'pdf'         => 'fa-file-pdf text-red-500',
            'xls', 'xlsx' => 'fa-file-excel text-green-600',
            default       => 'fa-file-word text-blue-500',
        };
        ?>
        <div class="inline-flex items-center gap-1.5 bg-slate-50 border border-slate-200 rounded-lg px-3 py-1.5 max-w-full">
            <a href="<?= BASE_URL ?>routes/encuestas.php?action=descargar&amp;id=<?= (int) $doc['id'] ?>"
               target="_blank" rel="noopener"
               class="inline-flex items-center gap-2 text-xs hover:text-primary text-slate-600 transition truncate max-w-[16rem]">
                <i class="fa-solid <?= $iconoDocE ?>"></i>
                <span class="truncate"><?= htmlspecialchars($doc['nombre_original']) ?></span>
                <span class="text-slate-400 text-[11px]"><?= number_format($doc['tamano'] / 1024 / 1024, 1, ',', '.') ?> MB</span>
            </a>
            <?php if ($permitirBorrar): ?>
            <form method="POST" action="<?= BASE_URL ?>routes/encuestas.php" class="inline"
                  onsubmit="return confirm('¿Eliminar este documento adjunto?')">
                <input type="hidden" name="_csrf" value="<?= $csrfToken ?>">
                <input type="hidden" name="action" value="eliminar_adjunto">
                <input type="hidden" name="adjunto_id" value="<?= (int) $doc['id'] ?>">
                <input type="hidden" name="encuesta_id" value="<?= (int) $doc['encuesta_id'] ?>">
                <button type="submit" class="text-red-400 hover:text-red-600 p-0.5" title="Eliminar documento">
                    <i class="fa-solid fa-trash-can text-xs"></i>
                </button>
            </form>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
<?php
    }
}

