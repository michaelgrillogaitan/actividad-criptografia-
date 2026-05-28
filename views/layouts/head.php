<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'Kabash Retail') ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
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
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body { font-family: 'Segoe UI', system-ui, sans-serif; }
        .semaforo-verde   { background-color: #3bc155; }
        .semaforo-amarillo{ background-color: #f59e0b; }
        .semaforo-rojo    { background-color: #ef4444; }
        .sidebar-link {
            display: flex; align-items: center; gap: 0.75rem;
            padding: 0.75rem 1rem; border-radius: 0.75rem;
            color: #ffffff; transition: all 0.2s;
            text-decoration: none;
        }
        .sidebar-link:hover { background-color: rgba(255,255,255,0.1); color: #ffffff; }
        .sidebar-link.active { background-color: rgba(56,182,255,0.2); color: #38b6ff; }
        .watermark {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            text-align: center;
            font-family: 'Segoe UI', sans-serif;
            font-size: 14px;
            color: #1e293b;
            opacity: 0.35;
            padding: 5px 0 6px;
            pointer-events: none;
            z-index: 9999;
            letter-spacing: 0.04em;
        }
        @media (min-width: 768px) {
            /* En desktop la marca de agua respeta el ancho del sidebar */
            .watermark { left: 16rem; }
        }
        @media (max-width: 767px) {
            /* Espacio extra en móvil para que el contenido no quede oculto */
            main { padding-bottom: 2rem; }
        }
    </style>
</head>
<body class="bg-slate-50 text-slate-800">
<div class="watermark">Kabash Retail &nbsp;|&nbsp; Desarrollador: Michael Steven Grillo Gaitan</div>
