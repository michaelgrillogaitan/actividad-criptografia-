<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
Auth::requerir('administrador');

$resultado   = $_SESSION['import_resultado'] ?? null;
$importError = $_SESSION['import_error']     ?? null;
unset($_SESSION['import_resultado'], $_SESSION['import_error']);

require_once __DIR__ . '/../../utils/XlsxReader.php';
$xlsxDisponible = XlsxReader::disponible();
$pageTitle = 'Importar Usuarios – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">

    <div class="flex items-center gap-3 mb-6">
        <a href="<?= BASE_URL ?>views/administrador/usuarios.php"
           class="text-slate-400 hover:text-slate-600 transition">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div>
            <h1 class="text-2xl font-bold text-dark">Importar usuarios</h1>
            <p class="text-slate-500 text-sm">Carga masiva desde Excel (.xlsx) o CSV</p>
        </div>
    </div>

    <!-- Aviso extensión ZIP no disponible -->
    <?php if (!$xlsxDisponible): ?>
    <div class="bg-yellow-50 border border-yellow-200 text-yellow-800 rounded-xl px-4 py-3 mb-5">
        <p class="font-semibold text-sm flex items-center gap-2 mb-1">
            <i class="fa-solid fa-triangle-exclamation text-yellow-500"></i>
            Soporte Excel (.xlsx) no disponible — usa CSV por ahora
        </p>
        <p class="text-xs leading-relaxed">
            La extensión <code class="bg-yellow-100 px-1 rounded">zip</code> de PHP no está habilitada en XAMPP.
            Para activarla: abre <strong>php.ini</strong> (XAMPP Control Panel → Apache → Config),
            busca <code class="bg-yellow-100 px-1 rounded">;extension=zip</code> y elimina el
            <code class="bg-yellow-100 px-1 rounded">;</code> del inicio. Guarda y reinicia Apache.
            Mientras tanto, guarda tu Excel como <strong>CSV UTF-8</strong>
            (Archivo → Guardar como → CSV UTF-8 (delimitado por comas)).
        </p>
    </div>
    <?php endif; ?>

    <!-- Error de carga -->
    <?php if ($importError): ?>
    <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 mb-5 flex items-center gap-2">
        <i class="fa-solid fa-circle-exclamation"></i>
        <?= htmlspecialchars($importError) ?>
    </div>
    <?php endif; ?>

    <!-- Resultado de importación -->
    <?php if ($resultado): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6 mb-6">
        <h2 class="font-bold text-dark mb-4 flex items-center gap-2">
            <i class="fa-solid fa-chart-simple text-primary"></i> Resultado de la importación
        </h2>

        <!-- Resumen -->
        <div class="grid grid-cols-3 gap-4 mb-5">
            <div class="bg-green-50 border border-green-200 rounded-xl p-4 text-center">
                <p class="text-3xl font-black text-green-700"><?= $resultado['exitosos'] ?></p>
                <p class="text-xs text-green-600 mt-0.5 font-medium">Creados correctamente</p>
            </div>
            <div class="bg-red-50 border border-red-200 rounded-xl p-4 text-center">
                <p class="text-3xl font-black text-red-700"><?= count($resultado['fallidos']) ?></p>
                <p class="text-xs text-red-600 mt-0.5 font-medium">Con errores</p>
            </div>
            <div class="bg-yellow-50 border border-yellow-200 rounded-xl p-4 text-center">
                <p class="text-3xl font-black text-yellow-700"><?= count($resultado['advertencias']) ?></p>
                <p class="text-xs text-yellow-600 mt-0.5 font-medium">Advertencias</p>
            </div>
        </div>

        <?php if (!empty($resultado['fallidos'])): ?>
        <div class="mb-4">
            <p class="text-xs font-semibold text-red-600 uppercase tracking-wide mb-2">
                <i class="fa-solid fa-circle-xmark mr-1"></i>Errores
            </p>
            <ul class="space-y-1 max-h-48 overflow-y-auto">
                <?php foreach ($resultado['fallidos'] as $err): ?>
                <li class="text-xs text-red-700 bg-red-50 rounded-lg px-3 py-1.5">
                    <?= htmlspecialchars($err) ?>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <?php if (!empty($resultado['advertencias'])): ?>
        <div>
            <p class="text-xs font-semibold text-yellow-600 uppercase tracking-wide mb-2">
                <i class="fa-solid fa-triangle-exclamation mr-1"></i>Advertencias
            </p>
            <ul class="space-y-1">
                <?php foreach ($resultado['advertencias'] as $adv): ?>
                <li class="text-xs text-yellow-700 bg-yellow-50 rounded-lg px-3 py-1.5">
                    <?= htmlspecialchars($adv) ?>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <?php if ($resultado['exitosos'] > 0): ?>
        <div class="mt-4 pt-4 border-t border-slate-100">
            <a href="<?= BASE_URL ?>views/administrador/usuarios.php"
               class="inline-flex items-center gap-2 bg-primary hover:bg-blue-500 text-white px-4 py-2 rounded-xl text-sm font-medium transition">
                <i class="fa-solid fa-users"></i> Ver usuarios importados
            </a>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- Formulario de carga -->
        <div class="lg:col-span-2 bg-white rounded-2xl shadow-sm border border-slate-100 p-6">
            <h2 class="font-semibold text-dark mb-1">Subir archivo</h2>
            <p class="text-xs text-slate-400 mb-5">
                <?php if ($xlsxDisponible): ?>
                Formatos admitidos: <strong>.xlsx</strong> (Excel) y <strong>.csv</strong> · Máximo 5 MB
                <?php else: ?>
                Formato admitido: <strong>.csv</strong> · Máximo 5 MB
                <span class="text-yellow-600">(Excel desactivado — activa la extensión ZIP para habilitarlo)</span>
                <?php endif; ?>
            </p>

            <form method="POST" action="<?= BASE_URL ?>routes/import.php" enctype="multipart/form-data" class="space-y-5"
                  id="formImport">
                <input type="hidden" name="action" value="importar">
                <?= Auth::campoCsrf() ?>

                <!-- Zona de drop -->
                <label for="archivoInput"
                       class="flex flex-col items-center justify-center gap-3 border-2 border-dashed border-slate-200 rounded-2xl p-10 cursor-pointer hover:border-primary/50 hover:bg-primary/5 transition group"
                       id="zonaDropLabel">
                    <div class="w-14 h-14 rounded-2xl bg-slate-100 group-hover:bg-primary/10 flex items-center justify-center transition">
                        <i class="fa-solid fa-file-arrow-up text-slate-400 group-hover:text-primary text-2xl transition"></i>
                    </div>
                    <div class="text-center">
                        <p class="text-sm font-medium text-dark">Haz clic o arrastra tu archivo aquí</p>
                        <p class="text-xs text-slate-400 mt-0.5" id="archivoNombre">xlsx · csv · máx. 5 MB</p>
                    </div>
                    <input type="file" id="archivoInput" name="archivo"
                           accept="<?= $xlsxDisponible ? '.xlsx,.csv,.xls' : '.csv' ?>"
                           class="hidden" onchange="mostrarNombre(this)">
                </label>

                <button type="submit" id="btnImportar"
                        class="w-full py-3 rounded-xl bg-primary hover:bg-blue-500 text-white font-semibold text-sm transition flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed"
                        disabled>
                    <i class="fa-solid fa-file-import"></i> Importar usuarios
                </button>
            </form>
        </div>

        <!-- Panel de referencia -->
        <div class="space-y-4">

            <!-- Descargar plantilla -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
                <p class="font-semibold text-dark text-sm mb-1">Plantilla CSV</p>
                <p class="text-xs text-slate-400 mb-3">Descarga la plantilla con el formato correcto. Puedes abrirla y editarla en Excel.</p>
                <a href="<?= BASE_URL ?>routes/import.php?action=plantilla"
                   class="flex items-center gap-2 bg-success/10 hover:bg-success/20 text-success px-4 py-2 rounded-xl text-sm font-medium transition">
                    <i class="fa-solid fa-download"></i> Descargar plantilla
                </a>
            </div>

            <!-- Columnas -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">
                <p class="font-semibold text-dark text-sm mb-3">Columnas del archivo</p>
                <div class="space-y-2">
                    <?php
                    $cols = [
                        ['nombre',              'text-red-500',    'Obligatorio'],
                        ['apellido',            'text-red-500',    'Obligatorio'],
                        ['documento_identidad', 'text-red-500',    'Obligatorio'],
                        ['email',               'text-red-500',    'Obligatorio'],
                        ['rol',                 'text-red-500',    'Obligatorio · titular / administrador / contador / celador / convivencia'],
                        ['password',            'text-red-500',    'Obligatorio · mín. 8 caracteres'],
                        ['telefono',            'text-slate-400',  'Opcional'],
                        ['torre',               'text-warning',    'Obligatorio para titular · se crea automáticamente si no existe'],
                        ['apartamento',         'text-warning',    'Obligatorio para titular · p.ej: 101 · se crea si no existe'],
                        ['dia_cobro',           'text-warning',    'Obligatorio para titular · 1–28'],
                        ['carro',               'text-slate-400',  'Opcional · placa del carro (ABC123 o ABC 123). Si tiene varios: 1.ABC123 2.DEF456 (máx. 5)'],
                        ['moto',                'text-slate-400',  'Opcional · placa de la moto, mismo formato (se aceptan espacios). El tipo de vehículo se deduce de estas dos columnas'],
                    ];
                    foreach ($cols as [$col, $color, $desc]):
                    ?>
                    <div class="flex items-start gap-2">
                        <code class="text-[10px] bg-slate-100 text-slate-700 px-1.5 py-0.5 rounded font-mono whitespace-nowrap mt-0.5"><?= $col ?></code>
                        <p class="text-[11px] <?= $color ?> leading-snug"><?= $desc ?></p>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

        </div>
    </div>
</main>

<script>
function mostrarNombre(input) {
    const label = document.getElementById('archivoNombre');
    const btn   = document.getElementById('btnImportar');
    if (input.files.length) {
        label.textContent = input.files[0].name;
        btn.disabled = false;
    } else {
        label.textContent = 'xlsx · csv · máx. 5 MB';
        btn.disabled = true;
    }
}

// Drag & drop
const zona = document.getElementById('zonaDropLabel');
zona.addEventListener('dragover',  e => { e.preventDefault(); zona.classList.add('border-primary/50','bg-primary/5'); });
zona.addEventListener('dragleave', () => zona.classList.remove('border-primary/50','bg-primary/5'));
zona.addEventListener('drop', e => {
    e.preventDefault();
    zona.classList.remove('border-primary/50','bg-primary/5');
    const file = e.dataTransfer.files[0];
    if (!file) return;
    const input = document.getElementById('archivoInput');
    const dt = new DataTransfer();
    dt.items.add(file);
    input.files = dt.files;
    mostrarNombre(input);
});

document.getElementById('formImport')?.addEventListener('submit', () => {
    const btn = document.getElementById('btnImportar');
    if (btn) btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Procesando…';
});
</script>

</div></body></html>
