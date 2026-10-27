<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/TicketModel.php';

Auth::requerir(['celador', 'titular']);

$tm         = new TicketModel();
$rol        = $_SESSION['usuario_rol'] ?? '';
$categorias = $tm->getCategorias($rol);
$esCelador  = $rol === 'celador';
$esTitular  = $rol === 'titular';
// Tanto el celador como el titular pueden señalar un «posible implicado». Solo esos dos
// roles llegan a este formulario (Auth::requerir al inicio), así que los apartamentos se
// cargan para ambos.
$puedeImplicado = $esCelador || $esTitular;
$torres         = $puedeImplicado ? $tm->getTorres() : [];
$apartamentos   = $puedeImplicado ? $tm->getApartamentosConTorre() : [];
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

    <?php if ($esTitular): ?>
    <!-- Modal de aviso previo -->
    <div id="modalAvisoTitular" class="fixed inset-0 bg-slate-900/60 flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-2xl shadow-xl max-w-md w-full p-6">
            <div class="flex items-start gap-3 text-amber-600 mb-3">
                <i class="fa-solid fa-triangle-exclamation text-2xl mt-0.5"></i>
                <h2 class="text-lg font-bold text-dark">Antes de reportar</h2>
            </div>
            <p class="text-slate-600 text-sm mb-6">
                Reporte un caso únicamente si requiere atención y seguimiento. Valide previamente con el recorredor si el caso ya se reportó, para no generar un doble reporte de una misma situación.
            </p>
            <button type="button" onclick="aceptarTerminosTicket()"
                    class="w-full bg-primary hover:bg-blue-500 text-white font-semibold py-3 rounded-xl transition shadow-lg shadow-primary/30 text-sm">
                Acepto los términos
            </button>
        </div>
    </div>
    <?php endif; ?>

    <form method="POST"
          action="<?= BASE_URL ?>routes/tickets.php"
          enctype="multipart/form-data"
          class="space-y-5 bg-white rounded-2xl shadow-sm border border-slate-100 p-6<?= $esTitular ? ' hidden' : '' ?>"
          <?= $esTitular ? 'id="formNuevaSolicitud"' : '' ?>>
        <input type="hidden" name="action" value="crear">
        <?= Auth::campoCsrf() ?>

        <!-- Categoría -->
        <div>
            <label for="celCategoria" class="block text-sm font-medium text-slate-700 mb-1.5">Categoría</label>
            <select id="celCategoria" name="categoria_id" required
                    data-buscador
                    data-buscador-placeholder="Buscar categoría…"
                    data-buscador-envoltura="relative w-full"
                    data-buscador-input="w-full pl-9 pr-8 py-3 bg-white border border-slate-200 rounded-xl text-slate-700 truncate placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-primary/40"
                    class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-primary/40 bg-white">
                <option value="">Selecciona una categoría…</option>
                <?php foreach ($categorias as $cat): ?>
                <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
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

        <?php if ($puedeImplicado): ?>
        <!-- Posible implicado (opcional) -->
        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
            <p class="text-sm font-semibold text-dark">Posible implicado</p>
            <p class="text-xs text-slate-500 mt-0.5 mb-3">
                Opcional. Si el reporte apunta a una unidad concreta, indícala. Déjalo vacío si no aplica.
            </p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="celTorre" class="block text-xs font-medium text-slate-600 mb-1.5">Torre</label>
                    <select id="celTorre" onchange="filtrarApartamentos()"
                            class="w-full px-4 py-2.5 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-primary/40 bg-white text-sm">
                        <option value="">Todas</option>
                        <?php foreach ($torres as $tr): ?>
                        <option value="<?= (int) $tr['id'] ?>"><?= htmlspecialchars($tr['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="celApartamento" class="block text-xs font-medium text-slate-600 mb-1.5">Apartamento</label>
                    <select id="celApartamento" name="apartamento_id"
                            class="w-full px-4 py-2.5 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-primary/40 bg-white text-sm">
                        <option value="">Sin especificar</option>
                    </select>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Evidencia (foto / PDF) -->
        <div>
            <label for="evidencia" class="block text-sm font-medium text-slate-700 mb-1.5">
                Evidencia <span class="text-slate-400 font-normal">(foto o PDF, máx. 5 MB)</span>
            </label>
            <button type="button" id="dropZone"
                    class="block w-full border-2 border-dashed border-slate-200 rounded-xl p-6 text-center cursor-pointer hover:border-primary/50 transition"
                    aria-label="Adjuntar evidencia: toca para seleccionar foto o archivo"
                    onclick="document.getElementById('evidencia').click()">
                <i class="fa-solid fa-camera text-slate-300 text-3xl mb-2"></i>
                <span class="block text-slate-400 text-sm">Toca para tomar foto o adjuntar archivo</span>
                <span id="fileName" class="block text-primary text-sm font-medium mt-1 hidden"></span>
            </button>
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
function aceptarTerminosTicket() {
    document.getElementById('modalAvisoTitular')?.classList.add('hidden');
    document.getElementById('formNuevaSolicitud')?.classList.remove('hidden');
}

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
<?php if ($puedeImplicado): ?>
const APARTAMENTOS = <?= json_encode($apartamentos, JSON_UNESCAPED_UNICODE) ?>;

// El <select> se reconstruye en vez de ocultar <option> con CSS: varios navegadores
// ignoran el display:none dentro de un select.
function filtrarApartamentos() {
    const torreId = document.getElementById('celTorre').value;
    const sel     = document.getElementById('celApartamento');
    const previo  = sel.value;

    sel.innerHTML = '';
    const vacio = document.createElement('option');
    vacio.value = '';
    vacio.textContent = 'Sin especificar';
    sel.appendChild(vacio);

    APARTAMENTOS
        .filter(a => !torreId || String(a.torre_id) === torreId)
        .forEach(a => {
            const o = document.createElement('option');
            o.value = a.id;
            o.textContent = a.torre + ' - Apto ' + a.numero;
            sel.appendChild(o);
        });

    // Conserva la selección previa si sigue disponible tras filtrar
    if (previo && sel.querySelector('option[value="' + previo + '"]')) sel.value = previo;
}
document.addEventListener('DOMContentLoaded', filtrarApartamentos);
<?php endif; ?>
</script>

</div><!-- cierre sidebar -->
</body>
</html>
