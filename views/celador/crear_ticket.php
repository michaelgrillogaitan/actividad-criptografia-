<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/TicketModel.php';

Auth::requerir(['celador', 'titular']);

$tm         = new TicketModel();
$categorias = $tm->getCategorias($_SESSION['usuario_rol'] ?? '');
$pageTitle  = 'Nueva Solicitud – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-4 sm:p-6 min-h-screen max-w-2xl mx-auto">
    <div class="mb-6">
        <a href="mis_tickets.php" class="text-primary text-sm flex items-center gap-1.5 mb-3 hover:underline">
            <i class="fa-solid fa-arrow-left text-xs"></i> Volver
        </a>
        <h1 class="text-2xl font-bold text-dark">Reportar incidencia</h1>
        <p class="text-slate-500 text-sm">Documenta el problema con el mayor detalle posible.</p>
    </div>

    <?php include_once __DIR__ . '/../layouts/_alert.php'; ?>

    <form method="POST"
          action="<?= BASE_URL ?>routes/tickets.php"
          enctype="multipart/form-data"
          class="space-y-5 bg-white rounded-2xl shadow-sm border border-slate-100 p-6">
        <input type="hidden" name="action" value="crear">
        <?= Auth::campoCsrf() ?>

        <!-- Categoría -->
        <div>
            <label for="celCategoria" class="block text-sm font-medium text-slate-700 mb-1.5">Categoría</label>
            <select id="celCategoria" name="categoria_id" required
                    class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-primary/40 bg-white">
                <option value="">Selecciona una categoría…</option>
                <?php foreach ($categorias as $cat): ?>
                <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Prioridad -->
        <div>
            <p class="block text-sm font-medium text-slate-700 mb-1.5">Prioridad</p>
            <div class="grid grid-cols-3 gap-3">
                <?php foreach (['baja' => '🟢 Baja', 'media' => '🟡 Media', 'alta' => '🔴 Alta'] as $val => $lbl): ?>
                <label class="cursor-pointer">
                    <input type="radio" name="prioridad" value="<?= $val ?>"
                           class="peer hidden" <?= $val === 'media' ? 'checked' : '' ?>>
                    <div class="text-center py-2.5 rounded-xl border-2 border-slate-200
                                peer-checked:border-primary peer-checked:bg-primary/5 text-sm font-medium transition">
                        <?= $lbl ?>
                    </div>
                </label>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Título -->
        <div>
            <label for="celTitulo" class="block text-sm font-medium text-slate-700 mb-1.5">Título</label>
            <input id="celTitulo" type="text" name="titulo" required maxlength="120"
                   placeholder="Describe brevemente el problema…"
                   class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-primary/40 bg-white">
        </div>

        <!-- Descripción -->
        <div>
            <label for="celDescripcion" class="block text-sm font-medium text-slate-700 mb-1.5">Descripción detallada</label>
            <textarea id="celDescripcion" name="descripcion" required rows="5"
                      placeholder="Ubicación, hora, personas involucradas, etc."
                      class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-primary/40 bg-white resize-none"></textarea>
        </div>

        <!-- Evidencia (foto / PDF) -->
        <div>
            <label for="evidencia" class="block text-sm font-medium text-slate-700 mb-1.5">
                Evidencia <span class="text-slate-400 font-normal">(foto o PDF, máx. 5 MB)</span>
            </label>
            <div id="dropZone"
                 class="border-2 border-dashed border-slate-200 rounded-xl p-6 text-center cursor-pointer hover:border-primary/50 transition"
                 role="button"
                 tabindex="0"
                 aria-label="Adjuntar evidencia: toca para seleccionar foto o archivo"
                 onclick="document.getElementById('evidencia').click()"
                 onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();document.getElementById('evidencia').click()}">
                <i class="fa-solid fa-camera text-slate-300 text-3xl mb-2"></i>
                <p class="text-slate-400 text-sm">Toca para tomar foto o adjuntar archivo</p>
                <p id="fileName" class="text-primary text-sm font-medium mt-1 hidden"></p>
            </div>
            <input type="file" id="evidencia" name="evidencia"
                   accept="image/*,.pdf" capture="environment" class="hidden"
                   onchange="mostrarNombre(this)">
            <!-- Vista previa de imagen -->
            <img id="preview" alt="Vista previa de la evidencia seleccionada" class="mt-3 rounded-xl max-h-48 object-cover hidden w-full">
        </div>

        <button type="submit"
                class="w-full bg-primary hover:bg-blue-500 text-white font-semibold py-3.5 rounded-xl transition shadow-lg shadow-primary/30 text-sm">
            <i class="fa-solid fa-paper-plane mr-2"></i>Enviar reporte
        </button>
    </form>
</main>

<script>
function mostrarNombre(input) {
    const file = input.files[0];
    if (!file) return;
    setTxt('fileName', file.name);
    document.getElementById('fileName')?.classList.remove('hidden');

    if (file.type.startsWith('image/')) {
        const reader = new FileReader();
        reader.onload = e => {
            const prev = document.getElementById('preview');
            prev.src = e.target.result;
            prev.classList.remove('hidden');
        };
        reader.readAsDataURL(file);
    }
}
</script>

</div><!-- cierre sidebar -->
</body>
</html>
