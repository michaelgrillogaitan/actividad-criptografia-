<?php
// ─── Base de Datos ────────────────────────────────────────────────
define('DB_HOST', '127.0.0.1');   // IP explícita evita el socket de Unix en XAMPP
define('DB_PORT', '3306');
define('DB_NAME', 'habbit');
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

// ─── Clase Auth ───────────────────────────────────────────────────
require_once __DIR__ . '/auth.php';

// ─── Sesión ───────────────────────────────────────────────────────
define('SESSION_LIFETIME', 3600); // 1 hora

// ─── PHP: reporte de errores ──────────────────────────────────────
$_isLocalDev = in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost', '127.0.0.1'], true);
ini_set('display_errors', $_isLocalDev ? '1' : '0');
ini_set('log_errors',     '1');
error_reporting(E_ALL);
unset($_isLocalDev);

// ─── Cookies de sesión seguras ────────────────────────────────────
$_isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
         || (($_SERVER['SERVER_PORT'] ?? 80) == 443);
session_set_cookie_params([
    'lifetime' => SESSION_LIFETIME,
    'path'     => '/Kabash%20Retail_1/', // cookie scoped al proyecto
    'secure'   => $_isHttps,             // activo automáticamente en HTTPS
    'httponly' => true,
    'samesite' => 'Strict',
]);
unset($_isHttps);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ─── Auto-migración (corre una vez por sesión) ────────────────
if (empty($_SESSION['_migrated_v3'])) {
    try {
        require_once __DIR__ . '/database.php';
        $__pdo = Database::getConnection();

        $__col = fn($t,$c) => (bool)$__pdo->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$t' AND COLUMN_NAME='$c'"
        )->fetchColumn();
        $__tbl = fn($t) => (bool)$__pdo->query(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$t'"
        )->fetchColumn();

        if (!$__col('usuarios','dia_cobro')) {
            $__pdo->exec("ALTER TABLE usuarios ADD COLUMN dia_cobro TINYINT UNSIGNED DEFAULT NULL");
        }

        if (!$__col('usuarios','placa_vehiculo')) {
            $__pdo->exec("ALTER TABLE usuarios ADD COLUMN placa_vehiculo VARCHAR(20) DEFAULT NULL");
        }

        if (!$__col('historial_propiedad','tipo_parqueadero')) {
            $__pdo->exec("ALTER TABLE historial_propiedad ADD COLUMN tipo_parqueadero ENUM('ninguno','carro','moto','ambos') NOT NULL DEFAULT 'ninguno'");
        }

        if (!$__tbl('residentes_hogar')) {
            $__pdo->exec("CREATE TABLE residentes_hogar (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                titular_id INT UNSIGNED NOT NULL,
                apartamento_id INT UNSIGNED NOT NULL,
                nombre VARCHAR(80) NOT NULL,
                apellido VARCHAR(80) NOT NULL,
                documento_identidad VARCHAR(20) NOT NULL,
                telefono VARCHAR(20) DEFAULT NULL,
                activo TINYINT(1) DEFAULT 1,
                creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (titular_id) REFERENCES usuarios(id),
                FOREIGN KEY (apartamento_id) REFERENCES apartamentos(id)
            ) ENGINE=InnoDB");
        }

        $__pdo->exec("UPDATE roles SET nombre='titular' WHERE nombre='residente'");
        $__pdo->exec("UPDATE categorias_ticket SET rol='titular' WHERE rol='residente'");

        $__pdo->exec("ALTER TABLE conceptos_cobro MODIFY COLUMN tipo
            ENUM('administracion','arriendo','multa','cuota_extraordinaria','parqueadero') NOT NULL");

        $__pdo->exec("INSERT IGNORE INTO conceptos_cobro (nombre,tipo,aplica_mora,activo) VALUES
            ('Parqueadero Carro','parqueadero',0,1),
            ('Parqueadero Moto','parqueadero',0,1),
            ('Parqueadero Carro + Moto','parqueadero',0,1)");

        $__pdo->exec("INSERT INTO parametros (clave,valor,descripcion) VALUES
            ('cargo_parqueadero_carro',80000,'Parqueadero carro'),
            ('cargo_parqueadero_moto',50000,'Parqueadero moto'),
            ('cargo_parqueadero_ambos',130000,'Parqueadero carro+moto')
            ON DUPLICATE KEY UPDATE valor=valor");

        $__pdo->exec("INSERT IGNORE INTO parametros (clave, valor, descripcion) VALUES
            ('dias_descuento_puntual', 0, 'Días desde la generación de la factura en que aplica el descuento por pago puntual (0 = desactivado)'),
            ('descuento_puntual',      0, 'Monto fijo a descontar de la factura si el pago se realiza dentro del plazo puntual')");

        unset($__pdo, $__col, $__tbl);
    } catch (Throwable $e) {
        error_log('[Migración v3] ' . $e->getMessage());
    }

    $_SESSION['_migrated_v3'] = true;
}

if (empty($_SESSION['_migrated_v4'])) {
    try {
        require_once __DIR__ . '/database.php';
        $__pdo = Database::getConnection();
        $__tbl = fn($t) => (bool)$__pdo->query(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$t'"
        )->fetchColumn();

        if (!$__tbl('espacios_reserva')) {
            $__pdo->exec("CREATE TABLE espacios_reserva (
                id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                nombre      VARCHAR(100) NOT NULL,
                descripcion TEXT DEFAULT NULL,
                activo      TINYINT(1)   NOT NULL DEFAULT 1,
                creado_en   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB");
        }

        if (!$__tbl('reservas')) {
            $__pdo->exec("CREATE TABLE reservas (
                id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                espacio_id    INT UNSIGNED NOT NULL,
                usuario_id    INT UNSIGNED NOT NULL,
                fecha_reserva DATE         NOT NULL,
                hora_inicio   TIME         NOT NULL,
                hora_fin      TIME         NOT NULL,
                estado        ENUM('activa','cancelada') NOT NULL DEFAULT 'activa',
                creado_en     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (espacio_id) REFERENCES espacios_reserva(id) ON DELETE CASCADE,
                FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
            ) ENGINE=InnoDB");
        }

        unset($__pdo, $__tbl);
    } catch (Throwable $e) {
        error_log('[Migración v4] ' . $e->getMessage());
    }

    $_SESSION['_migrated_v4'] = true;
}

// ─── SMTP / Correo saliente ───────────────────────────────────────────────────
// Edita estos valores o expórtelos como variables de entorno del servidor.
// Para Gmail: activa "Contraseñas de aplicación" en tu cuenta Google.
// Para Outlook/Office365: usa smtp.office365.com, puerto 587, secure='tls'.
define('SMTP_HOST',       getenv('SMTP_HOST')       ?: 'smtp.gmail.com');
define('SMTP_PORT',       (int)(getenv('SMTP_PORT') ?: 587));
define('SMTP_SECURE',     getenv('SMTP_SECURE')     ?: 'tls');  // 'tls' | 'ssl'
define('SMTP_USER',       getenv('SMTP_USER')       ?: 'michaelgrillito.apg12@gmail.com');
define('SMTP_PASS',       getenv('SMTP_PASS')       ?: 'vuih drbs hnyz mzyi');
define('SMTP_FROM',       getenv('SMTP_FROM')       ?: 'michaelgrillito.apg12@gmail.com');
define('SMTP_FROM_NAME',  getenv('SMTP_FROM_NAME')  ?: 'Habbit – Gestión Residencial');
// Nombre del conjunto (aparece en cabeceras y pies de todos los correos)
define('CONJUNTO_NOMBRE', getenv('CONJUNTO_NOMBRE') ?: 'Conjunto Residencial Habbit');
// Clave API de Google Gemini para el chatbot PHP
// Obtener en: https://aistudio.google.com/app/apikey
define('GEMINI_API_KEY', getenv('GEMINI_API_KEY') ?: 'TU_CLAVE_GEMINI_AQUI');
// Token de admin para el chatbot — mantener por compatibilidad con instalaciones Node.js existentes
define('CHATBOT_ADMIN_TOKEN', getenv('CHATBOT_ADMIN_TOKEN') ?: '123456789');

if (empty($_SESSION['_migrated_v5'])) {
    try {
        require_once __DIR__ . '/database.php';
        $__pdo = Database::getConnection();

        // Elimina duplicados en conceptos_cobro, conserva el de menor id por nombre
        $__pdo->exec("DELETE c1 FROM conceptos_cobro c1
                      INNER JOIN conceptos_cobro c2
                      WHERE c1.id > c2.id AND c1.nombre = c2.nombre");

        // Agrega restricción UNIQUE para evitar duplicados futuros
        $__chk = $__pdo->query(
            "SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME   = 'conceptos_cobro'
               AND INDEX_NAME   = 'uq_concepto_nombre'"
        )->fetchColumn();
        if (!$__chk) {
            $__pdo->exec("ALTER TABLE conceptos_cobro ADD UNIQUE KEY uq_concepto_nombre (nombre)");
        }

        unset($__pdo, $__chk);
    } catch (Throwable $e) {
        error_log('[Migración v5] ' . $e->getMessage());
    }
    $_SESSION['_migrated_v5'] = true;
}

if (empty($_SESSION['_migrated_v6'])) {
    try {
        require_once __DIR__ . '/database.php';
        $__pdo = Database::getConnection();
        $__col = fn($t,$c) => (bool)$__pdo->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$t' AND COLUMN_NAME='$c'"
        )->fetchColumn();

        if (!$__col('usuarios','tipo_vehiculo')) {
            $__pdo->exec("ALTER TABLE usuarios ADD COLUMN tipo_vehiculo ENUM('ninguno','carro','moto','ambos') NOT NULL DEFAULT 'ninguno'");
        }

        unset($__pdo, $__col);
    } catch (Throwable $e) {
        error_log('[Migración v6] ' . $e->getMessage());
    }
    $_SESSION['_migrated_v6'] = true;
}

if (empty($_SESSION['_migrated_v7'])) {
    try {
        require_once __DIR__ . '/database.php';
        $__pdo = Database::getConnection();
        $__col = fn($t,$c) => (bool)$__pdo->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$t' AND COLUMN_NAME='$c'"
        )->fetchColumn();

        if (!$__col('usuarios','notif_noticias')) {
            $__pdo->exec("ALTER TABLE usuarios ADD COLUMN notif_noticias TINYINT(1) NOT NULL DEFAULT 1");
        }

        unset($__pdo, $__col);
    } catch (Throwable $e) {
        error_log('[Migración v7] ' . $e->getMessage());
    }
    $_SESSION['_migrated_v7'] = true;
}

if (empty($_SESSION['_migrated_v8'])) {
    try {
        require_once __DIR__ . '/database.php';
        $__pdo = Database::getConnection();
        $__col = fn($t,$c) => (bool)$__pdo->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$t' AND COLUMN_NAME='$c'"
        )->fetchColumn();

        if (!$__col('facturas','notif_mora_enviada')) {
            $__pdo->exec("ALTER TABLE facturas ADD COLUMN notif_mora_enviada TINYINT(1) NOT NULL DEFAULT 0");
        }

        unset($__pdo, $__col);
    } catch (Throwable $e) {
        error_log('[Migración v8] ' . $e->getMessage());
    }
    $_SESSION['_migrated_v8'] = true;
}

if (empty($_SESSION['_migrated_v9'])) {
    try {
        require_once __DIR__ . '/database.php';
        $__pdo = Database::getConnection();
        $__col = fn($t,$c) => (bool)$__pdo->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$t' AND COLUMN_NAME='$c'"
        )->fetchColumn();

        if (!$__col('facturas','notif_recordatorio_enviada')) {
            $__pdo->exec("ALTER TABLE facturas ADD COLUMN notif_recordatorio_enviada TINYINT(1) NOT NULL DEFAULT 0");
        }

        unset($__pdo, $__col);
    } catch (Throwable $e) {
        error_log('[Migración v9] ' . $e->getMessage());
    }
    $_SESSION['_migrated_v9'] = true;
}

require_once __DIR__ . '/helpers.php';
