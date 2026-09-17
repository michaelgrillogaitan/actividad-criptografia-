<?php
// ── FrontController: punto de entrada único de Habbit ──────
require_once __DIR__ . '/config/config.php';

// ── Verificación rápida: imprime mensaje de prueba si se pasa ?test=1
// Visita: http://localhost/Kabash%20Retail_1/?test=1
if (isset($_GET['test'])) {
    try {
        require_once __DIR__ . '/config/database.php';
        $pdo = Database::getConnection();
        $pdo->query('SELECT 1'); // prueba real de conexión
        $dbStatus = '<span style="color:#3bc155">✔ Conexión a MySQL OK (kabash_retail)</span>';
    } catch (PDOException $e) {
        $dbStatus = '<span style="color:#ef4444">✘ Error BD: ' . htmlspecialchars($e->getMessage()) . '</span>';
    }
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Habbit – Test</title>
        <style>
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body { font-family: 'Segoe UI', sans-serif; background: #f8fafc;
                   display: flex; align-items: center; justify-content: center; min-height: 100vh; }
            .card { background: white; border-radius: 20px; box-shadow: 0 4px 30px rgba(0,0,0,.08);
                    padding: 48px; max-width: 520px; width: 100%; text-align: center; }
            .badge { display: inline-block; background: #38b6ff; color: white;
                     border-radius: 8px; padding: 4px 14px; font-size: 13px; font-weight: 600; margin-bottom: 20px; }
            h1 { font-size: 28px; color: #1e293b; margin-bottom: 8px; }
            .sub { color: #64748b; font-size: 15px; margin-bottom: 32px; }
            .row { display: flex; align-items: center; justify-content: space-between;
                   background: #f8fafc; border-radius: 12px; padding: 14px 18px; margin-bottom: 10px;
                   font-size: 14px; }
            .row span:first-child { color: #94a3b8; font-weight: 500; }
            .row span:last-child  { color: #1e293b; font-weight: 700; font-family: monospace; word-break: break-all; }
            .btn { display: inline-block; margin-top: 28px; background: #38b6ff; color: white;
                   padding: 12px 32px; border-radius: 12px; text-decoration: none;
                   font-weight: 600; font-size: 15px; transition: background .2s; }
            .btn:hover { background: #219edb; }
        </style>
    </head>
    <body>
        <div class="card">
            <span class="badge">v1.0</span>
            <h1>¡Hola Mundo!</h1>
            <p class="sub">Habbit está funcionando correctamente.</p>

            <div class="row">
                <span>URL Base</span>
                <span><?= BASE_URL ?></span>
            </div>
            <div class="row">
                <span>ROOT_DIR</span>
                <span><?= ROOT_DIR ?></span>
            </div>
            <div class="row">
                <span>PHP</span>
                <span><?= PHP_VERSION ?></span>
            </div>
            <div class="row">
                <span>Servidor</span>
                <span><?= htmlspecialchars($_SERVER['SERVER_SOFTWARE'] ?? 'Apache/XAMPP') ?></span>
            </div>
            <div class="row">
                <span>Base de datos</span>
                <span><?= $dbStatus ?></span>
            </div>
            <div class="row">
                <span>mod_rewrite</span>
                <span style="color:#3bc155">✔ Activo (este archivo fue enrutado)</span>
            </div>

            <a class="btn" href="<?= BASE_URL ?>views/auth/login.php">
                Ir al Login →
            </a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// ── Flujo normal: redirige según el rol de sesión activa ──────────
if (!empty($_SESSION['usuario_id'])) {
    $destinos = [
        'titular'       => 'views/titular/dashboard.php',
        'administrador' => 'views/administrador/dashboard.php',
        'contador'      => 'views/contador/dashboard.php',
        'celador'       => 'views/celador/dashboard.php',
    ];
    $rol  = $_SESSION['usuario_rol'] ?? '';
    if ($rol === 'ingeniero') { $rol = 'administrador'; }
    $dest = $destinos[$rol] ?? 'views/auth/login.php';
} else {
    $dest = 'views/auth/login.php';
}

header('Location: ' . BASE_URL . $dest);
exit;
