<?php
require_once __DIR__ . '/../../config/config.php';
Auth::requerir('administrador');
$pageTitle = 'Configuración del Chatbot – Habbit';
include_once __DIR__ . '/../layouts/head.php';
include_once __DIR__ . '/../layouts/sidebar.php';

// Token de admin leído desde variable de entorno o config
$adminToken = defined('CHATBOT_ADMIN_TOKEN') ? CHATBOT_ADMIN_TOKEN : 'configura_CHATBOT_ADMIN_TOKEN';
$chatbotBase = 'http://localhost:3001/api';
?>

<main class="p-6 max-w-3xl mx-auto">

    <div class="mb-6">
        <h1 class="text-2xl font-bold text-dark">Configuración del Chatbot</h1>
        <p class="text-slate-500 text-sm mt-1">
            Carga el Manual de Convivencia para que el asistente pueda responder preguntas.
        </p>
    </div>

    <!-- Estado del manual -->
    <div id="manualStatus"
         class="bg-slate-50 border border-slate-200 rounded-xl p-4 mb-6 flex items-center gap-3">
        <i class="fa-solid fa-circle-notch fa-spin text-primary"></i>
        <span class="text-slate-500 text-sm">Verificando estado del manual…</span>
    </div>

    <!-- Formulario de carga -->
    <div class="bg-white rounded-xl border border-slate-200 p-6">
        <h2 class="text-base font-semibold text-dark mb-4">
            <i class="fa-solid fa-file-arrow-up text-primary mr-2"></i>
            Cargar o actualizar el Manual de Convivencia
        </h2>

        <form id="uploadForm" class="space-y-4">
            <div>
                <label for="manualFile" class="block text-sm font-medium text-slate-700 mb-1.5">
                    Archivo (PDF o TXT, máx. 20 MB)
                </label>
                <input type="file" id="manualFile" name="manual"
                       accept=".pdf,.txt,.text"
                       class="block w-full text-sm text-slate-600
                              file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0
                              file:text-sm file:font-semibold file:bg-primary/10 file:text-primary
                              hover:file:bg-primary/20 cursor-pointer">
            </div>

            <button type="submit" id="uploadBtn"
                    class="flex items-center gap-2 bg-primary text-white px-5 py-2.5 rounded-xl
                           font-semibold text-sm hover:bg-blue-500 transition disabled:opacity-50">
                <i id="uploadIcon" class="fa-solid fa-upload"></i>
                Subir y procesar manual
            </button>
        </form>

        <!-- Feedback de la carga -->
        <div id="uploadFeedback" class="hidden mt-4 rounded-xl px-4 py-3 text-sm flex items-start gap-2"></div>
    </div>

    <!-- Info de uso -->
    <div class="bg-blue-50 border border-blue-200 rounded-xl p-5 mt-6 text-sm text-blue-800 space-y-1">
        <p class="font-semibold text-blue-900">
            <i class="fa-solid fa-circle-info mr-1"></i> ¿Cómo funciona?
        </p>
        <ul class="list-disc list-inside space-y-1 text-blue-700">
            <li>El sistema divide el manual en fragmentos y los indexa localmente en este servidor.</li>
            <li>Cuando un usuario pregunta algo, se buscan los fragmentos más relevantes y se le envían a la IA como contexto.</li>
            <li>La IA solo responde con lo que está en el manual. Si no lo encuentra, informa que no está estipulado.</li>
            <li>El manual <strong>no sale de este servidor</strong>: solo los fragmentos relevantes de cada pregunta se envían a Google.</li>
        </ul>
    </div>
</main>

<script>
(function () {
    const BASE    = <?= json_encode($chatbotBase) ?>;
    const TOKEN   = <?= json_encode($adminToken) ?>;
    const STATUS  = document.getElementById('manualStatus');
    const FORM    = document.getElementById('uploadForm');
    const FBCK    = document.getElementById('uploadFeedback');
    const BTN     = document.getElementById('uploadBtn');
    const ICON    = document.getElementById('uploadIcon');

    // ── Verificar estado del manual ─────────────────────────────────────────
    fetch(`${BASE}/admin/manual-status`, {
        headers: { 'X-Admin-Token': TOKEN }
    })
    .then(r => r.json())
    .then(data => {
        if (data.loaded) {
            const date = new Date(data.updatedAt).toLocaleString('es-CO');
            STATUS.innerHTML = `
                <i class="fa-solid fa-circle-check text-green-500 text-lg"></i>
                <div>
                    <p class="text-sm font-semibold text-green-700">Manual cargado correctamente</p>
                    <p class="text-xs text-slate-500">
                        ${escapeHtml(data.originalName)} · ${data.totalChunks} fragmentos · Actualizado: ${date}
                    </p>
                </div>`;
            STATUS.className = STATUS.className.replace('bg-slate-50 border-slate-200', 'bg-green-50 border-green-200');
        } else {
            STATUS.innerHTML = `
                <i class="fa-solid fa-triangle-exclamation text-yellow-500 text-lg"></i>
                <div>
                    <p class="text-sm font-semibold text-yellow-700">Manual no cargado</p>
                    <p class="text-xs text-slate-500">Sube el Manual de Convivencia para activar el chatbot.</p>
                </div>`;
            STATUS.className = STATUS.className.replace('bg-slate-50 border-slate-200', 'bg-yellow-50 border-yellow-200');
        }
    })
    .catch(() => {
        STATUS.innerHTML = `
            <i class="fa-solid fa-circle-xmark text-red-500 text-lg"></i>
            <p class="text-sm text-red-600">No se pudo conectar con el servicio del chatbot (puerto 3001).</p>`;
    });

    // ── Upload del manual ───────────────────────────────────────────────────
    FORM.addEventListener('submit', async function (e) {
        e.preventDefault();
        const file = document.getElementById('manualFile')?.files[0];
        if (!file) {
            showFeedback('error', 'Selecciona un archivo PDF o TXT primero.');
            return;
        }

        BTN.disabled = true;
        ICON.className = 'fa-solid fa-circle-notch fa-spin';

        const fd = new FormData();
        fd.append('manual', file);

        try {
            const res  = await fetch(`${BASE}/admin/upload-manual`, {
                method: 'POST',
                headers: { 'X-Admin-Token': TOKEN },
                body: fd,
            });
            const data = await res.json();

            if (data.success) {
                showFeedback('success',
                    `✅ Manual procesado: ${data.summary.totalChunks} fragmentos indexados.`);
                setTimeout(() => location.reload(), 2000);
            } else {
                showFeedback('error', data.error || 'Error al procesar el archivo.');
            }
        } catch (err) {
            showFeedback('error', 'No se pudo conectar con el servicio del chatbot.');
        } finally {
            BTN.disabled  = false;
            ICON.className = 'fa-solid fa-upload';
        }
    });

    function showFeedback(type, msg) {
        FBCK.className = FBCK.className.replace('hidden', '');
        FBCK.classList.remove('hidden', 'bg-green-50','border-green-200','text-green-700',
                                        'bg-red-50','border-red-200','text-red-700');
        if (type === 'success') {
            FBCK.classList.add('bg-green-50','border','border-green-200','text-green-700');
        } else {
            FBCK.classList.add('bg-red-50','border','border-red-200','text-red-700');
        }
        FBCK.textContent = msg;
    }

    function escapeHtml(str) {
        return str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
    }
})();
</script>

<?php include_once __DIR__ . '/../layouts/chatbot_widget.php'; ?>
</body></html>
