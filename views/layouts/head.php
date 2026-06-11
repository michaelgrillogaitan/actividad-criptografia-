<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= Auth::generarCsrf() ?>">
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
</head>
<body class="bg-slate-50 text-slate-800">
