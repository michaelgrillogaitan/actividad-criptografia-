<?php
/**
 * Widget de Chatbot – Habbit
 *
 * Incluir al final de cualquier vista que lo requiera, justo antes de </body>:
 *   <?php include_once __DIR__ . '/../layouts/chatbot_widget.php'; ?>
 *
 * Roles soportados: administrador | celador | convivencia
 * Solo se muestra para esos tres roles.
 */

$rolActual    = $_SESSION['usuario_rol'] ?? '';
if ($rolActual === 'ingeniero') { $rolActual = 'administrador'; }
$rolesPermitidos = ['administrador', 'celador', 'convivencia'];

if (!in_array($rolActual, $rolesPermitidos, true)) return;

// Endpoint PHP del chatbot (no requiere Node.js)
$chatbotApiUrl = BASE_URL . 'routes/chatbot.php';

// Logo del asistente. Es el de Habbit, no el del conjunto: ese lo sube el admin
// y se resuelve con habbit_logo_conjunto().
// Es un PNG con fondo TRANSPARENTE sacado de logo_chat_boot.jpeg (que trae el gris
// oscuro pegado): así el fondo lo pone el contenedor con bg-white, que dark.css
// convierte en el color de tarjeta oscuro, y el logo sigue al tema claro u oscuro.
$chatbotLogo = BASE_URL . 'assets/logos/logo_chat_boot.png';

// Avatar del bot. Se arma una sola vez porque lo usan tanto el HTML estático de
// abajo como los mensajes que construye el JS (allí llega como AVATAR_BOT).
$avatarBot = '<div class="w-7 h-7 rounded-full overflow-hidden flex-shrink-0 mt-0.5 p-0.5 bg-white border border-slate-200">'
           . '<img src="' . htmlspecialchars($chatbotLogo) . '" alt="" class="w-full h-full object-contain">'
           . '</div>';
?>

<!-- ── Botón flotante ─────────────────────────────────────────────────────── -->
<button id="chatbotToggle"
        aria-label="Abrir a Flynn, el asistente de convivencia"
        class="fixed bottom-6 right-6 z-50 w-14 h-14 rounded-full shadow-lg overflow-hidden
               bg-white border border-slate-200 text-primary flex items-center justify-center
               transition-all duration-200 hover:scale-110">
    <!-- Cerrado: el logo sobre el fondo del tema. Abierto: se oculta y queda la X.
         Se alternan con `hidden` porque el logo es un <img> y no
         admite el cambio de clase de Font Awesome que se le hacía al <i>. -->
    <img id="chatbotToggleLogo" src="<?= htmlspecialchars($chatbotLogo) ?>" alt=""
         class="w-full h-full object-contain p-2">
    <i id="chatbotToggleIcon" class="fa-solid fa-xmark text-xl hidden"></i>
</button>

