<?php
$rol    = $_SESSION['usuario_rol']    ?? '';
$nombre = $_SESSION['usuario_nombre'] ?? 'Usuario';

$base  = BASE_URL . 'views/';
$menus = [
    'titular' => [
        ['icon' => 'fa-house',          'label' => 'Inicio',          'href' => $base . 'titular/dashboard.php'],
        ['icon' => 'fa-file-invoice',   'label' => 'Estado de Cuenta','href' => $base . 'titular/estado_cuenta.php'],
        ['icon' => 'fa-ticket',         'label' => 'Mis Solicitudes', 'href' => $base . 'titular/mis_tickets.php'],
        ['icon' => 'fa-calendar-check', 'label' => 'Reservas',        'href' => $base . 'titular/reservas.php'],
        ['icon' => 'fa-newspaper',      'label' => 'Noticias',        'href' => $base . 'titular/noticias.php'],
        ['icon' => 'fa-users',          'label' => 'Mis Residentes',  'href' => $base . 'titular/mis_residentes.php'],
    ],
    'administrador' => [
        ['icon' => 'fa-house',               'label' => 'Inicio',              'href' => $base . 'administrador/dashboard.php'],
        ['icon' => 'fa-user-group',          'label' => 'Usuarios',            'href' => $base . 'administrador/usuarios.php'],
        ['icon' => 'fa-building',            'label' => 'Apartamentos',        'href' => $base . 'administrador/apartamentos.php'],
        ['icon' => 'fa-id-badge',            'label' => 'Parqueaderos',        'href' => $base . 'administrador/parqueaderos.php'],
        ['icon' => 'fa-credit-card',         'label' => 'Cartera y Financiero','href' => $base . 'administrador/facturas.php'],
        ['icon' => 'fa-chart-bar',           'label' => 'Reportes',            'href' => $base . 'contador/reporte.php'],
        ['icon' => 'fa-ticket',              'label' => 'Solicitudes',         'href' => $base . 'administrador/tickets.php'],
        ['icon' => 'fa-list-check',          'label' => 'Encuestas',           'href' => $base . 'administrador/encuestas.php'],
        ['icon' => 'fa-calendar-check',      'label' => 'Reservas',            'href' => $base . 'administrador/reservas.php'],
        ['icon' => 'fa-newspaper',           'label' => 'Noticias',            'href' => $base . 'administrador/noticias.php'],
        ['icon' => 'fa-file-pen',            'label' => 'Auditoría',           'href' => $base . 'administrador/auditoria.php'],
        ['icon' => 'fa-robot',               'label' => 'Chatbot',             'href' => $base . 'administrador/chatbot_config.php'],
    ],
    'contador' => [
        ['icon' => 'fa-house',       'label' => 'Inicio',   'href' => $base . 'contador/dashboard.php'],
        ['icon' => 'fa-chart-bar',   'label' => 'Reportes', 'href' => $base . 'contador/reporte.php'],
        ['icon' => 'fa-file-export', 'label' => 'Exportar', 'href' => $base . 'contador/exportar.php'],
    ],
    'celador' => [
        ['icon' => 'fa-house',          'label' => 'Inicio',           'href' => $base . 'celador/dashboard.php'],
        ['icon' => 'fa-circle-plus',    'label' => 'Nueva Solicitud',  'href' => $base . 'celador/crear_ticket.php'],
        ['icon' => 'fa-list-check',     'label' => 'Mis Solicitudes',  'href' => $base . 'celador/mis_tickets.php'],
        ['icon' => 'fa-building',       'label' => 'Mapa de Torres',   'href' => $base . 'administrador/apartamentos.php'],
        ['icon' => 'fa-square-parking', 'label' => 'Parqueaderos',     'href' => $base . 'administrador/parqueaderos.php'],
    ],
    'convivencia' => [
        ['icon' => 'fa-house',     'label' => 'Inicio',                'href' => $base . 'convivencia/dashboard.php'],
        ['icon' => 'fa-handshake', 'label' => 'Solicitudes asignadas', 'href' => $base . 'convivencia/tickets.php'],
    ],
];

