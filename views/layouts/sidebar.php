<?php
$rol    = $_SESSION['usuario_rol']    ?? '';
$nombre = $_SESSION['usuario_nombre'] ?? 'Usuario';

// Rutas absolutas para que funcionen desde cualquier subdirectorio
$base  = BASE_URL . 'views/';
$menus = [
    'titular' => [
        ['icon' => 'fa-gauge',        'label' => 'Dashboard',       'href' => $base . 'titular/dashboard.php'],
        ['icon' => 'fa-file-invoice', 'label' => 'Estado de Cuenta','href' => $base . 'titular/estado_cuenta.php'],
        ['icon' => 'fa-ticket',       'label' => 'Mis Solicitudes', 'href' => $base . 'titular/mis_tickets.php'],
        ['icon' => 'fa-newspaper',    'label' => 'Noticias',        'href' => $base . 'titular/noticias.php'],
        ['icon' => 'fa-users',        'label' => 'Mis Residentes',  'href' => $base . 'titular/mis_residentes.php'],
    ],
    'administrador' => [
        ['icon' => 'fa-gauge',              'label' => 'Dashboard',    'href' => $base . 'administrador/dashboard.php'],
        ['icon' => 'fa-users',              'label' => 'Usuarios',     'href' => $base . 'administrador/usuarios.php'],
        ['icon' => 'fa-building',           'label' => 'Apartamentos', 'href' => $base . 'administrador/apartamentos.php'],
        ['icon' => 'fa-square-parking',     'label' => 'Parqueaderos', 'href' => $base . 'administrador/parqueaderos.php'],
        ['icon' => 'fa-file-invoice-dollar','label' => 'Cartera y Financiero', 'href' => $base . 'administrador/facturas.php'],
        ['icon' => 'fa-ticket',             'label' => 'Solicitudes',         'href' => $base . 'administrador/tickets.php'],
        ['icon' => 'fa-poll',               'label' => 'Encuestas',    'href' => $base . 'administrador/encuestas.php'],
        ['icon' => 'fa-newspaper',          'label' => 'Noticias',     'href' => $base . 'administrador/noticias.php'],
        ['icon' => 'fa-scroll',             'label' => 'Auditoría',    'href' => $base . 'administrador/auditoria.php'],
    ],
    'contador' => [
        ['icon' => 'fa-gauge',       'label' => 'Dashboard', 'href' => $base . 'contador/dashboard.php'],
        ['icon' => 'fa-chart-bar',   'label' => 'Reportes',  'href' => $base . 'contador/reporte.php'],
        ['icon' => 'fa-file-export', 'label' => 'Exportar',  'href' => $base . 'contador/exportar.php'],
    ],
    'celador' => [
        ['icon' => 'fa-gauge',       'label' => 'Dashboard',   'href' => $base . 'celador/dashboard.php'],
        ['icon' => 'fa-circle-plus', 'label' => 'Nueva Solicitud',  'href' => $base . 'celador/crear_ticket.php'],
        ['icon' => 'fa-list-check',  'label' => 'Mis Solicitudes', 'href' => $base . 'celador/mis_tickets.php'],
    ],
    'convivencia' => [
        ['icon' => 'fa-handshake',  'label' => 'Solicitudes asignadas', 'href' => $base . 'convivencia/tickets.php'],
    ],
];

$links = $menus[$rol] ?? [];
?>
<!-- ── Barra superior (solo móvil) ───────────────────────────── -->
<div class="md:hidden fixed top-0 left-0 right-0 h-14 bg-dark z-50 flex items-center px-4 gap-3 shadow-lg">
    <button id="hamburgerBtn"
            class="text-white p-2 rounded-lg hover:bg-white/10 transition"
            aria-label="Abrir menú">
        <i class="fa-solid fa-bars text-lg"></i>
    </button>
    <div class="flex items-center gap-2">
        <div class="w-7 h-7 rounded-lg bg-primary flex items-center justify-center">
            <i class="fa-solid fa-building text-white text-xs"></i>
        </div>
        <p class="text-white font-bold text-sm">Kabash Retail</p>
    </div>
</div>

<!-- ── Overlay (cierra sidebar al tocar fuera) ───────────────── -->
<div id="sidebarOverlay"
     class="fixed inset-0 bg-black/50 z-30 hidden"
     aria-hidden="true"></div>

<aside id="sidebar"
       class="fixed top-0 left-0 h-full w-64 bg-dark flex flex-col z-40 shadow-2xl
              -translate-x-full md:translate-x-0 transition-transform duration-300 ease-in-out">
    <!-- Logo -->
    <div class="flex items-center gap-3 px-6 py-6 border-b border-white/10">
        <div class="w-9 h-9 rounded-xl bg-primary flex items-center justify-center">
            <i class="fa-solid fa-building text-white text-sm"></i>
        </div>
        <div>
            <p class="text-white font-bold text-sm leading-none">Kabash Retail</p>
            <p class="text-slate-400 text-xs capitalize"><?= htmlspecialchars($rol) ?></p>
        </div>
    </div>

    <!-- Navegación -->
    <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto">
        <?php foreach ($links as $link): ?>
            <?php $esActivo = str_ends_with($link['href'], basename($_SERVER['PHP_SELF'])); ?>
            <a href="<?= htmlspecialchars($link['href']) ?>"
               class="sidebar-link <?= $esActivo ? 'active' : '' ?>">
                <i class="fa-solid <?= $link['icon'] ?> w-5 text-center"></i>
                <span class="text-sm"><?= $link['label'] ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <!-- Usuario + logout -->
    <div class="px-4 py-4 border-t border-white/10">
        <div class="flex items-center gap-3 mb-3">
            <div class="w-8 h-8 rounded-full bg-primary/30 flex items-center justify-center">
                <i class="fa-solid fa-user text-primary text-xs"></i>
            </div>
            <p class="text-white text-sm font-medium truncate"><?= htmlspecialchars($nombre) ?></p>
        </div>
        <a href="<?= BASE_URL ?>views/perfil.php"
           class="flex items-center gap-2 text-slate-400 hover:text-white text-sm transition-colors mb-2">
            <i class="fa-solid fa-user-pen"></i> Mi Perfil
        </a>
        <a href="<?= BASE_URL ?>routes/logout.php"
           class="flex items-center gap-2 text-slate-400 hover:text-red-400 text-sm transition-colors">
            <i class="fa-solid fa-right-from-bracket"></i> Cerrar sesión
        </a>
    </div>
</aside>
<div class="md:ml-64 pt-14 md:pt-0"><!-- Contenido principal desplazado -->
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