<!-- ── Panel del chat ──────────────────────────────────────────────────────── -->
<div id="chatbotPanel"
     class="fixed bottom-24 right-6 z-50 w-96 max-w-[calc(100vw-1.5rem)]
            bg-white rounded-2xl shadow-2xl border border-slate-200
            flex flex-col overflow-hidden transition-all duration-300
            translate-y-4 opacity-0 pointer-events-none"
     style="height: 520px;">

    <!-- Header -->
    <div class="flex items-center gap-3 px-4 py-3 border-b border-slate-100"
         style="background: linear-gradient(135deg,#38b6ff,#1ea0f0)">
        <div class="w-9 h-9 rounded-full overflow-hidden flex-shrink-0 p-1 bg-white ring-2 ring-white/40">
            <img src="<?= htmlspecialchars($chatbotLogo) ?>" alt="" class="w-full h-full object-contain">
        </div>
        <div class="flex-1 min-w-0">
            <p class="text-white font-semibold text-sm leading-none">Flynn</p>
            <p class="text-blue-100 text-xs mt-0.5 capitalize">
                Modo: <?= htmlspecialchars($rolActual) ?>
            </p>
        </div>
        <button id="chatbotClose"
                class="text-white/80 hover:text-white transition p-1 rounded-lg hover:bg-white/10"
                aria-label="Cerrar">
            <i class="fa-solid fa-xmark text-lg"></i>
        </button>
    </div>

    <!-- Mensajes -->
    <div id="chatbotMessages"
         class="flex-1 overflow-y-auto px-4 py-4 space-y-3"
         role="log" aria-live="polite">

        <!-- Mensaje inicial del bot -->
        <div class="flex gap-2">
            <?= $avatarBot ?>
            <div class="bg-slate-100 rounded-2xl rounded-tl-none px-4 py-2.5 max-w-[80%]">
                <p class="text-slate-700 text-sm leading-relaxed">
                    Hola, soy Flynn, el asistente de convivencia. Puedo responder preguntas
                    basadas en el <strong>Manual de Convivencia</strong> del conjunto.
                    ¿En qué te puedo ayudar?
                </p>
            </div>
        </div>
    </div>

    <!-- Input -->
    <div class="px-4 py-3 border-t border-slate-100 bg-white">
        <form id="chatbotForm" class="flex gap-2">
            <input type="text"
                   id="chatbotInput"
                   aria-label="Escribe tu pregunta al asistente"
                   placeholder="Escribe tu pregunta..."
                   maxlength="1000"
                   autocomplete="off"
                   class="flex-1 text-sm border border-slate-200 rounded-xl px-3.5 py-2.5
                          focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/20
                          bg-slate-50 text-slate-800 placeholder-slate-400">
            <button type="submit"
                    id="chatbotSendBtn"
                    class="w-10 h-10 rounded-xl bg-primary text-white flex items-center justify-center
                           hover:bg-blue-500 transition disabled:opacity-50 disabled:cursor-not-allowed flex-shrink-0">
                <i class="fa-solid fa-paper-plane text-sm"></i>
            </button>
        </form>
        <p class="text-xs text-slate-400 mt-1.5 text-center">
            Respuestas basadas exclusivamente en el reglamento del conjunto.
        </p>
    </div>
</div>

