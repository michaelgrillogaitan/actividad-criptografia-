<?php
// Documentos adjuntos a un llamado de atención. Espera $docsLlamado (lista de
// documentos_llamado de ese llamado). Se llama en cada vuelta del foreach. El archivo solo se sirve por routes/llamados.php?action=descargar.
// Se carga con include_once y se llama a habbit_vista_documentos_llamado() en cada uso: antes era un partial que
// se incluía con include dentro de un bucle (SonarQube pide include_once, y con
// include_once un partial solo se pintaría la primera vez).
if (!function_exists('habbit_vista_documentos_llamado')) {
    function habbit_vista_documentos_llamado(array $docsLlamado): void
    {
        if (empty($docsLlamado)) { return; }
?>
<div class="flex flex-wrap gap-2 mt-2">
    <?php foreach ($docsLlamado as $doc): ?>
    <?php
    $iconoDoc = match ($doc['extension']) {
        'pdf'                => 'fa-file-pdf text-red-500',
        'doc', 'docx'        => 'fa-file-word text-blue-500',
        default              => 'fa-file-image text-emerald-500',
    };
    ?>
    <a href="<?= BASE_URL ?>routes/llamados.php?action=descargar&amp;id=<?= (int) $doc['id'] ?>"
       target="_blank" rel="noopener"
       class="inline-flex items-center gap-1.5 text-xs bg-slate-50 border border-slate-200 hover:border-primary hover:text-primary text-slate-600 px-2.5 py-1 rounded-lg transition max-w-full">
        <i class="fa-solid <?= $iconoDoc ?>"></i>
        <span class="truncate max-w-[14rem]"><?= htmlspecialchars($doc['nombre_original']) ?></span>
    </a>
    <?php endforeach; ?>
</div>
<?php
    }
}
