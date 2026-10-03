<?php
$rol    = $_SESSION['usuario_rol']    ?? '';
$nombre = $_SESSION['usuario_nombre'] ?? 'Usuario';
// "ingeniero" es un rol interno invisible para los demás roles: reutiliza el menú de
// "administrador" (mismos poderes), pero la etiqueta de rol muestra el nombre real ($rol)
// porque esta pantalla solo la ve el propio ingeniero, nunca otro usuario.
$rolMenu = $rol === 'ingeniero' ? 'administrador' : $rol;

$base  = BASE_URL . 'views/';
// Cada opción es [ícono, etiqueta, ruta dentro de views/]. Se escriben en forma corta y
// se expanden abajo a ['icon','label','href'], que es lo que usa el resto del archivo.
$menus = [
    'titular' => [
        ['fa-house',                'Inicio',                     'titular/dashboard.php'],
        ['fa-file-invoice',         'Estado de Cuenta',           'titular/estado_cuenta.php'],
        ['fa-ticket',               'Mis Solicitudes',            'titular/mis_tickets.php'],
        ['fa-triangle-exclamation', 'Llamados de Atención',       'titular/mis_llamados.php'],
        ['fa-calendar-check',       'Reservas',                   'titular/reservas.php'],
        ['fa-newspaper',            'Noticias',                   'titular/noticias.php'],
        ['fa-users',                'Mis Residentes',             'titular/mis_residentes.php'],
    ],
    'administrador' => [
        ['fa-house',                'Inicio',                     'administrador/dashboard.php'],
        ['fa-user-group',           'Usuarios',                   'administrador/usuarios.php'],
        ['fa-building',             'Apartamentos',               'administrador/apartamentos.php'],
        ['fa-id-badge',             'Parqueaderos',               'administrador/parqueaderos.php'],
        ['fa-credit-card',          'Cartera y Financiero',       'administrador/facturas.php'],
        ['fa-chart-bar',            'Reportes',                   'contador/reporte.php'],
        ['fa-ticket',               'Solicitudes',                'administrador/tickets.php'],
        ['fa-triangle-exclamation', 'Llamados de Atención',       'administrador/llamados.php'],
        ['fa-list-check',           'Encuestas',                  'administrador/encuestas.php'],
        ['fa-calendar-check',       'Reservas',                   'administrador/reservas.php'],
        ['fa-newspaper',            'Noticias',                   'administrador/noticias.php'],
        ['fa-file-pen',             'Auditoría',                  'administrador/auditoria.php'],
        ['fa-robot',                'Chatbot',                    'administrador/chatbot_config.php'],
    ],
    'contador' => [
        ['fa-house',                'Inicio',                     'contador/dashboard.php'],
        ['fa-ticket',               'Solicitudes',                'contador/tickets.php'],
        ['fa-credit-card',          'Cartera y Financiero',       'administrador/facturas.php'],
        ['fa-chart-bar',            'Reportes',                   'contador/reporte.php'],
        ['fa-file-export',          'Exportar',                   'contador/exportar.php'],
    ],
    'celador' => [
        ['fa-house',                'Inicio',                     'celador/dashboard.php'],
        ['fa-circle-plus',          'Nuevo Reporte',              'celador/crear_ticket.php'],
        ['fa-list-check',           'Mis Reportes',               'celador/mis_tickets.php'],
        ['fa-calendar-check',       'Reservas y Autorizaciones',  'celador/reservas.php'],
        // Reutiliza la vista del titular: ahí las encuestas ya están limitadas a
        // usuario_rol === 'titular', así que el celador solo ve los comunicados.
        ['fa-newspaper',            'Noticias',                   'titular/noticias.php'],
        ['fa-building',             'Mapa de Torres',             'administrador/apartamentos.php'],
        ['fa-square-parking',       'Parqueaderos',               'administrador/parqueaderos.php'],
    ],
    'convivencia' => [
        ['fa-house',                'Inicio',                     'convivencia/dashboard.php'],
        ['fa-handshake',            'Solicitudes asignadas',      'convivencia/tickets.php'],
        ['fa-triangle-exclamation', 'Llamados de Atención',       'administrador/llamados.php'],
    ],
];

$links = array_map(
    fn($op) => ['icon' => $op[0], 'label' => $op[1], 'href' => $base . $op[2]],
    $menus[$rolMenu] ?? []
);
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
