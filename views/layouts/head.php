<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= Auth::generarCsrf() ?>">
    <title><?= htmlspecialchars($pageTitle ?? 'Habbit') ?></title>
    <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/logos/FAVICON.png?v=3">

    <!-- ── Tema: aplicar ANTES de renderizar para evitar flash ── -->
    <script>
    (function() {
        var tema = localStorage.getItem('kabash_tema') || 'claro';
        var ahora = new Date().getHours();
        var esDeDia = ahora >= 6 && ahora < 18;
        if (tema === 'oscuro' || (tema === 'horario' && !esDeDia)) {
            document.documentElement.classList.add('dark');
        }
        document.documentElement.setAttribute('data-tema', tema);
    })();
    </script>

    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        primary:  '#38b6ff',
                        success:  '#3bc155',
                        danger:   '#ef4444',
                        warning:  '#f59e0b',
                        dark:     '#1e293b',
                    }
                }
            }
        }
    </script>

    <!-- Tema oscuro (overrides CSS) -->
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/dark.css">
    <script src="<?= BASE_URL ?>assets/js/common.js?v=<?= @filemtime(ROOT_DIR . '/assets/js/common.js') ?>" defer></script>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" integrity="sha512-Avb2QiuDEEvB4bZJYdft2mNjVShBftLdPG8FJ0V7irTLQ8Uo0qcPxh4Plq7G5tGm0rU+1SPhVotteLpBERwTkw==" crossorigin="anonymous" referrerpolicy="no-referrer">
    <style>
        body { font-family: 'Segoe UI', system-ui, sans-serif; }
        .semaforo-verde   { background-color: #3bc155; }
        .semaforo-amarillo{ background-color: #f59e0b; }
        .semaforo-rojo    { background-color: #ef4444; }
        .sidebar-link {
            display: flex; align-items: center; gap: 0.75rem;
            padding: 0.6rem 0.875rem; border-radius: 0.625rem;
            color: #64748b; transition: all 0.18s;
            text-decoration: none; font-size: 0.875rem;
            border-left: 3px solid transparent;
        }
        .sidebar-link:hover { background-color: rgba(255,255,255,0.55); color: #1e293b; }
        .sidebar-link.active {
            background-color: rgba(255,255,255,0.75); color: #38b6ff;
            border-left-color: #38b6ff; font-weight: 600;
        }
        main { padding-bottom: 1rem; }
    </style>

    <!-- Script global del tema (cambio en tiempo real + horario automático) -->
    <script>
    window.KabashTema = {
        aplicar: function(tema) {
            var ahora = new Date().getHours();
            var esDeDia = ahora >= 6 && ahora < 18;
            document.documentElement.classList.add('transitioning');
            if (tema === 'oscuro' || (tema === 'horario' && !esDeDia)) {
                document.documentElement.classList.add('dark');
            } else {
                document.documentElement.classList.remove('dark');
            }
            document.documentElement.setAttribute('data-tema', tema);
            localStorage.setItem('kabash_tema', tema);
            setTimeout(function() {
                document.documentElement.classList.remove('transitioning');
            }, 300);
        },
        init: function() {
            var tema = localStorage.getItem('kabash_tema') || 'claro';
            // Re-evalúa el horario cada minuto
            if (tema === 'horario') {
                setInterval(function() {
                    window.KabashTema.aplicar('horario');
                }, 60000);
            }
        }
    };
    document.addEventListener('DOMContentLoaded', function() {
        window.KabashTema.init();
    });
    </script>
</head>
<body class="bg-slate-50 text-slate-800">
