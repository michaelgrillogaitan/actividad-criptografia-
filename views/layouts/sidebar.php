<?php
$rol    = $_SESSION['usuario_rol']    ?? '';
$nombre = $_SESSION['usuario_nombre'] ?? 'Usuario';
// "ingeniero" es un rol interno invisible para los demás roles: reutiliza el menú de
// "administrador" (mismos poderes), pero la etiqueta de rol muestra el nombre real ($rol)
// porque esta pantalla solo la ve el propio ingeniero, nunca otro usuario.
$rolMenu = $rol === 'ingeniero' ? 'administrador' : $rol;

$base  = BASE_URL . 'views/';
$menus = [
    'titular' => [
        ['icon' => 'fa-house',          'label' => 'Inicio',          'href' => $base . 'titular/dashboard.php'],
        ['icon' => 'fa-file-invoice',   'label' => 'Estado de Cuenta','href' => $base . 'titular/estado_cuenta.php'],
        ['icon' => 'fa-ticket',         'label' => 'Mis Solicitudes', 'href' => $base . 'titular/mis_tickets.php'],
        ['icon' => 'fa-triangle-exclamation', 'label' => 'Llamados de Atención', 'href' => $base . 'titular/mis_llamados.php'],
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
        ['icon' => 'fa-triangle-exclamation','label' => 'Llamados de Atención','href' => $base . 'administrador/llamados.php'],
        ['icon' => 'fa-list-check',          'label' => 'Encuestas',           'href' => $base . 'administrador/encuestas.php'],
        ['icon' => 'fa-calendar-check',      'label' => 'Reservas',            'href' => $base . 'administrador/reservas.php'],
        ['icon' => 'fa-newspaper',           'label' => 'Noticias',            'href' => $base . 'administrador/noticias.php'],
        ['icon' => 'fa-file-pen',            'label' => 'Auditoría',           'href' => $base . 'administrador/auditoria.php'],
        ['icon' => 'fa-robot',               'label' => 'Chatbot',             'href' => $base . 'administrador/chatbot_config.php'],
    ],
    'contador' => [
        ['icon' => 'fa-house',       'label' => 'Inicio',       'href' => $base . 'contador/dashboard.php'],
        ['icon' => 'fa-ticket',      'label' => 'Solicitudes',  'href' => $base . 'contador/tickets.php'],
        ['icon' => 'fa-credit-card', 'label' => 'Cartera y Financiero', 'href' => $base . 'administrador/facturas.php'],
        ['icon' => 'fa-chart-bar',   'label' => 'Reportes',     'href' => $base . 'contador/reporte.php'],
        ['icon' => 'fa-file-export', 'label' => 'Exportar',     'href' => $base . 'contador/exportar.php'],
    ],
    'celador' => [
        ['icon' => 'fa-house',          'label' => 'Inicio',           'href' => $base . 'celador/dashboard.php'],
        ['icon' => 'fa-circle-plus',    'label' => 'Nuevo Reporte',    'href' => $base . 'celador/crear_ticket.php'],
        ['icon' => 'fa-list-check',     'label' => 'Mis Reportes',     'href' => $base . 'celador/mis_tickets.php'],
        ['icon' => 'fa-calendar-check', 'label' => 'Reservas y Autorizaciones', 'href' => $base . 'celador/reservas.php'],
        // Reutiliza la vista del titular: ahí las encuestas ya están limitadas a
        // usuario_rol === 'titular', así que el celador solo ve los comunicados.
        ['icon' => 'fa-newspaper',      'label' => 'Noticias',         'href' => $base . 'titular/noticias.php'],
        ['icon' => 'fa-building',       'label' => 'Mapa de Torres',   'href' => $base . 'administrador/apartamentos.php'],
        ['icon' => 'fa-square-parking', 'label' => 'Parqueaderos',     'href' => $base . 'administrador/parqueaderos.php'],
    ],
    'convivencia' => [
        ['icon' => 'fa-house',     'label' => 'Inicio',                'href' => $base . 'convivencia/dashboard.php'],
        ['icon' => 'fa-handshake', 'label' => 'Solicitudes asignadas', 'href' => $base . 'convivencia/tickets.php'],
        ['icon' => 'fa-triangle-exclamation', 'label' => 'Llamados de Atención', 'href' => $base . 'administrador/llamados.php'],
    ],
];

$links = $menus[$rolMenu] ?? [];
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
        <img src="<?= BASE_URL ?>assets/logos/FAVICON.png" alt="Habbit" width="28" height="28" class="rounded-lg">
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
        <img src="<?= BASE_URL ?>assets/logos/FAVICON.png" alt="Habbit" width="72" height="72" class="mb-3">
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