<script>
(function () {
    const CHATBOT_API = <?= json_encode($chatbotApiUrl) ?>;
    const USER_ROLE   = <?= json_encode($rolActual) ?>;
    const AVATAR_BOT  = <?= json_encode($avatarBot) ?>;

    const panel      = document.getElementById('chatbotPanel');
    const toggleBtn  = document.getElementById('chatbotToggle');
    const toggleIcon = document.getElementById('chatbotToggleIcon');
    const toggleLogo = document.getElementById('chatbotToggleLogo');
    const closeBtn   = document.getElementById('chatbotClose');
    const messages   = document.getElementById('chatbotMessages');
    const form       = document.getElementById('chatbotForm');
    const input      = document.getElementById('chatbotInput');
    const sendBtn    = document.getElementById('chatbotSendBtn');

    let isOpen = false;

    const msgInicial = `<div class="flex gap-2">
        ${AVATAR_BOT}
        <div class="bg-slate-100 rounded-2xl rounded-tl-none px-4 py-2.5 max-w-[80%]">
            <p class="text-slate-700 text-sm leading-relaxed">
                Hola, soy Flynn, el asistente de convivencia. Puedo responder preguntas
                basadas en el <strong>Manual de Convivencia</strong> del conjunto.
                ¿En qué te puedo ayudar?
            </p>
        </div>
    </div>`;

    // ── Abrir / cerrar ────────────────────────────────────────────────────────
    function openPanel() {
        isOpen = true;
        panel.classList.remove('translate-y-4', 'opacity-0', 'pointer-events-none');
        toggleLogo.classList.add('hidden');
        toggleIcon.classList.remove('hidden');
        input.focus();
    }

    function closePanel() {
        isOpen = false;
        panel.classList.add('translate-y-4', 'opacity-0', 'pointer-events-none');
        toggleLogo.classList.remove('hidden');
        toggleIcon.classList.add('hidden');
        // Limpiar historial en servidor y resetear UI
        fetch(CHATBOT_API + '?action=limpiar').catch(() => {});
        messages.innerHTML = msgInicial;
    }

    function togglePanel() {
        isOpen ? closePanel() : openPanel();
    }

    toggleBtn.addEventListener('click', togglePanel);
    closeBtn.addEventListener('click', closePanel);

    // ── Renderizar mensaje ────────────────────────────────────────────────────
    function appendMessage(text, sender) {
        const isBot   = sender === 'bot';
        const wrapper = document.createElement('div');
        wrapper.className = 'flex gap-2' + (isBot ? '' : ' justify-end');

        const avatar = isBot ? AVATAR_BOT : '';

        // Convertir saltos de línea y listas básicas del bot
        const formattedText = isBot
            ? text
                .replaceAll(/\n{2,}/g, '</p><p class="mt-2">')
                .replaceAll('\n', '<br>')
                .replaceAll(/^\* (.+)$/gm, '<li class="ml-4 list-disc">$1</li>')
                .replaceAll(/^(\d+)\. (.+)$/gm, '<li class="ml-4 list-decimal">$2</li>')
            : escapeHtml(text);

        const bubble = document.createElement('div');
        bubble.className = isBot
            ? 'bg-slate-100 rounded-2xl rounded-tl-none px-4 py-2.5 max-w-[82%] text-slate-700 text-sm leading-relaxed'
            : 'bg-primary text-white rounded-2xl rounded-tr-none px-4 py-2.5 max-w-[82%] text-sm leading-relaxed';

        bubble.innerHTML = isBot ? `<p>${formattedText}</p>` : escapeHtml(text);

        wrapper.innerHTML = avatar;
        wrapper.appendChild(bubble);
        messages.appendChild(wrapper);
        messages.scrollTop = messages.scrollHeight;
    }

    function appendTyping() {
        const el = document.createElement('div');
        el.id = 'chatbotTyping';
        el.className = 'flex gap-2';
        el.innerHTML = `
            ${AVATAR_BOT}
            <div class="bg-slate-100 rounded-2xl rounded-tl-none px-4 py-3 flex gap-1.5 items-center">
                <span class="w-2 h-2 bg-slate-400 rounded-full animate-bounce" style="animation-delay:0ms"></span>
                <span class="w-2 h-2 bg-slate-400 rounded-full animate-bounce" style="animation-delay:150ms"></span>
                <span class="w-2 h-2 bg-slate-400 rounded-full animate-bounce" style="animation-delay:300ms"></span>
            </div>`;
        messages.appendChild(el);
        messages.scrollTop = messages.scrollHeight;
    }

    function removeTyping() {
        document.getElementById('chatbotTyping')?.remove();
    }

    function escapeHtml(str) {
        return str.replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;');
    }

    // ── Enviar mensaje ────────────────────────────────────────────────────────
    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        const text = input.value.trim();
        if (!text) return;

        appendMessage(text, 'user');
        input.value = '';
        sendBtn.disabled = true;
        appendTyping();

        try {
            const res  = await fetch(CHATBOT_API, {
                method:  'POST',
                headers: { 'Content-Type': 'application/json' },
                body:    JSON.stringify({ message: text, role: USER_ROLE }),
            });

            const data = await res.json();
            removeTyping();

            if (data.success) {
                appendMessage(data.answer, 'bot');
            } else {
                appendMessage('⚠️ ' + (data.error || 'Ocurrió un error. Intenta de nuevo.'), 'bot');
            }
        } catch (err) {
            removeTyping();
            appendMessage('⚠️ No se pudo conectar con el asistente. Intenta de nuevo en un momento.', 'bot');
        } finally {
            sendBtn.disabled = false;
            input.focus();
        }
    });
})();
</script>
