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
            padding: 0.75rem 1rem; border-radius: 0.75rem;
            color: #ffffff; transition: all 0.2s;
            text-decoration: none;
        }
        .sidebar-link:hover { background-color: rgba(255,255,255,0.1); color: #ffffff; }
        .sidebar-link.active { background-color: rgba(56,182,255,0.2); color: #38b6ff; }
        main { padding-bottom: 1rem; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800">