$links = $menus[$rol] ?? [];
?>

<!-- ── Barra superior móvil ──────────────────────────────── -->
<div class="md:hidden fixed top-0 left-0 right-0 h-14 border-b border-slate-200 z-50 flex items-center px-4 gap-3 shadow-sm" style="background-color:#E3F0FC">
    <button id="hamburgerBtn"
            class="text-slate-600 p-2 rounded-lg hover:bg-slate-100 transition"
            aria-label="Abrir menú">
        <i class="fa-solid fa-bars text-lg"></i>
    </button>
    <div class="flex items-center gap-2">
        <!-- Logo compacto móvil -->
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" width="28" height="28">
            <rect width="32" height="32" rx="8" fill="#dbeafe"/>
            <rect x="5" y="10" width="14" height="16" rx="1" fill="#1d4ed8"/>
            <rect x="7" y="6"  width="10" height="6"  rx="1" fill="#1d4ed8"/>
            <rect x="7"  y="13" width="3.5" height="3" rx="0.5" fill="white" fill-opacity="0.85"/>
            <rect x="12" y="13" width="3.5" height="3" rx="0.5" fill="white" fill-opacity="0.85"/>
            <rect x="7"  y="18" width="3.5" height="3" rx="0.5" fill="white" fill-opacity="0.85"/>
            <rect x="12" y="18" width="3.5" height="3" rx="0.5" fill="white" fill-opacity="0.85"/>
            <path d="M17 17 C18 10 28 9 27 17 C24 23 17 17 17 17Z" fill="#22c55e"/>
            <!-- Badge H -->
            <circle cx="26" cy="22" r="6" fill="#38b6ff"/>
            <text x="26" y="26" text-anchor="middle" fill="white" font-size="7" font-weight="bold" font-family="sans-serif">H</text>
        </svg>
        <p class="text-dark font-bold text-sm">Habbit</p>
    </div>
</div>

<!-- ── Overlay móvil ─────────────────────────────────────── -->
<div id="sidebarOverlay"
     class="fixed inset-0 bg-black/40 z-30 hidden"
     aria-hidden="true"></div>

