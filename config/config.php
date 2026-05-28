<?php
// ─── Base de Datos ────────────────────────────────────────────────
define('DB_HOST', '127.0.0.1');   // IP explícita evita el socket de Unix en XAMPP
define('DB_PORT', '3306');
define('DB_NAME', 'kabash_retail');
define('DB_USER', 'root');
define('DB_PASS', '');             // XAMPP: contraseña vacía por defecto

// ─── URL Base ─────────────────────────────────────────────────────
// La carpeta tiene un espacio → se codifica como %20 en la URL.
// Todas las rutas de redirección y assets parten de aquí.
define('BASE_URL',    'http://localhost/Kabash%20Retail_1/');

// ─── Rutas internas del servidor ──────────────────────────────────
// __DIR__ maneja el espacio de forma nativa en Windows/Linux.
define('ROOT_DIR',    __DIR__ . '/..');          // raíz del proyecto
define('UPLOAD_DIR',  __DIR__ . '/../uploads/'); // destino de archivos subidos

// ─── Sesión ───────────────────────────────────────────────────────
define('SESSION_LIFETIME', 3600); // 1 hora

// ─── PHP: reporte de errores ──────────────────────────────────────
ini_set('display_errors', 1);  // Cambiar a 0 en producción
ini_set('log_errors',     1);
error_reporting(E_ALL);

// ─── Cookies de sesión seguras ────────────────────────────────────
session_set_cookie_params([
    'lifetime' => SESSION_LIFETIME,
    'path'     => '/Kabash%20Retail_1/', // cookie scoped al proyecto
    'secure'   => false,                 // true solo con HTTPS
    'httponly' => true,
    'samesite' => 'Strict',
]);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