<!-- ── Sidebar ───────────────────────────────────────────── -->
<aside id="sidebar"
       class="fixed top-0 left-0 h-full w-64 border-r border-slate-200 flex flex-col z-40 shadow-sm
              -translate-x-full md:translate-x-0 transition-transform duration-300 ease-in-out"
       style="background-color:#E3F0FC">

    <!-- Logo -->
    <div class="flex flex-col items-center pt-8 pb-6 px-5 border-b border-blue-200/60">
        <!-- Ícono principal con badge R -->
        <div class="relative mb-3">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="72" height="72">
                <!-- Fondo redondeado celeste -->
                <rect width="64" height="64" rx="16" fill="#dbeafe"/>
                <!-- Cuerpo del edificio -->
                <rect x="10" y="20" width="27" height="32" rx="2" fill="#1d4ed8"/>
                <!-- Parte superior (piso extra) -->
                <rect x="14" y="13" width="19" height="9" rx="1.5" fill="#1d4ed8"/>
                <!-- Ventanas fila 1 -->
                <rect x="14" y="24" width="7" height="6" rx="1" fill="white" fill-opacity="0.85"/>
                <rect x="23" y="24" width="7" height="6" rx="1" fill="white" fill-opacity="0.85"/>
                <!-- Ventanas fila 2 -->
                <rect x="14" y="33" width="7" height="6" rx="1" fill="white" fill-opacity="0.85"/>
                <rect x="23" y="33" width="7" height="6" rx="1" fill="white" fill-opacity="0.85"/>
                <!-- Puerta -->
                <rect x="18" y="42" width="9" height="10" rx="1" fill="white" fill-opacity="0.55"/>
                <!-- Hoja verde -->
                <path d="M33 34 C35 22 54 20 52 36 C47 46 33 34 33 34Z" fill="#22c55e"/>
                <!-- Nervio de la hoja -->
                <line x1="33" y1="34" x2="52" y2="36" stroke="#15803d" stroke-width="1.2" stroke-opacity="0.45"/>
            </svg>
            <!-- Badge "R" -->
            <div class="absolute -bottom-1 -right-1 w-7 h-7 rounded-full bg-primary border-2 border-white flex items-center justify-center shadow-sm">
                <span class="text-white text-xs font-black leading-none">H</span>
            </div>
        </div>
        <p class="text-dark font-bold text-base leading-none tracking-tight">Habbit</p>
        <p class="text-slate-400 text-xs mt-1 capitalize"><?= htmlspecialchars($rol) ?></p>
    </div>

    <!-- Navegación -->
    <nav class="flex-1 px-3 py-4 space-y-0.5 overflow-y-auto">
        <?php foreach ($links as $link):
            $esActivo = str_ends_with($link['href'], basename($_SERVER['PHP_SELF']));
        ?>
        <a href="<?= htmlspecialchars($link['href']) ?>"
           class="sidebar-link <?= $esActivo ? 'active' : '' ?>">
            <i class="fa-solid <?= $link['icon'] ?> w-5 text-center text-base flex-shrink-0"></i>
            <span class="truncate"><?= $link['label'] ?></span>
        </a>
        <?php endforeach; ?>
    </nav>

    <!-- Usuario + logout -->
    <div class="px-4 py-4 border-t border-blue-200/60">
        <div class="flex items-center gap-3 bg-white/60 rounded-xl px-3 py-2.5 mb-3">
            <div class="w-9 h-9 rounded-full bg-primary/15 flex items-center justify-center flex-shrink-0">
                <i class="fa-solid fa-user text-primary text-sm"></i>
            </div>
            <div class="min-w-0">
                <p class="text-dark text-sm font-bold truncate"><?= htmlspecialchars($nombre) ?></p>
                <p class="text-slate-400 text-xs capitalize"><?= htmlspecialchars($rol) ?></p>
            </div>
        </div>
        <div class="flex gap-2">
            <a href="<?= BASE_URL ?>views/perfil.php"
               class="flex-1 flex items-center justify-center gap-1.5 text-slate-500 hover:text-dark hover:bg-slate-100 text-xs font-medium py-2 rounded-lg transition">
                <i class="fa-solid fa-user-pen text-[11px]"></i> Perfil
            </a>
            <a href="<?= BASE_URL ?>routes/logout.php"
               class="flex-1 flex items-center justify-center gap-1.5 text-slate-500 hover:text-danger hover:bg-red-50 text-xs font-medium py-2 rounded-lg transition">
                <i class="fa-solid fa-right-from-bracket text-[11px]"></i> Salir
            </a>
        </div>
    </div>
</aside>

<div id="habbit-watermark" style="display:none;width:100%;text-align:center;
     padding:10px 16px;margin-top:32px">
    <span style="font-size:13px;font-weight:700;
                 letter-spacing:0.9px;font-family:monospace;user-select:none">
        DESARROLLADOR: KABASH MEDIA &nbsp;/&nbsp; MICHAEL STEVEN GRILLO GAITÁN
    </span>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var wm = document.getElementById('habbit-watermark');
    if (!wm) return;
    var contenido = document.querySelector('div[class*="ml-64"]') || document.body;
    contenido.appendChild(wm);
    wm.style.display = 'block';
});
</script>

<div class="md:ml-64 pt-14 md:pt-0 pb-8"><!-- Contenido principal -->
<script>
(function () {
    var btn     = document.getElementById('hamburgerBtn');
    var sidebar = document.getElementById('sidebar');
    var overlay = document.getElementById('sidebarOverlay');
    if (!btn) return;
    btn.addEventListener('click', function () {
        sidebar.classList.toggle('-translate-x-full');
        overlay.classList.toggle('hidden');
    });
    overlay.addEventListener('click', function () {
        sidebar.classList.add('-translate-x-full');
        overlay.classList.add('hidden');
    });
}());
</script>

<?php include_once __DIR__ . '/chatbot_widget.php'; ?>
