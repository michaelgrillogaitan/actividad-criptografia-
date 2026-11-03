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

// ─── Zona horaria ─────────────────────────────────────────────────
// Hora de Colombia en toda la app, sin depender del php.ini del servidor (XAMPP trae
// Europe/Berlin). config/database.php pone la conexión MySQL en la misma zona.
date_default_timezone_set('America/Bogota');

// ─── Cron diario ──────────────────────────────────────────────────
// Token para ejecutar cron/diario.php por web (?token=…). Vacío = solo por línea de
// comandos. Es un secreto: en el repositorio queda vacío y solo se llena en producción.
define('CRON_TOKEN', getenv('CRON_TOKEN') ?: '');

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
// 'secure' se activa automáticamente cuando el servidor corre en HTTPS.
// En desarrollo local (HTTP) es false intencionalmente para permitir pruebas.
// En producción (HTTPS/443) siempre será true. No es un fallo de seguridad.
$_isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
         || (($_SERVER['SERVER_PORT'] ?? 80) == 443);
session_set_cookie_params([
    'lifetime' => SESSION_LIFETIME,
    'path'     => '/Kabash%20Retail_1/',
    'secure'   => $_isHttps,
    'httponly' => true,
    'samesite' => 'Strict',
]);
unset($_isHttps);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ─── Auto-migración (corre una vez por sesión) ────────────────
/**
 * Ejecuta la migración $version una sola vez por sesión: abre la conexión, le pasa el
 * PDO a $migrar, registra cualquier fallo en el log y marca $_SESSION['_migrated_<version>']
 * aunque falle (mismo comportamiento que tenían los bloques if/try escritos a mano, para
 * que una migración rota no se reintente en cada petición). Cada migración debe seguir
 * siendo idempotente: corre en cada sesión nueva.
 */
if (!function_exists('habbit_migracion')) {
    function habbit_migracion(string $version, callable $migrar): void
    {
        if (!empty($_SESSION['_migrated_' . $version])) {
            return;
        }
        try {
            require_once __DIR__ . '/database.php';
            $migrar(Database::getConnection());
        } catch (Throwable $e) {
            error_log('[Migración ' . $version . '] ' . $e->getMessage());
        }
        $_SESSION['_migrated_' . $version] = true;
    }
}
if (!function_exists('habbit_columna_existe')) {
    // Usadas por las migraciones para no alterar dos veces la misma tabla.
    function habbit_columna_existe(PDO $pdo, string $tabla, string $columna): bool
    {
        $st = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
        );
        $st->execute([$tabla, $columna]);
        return (bool) $st->fetchColumn();
    }

    // Agrega la columna solo si no existe (migraciones que solo suman una columna).
    function habbit_agregar_columna(PDO $pdo, string $tabla, string $columna, string $definicion): void
    {
        if (!habbit_columna_existe($pdo, $tabla, $columna)) {
            $pdo->exec("ALTER TABLE `$tabla` ADD COLUMN `$columna` $definicion");
        }
    }

    function habbit_tabla_existe(PDO $pdo, string $tabla): bool
    {
        $st = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
        );
        $st->execute([$tabla]);
        return (bool) $st->fetchColumn();
    }

    /**
     * Convierte un bloque de texto en filas: una por línea, campos separados por «|».
     * Las líneas vacías y las que empiezan con «#» (comentarios) se ignoran.
     *
     * Sirve para listas largas de datos (las categorías de la v11, el menú del sidebar).
     * Escritas como arreglos PHP, SonarQube las marca como código duplicado: trata todos
     * los textos como iguales, así que cada fila «[texto, texto, …]» parece copia de la
     * anterior. En un heredoc la lista entera es un solo texto.
     */
    function habbit_filas(string $texto): array
    {
        $filas = [];
        foreach (explode("\n", str_replace("\r", '', $texto)) as $linea) {
            $linea = trim($linea);
            if ($linea === '' || $linea[0] === '#') {
                continue;
            }
            $filas[] = array_map('trim', explode('|', $linea));
        }
        return $filas;
    }
}

habbit_migracion('v3', function (PDO $__pdo): void {
    $__col = fn($t, $c) => habbit_columna_existe($__pdo, $t, $c);
    $__tbl = fn($t) => habbit_tabla_existe($__pdo, $t);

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

    // Solo si al ENUM aún le falta 'parqueadero'. Sin esta guarda corría en CADA sesión
    // y, como su lista no trae 'reserva' (v14), el sql_mode no estricto de XAMPP vaciaba
    // en silencio esa fila; la v14 la reparaba justo después.
    $__tipoCc = $__pdo->query("SHOW COLUMNS FROM conceptos_cobro LIKE 'tipo'")->fetch(PDO::FETCH_ASSOC);
    if ($__tipoCc && strpos($__tipoCc['Type'], "'parqueadero'") === false) {
        $__pdo->exec("ALTER TABLE conceptos_cobro MODIFY COLUMN tipo
            ENUM('administracion','arriendo','multa','cuota_extraordinaria','parqueadero') NOT NULL");
    }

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
        ('descuento_puntual',      0, 'Porcentaje del cobro (monto base) a descontar si el pago se realiza dentro del plazo puntual; no aplica al cargo de gestión ni al costo de transacción (0-100)')");
});

habbit_migracion('v4', function (PDO $__pdo): void {
    $__tbl = fn($t) => habbit_tabla_existe($__pdo, $t);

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
});

// ─── SMTP / Correo saliente ───────────────────────────────────────────────────
// Edita estos valores o expórtelos como variables de entorno del servidor.
// Para Gmail: activa "Contraseñas de aplicación" en tu cuenta Google.
// Para Outlook/Office365: usa smtp.office365.com, puerto 587, secure='tls'.
define('SMTP_HOST',       getenv('SMTP_HOST')       ?: 'smtp.gmail.com');
define('SMTP_PORT',       (int)(getenv('SMTP_PORT') ?: 587));
define('SMTP_SECURE',     getenv('SMTP_SECURE')     ?: 'tls');  // 'tls' | 'ssl'
define('SMTP_USER',       getenv('SMTP_USER')       ?: 'pruebas.sistemas.131@gmail.com');
define('SMTP_PASS',       getenv('SMTP_PASS')       ?: 'yjbd gryd qqwo aphs');
define('SMTP_FROM',       getenv('SMTP_FROM')       ?: 'pruebas.sistemas.131@gmail.com');
define('SMTP_FROM_NAME',  getenv('SMTP_FROM_NAME')  ?: 'Habbit – Gestión Residencial');

// ─── Brevo (API de correo transaccional) ───────────────────────────────────────
// Con clave, TODOS los correos salen por la API HTTP de Brevo, y los masivos en
// lotes (EmailService::enviarLote). Vacía, se usa el SMTP de arriba.
// NO escribir aquí la clave real: este archivo está en el repositorio de GitHub, y
// Brevo desactiva sola una clave que aparezca publicada. Vive solo en la copia de
// despliegue (C:\xampp\htdocs\habbit), o en local como variable de entorno.
define('BREVO_API_KEY',   getenv('BREVO_API_KEY')   ?: '');

// ─── Wompi (pasarela de pagos en línea) ────────────────────────────────────────
// Las cuatro llaves salen del panel de comercios de Wompi → Desarrolladores. Con las
// cuatro puestas, el titular paga en línea (PSE, tarjetas, Nequi…); con alguna vacía la
// pasarela queda apagada y el titular no puede pagar desde la app (es su única forma de
// pago): los pagos los registra la administración con el botón «Pagado» de Cartera.
// El ambiente lo dice el prefijo de la llave pública: pub_test_ = pruebas (sandbox),
// pub_prod_ = producción. Las cuatro tienen que ser del mismo ambiente.
// NO escribir aquí las llaves reales: este archivo está en el repositorio de GitHub.
// Viven solo en la copia de despliegue, o en local como variables de entorno (SetEnv en
// la configuración de Apache). Ver «Pasarela de pagos: Wompi» en CLAUDE.md.
define('WOMPI_PUBLIC_KEY',       getenv('WOMPI_PUBLIC_KEY')       ?: '');
define('WOMPI_PRIVATE_KEY',      getenv('WOMPI_PRIVATE_KEY')      ?: '');
define('WOMPI_EVENTS_SECRET',    getenv('WOMPI_EVENTS_SECRET')    ?: '');
define('WOMPI_INTEGRITY_SECRET', getenv('WOMPI_INTEGRITY_SECRET') ?: '');

// Nombre del conjunto (aparece en cabeceras y pies de todos los correos)
define('CONJUNTO_NOMBRE', getenv('CONJUNTO_NOMBRE') ?: 'Conjunto Residencial Habbit');
// Clave API de Google Gemini para el chatbot PHP
// Obtener en: https://aistudio.google.com/app/apikey
define('GEMINI_API_KEY', getenv('GEMINI_API_KEY') ?: 'TU_CLAVE_GEMINI_AQUI');
// Token de admin para el chatbot — mantener por compatibilidad con instalaciones Node.js existentes
define('CHATBOT_ADMIN_TOKEN', getenv('CHATBOT_ADMIN_TOKEN') ?: '123456789');

habbit_migracion('v5', function (PDO $__pdo): void {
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
});

habbit_migracion('v6', fn (PDO $__pdo) => habbit_agregar_columna($__pdo, 'usuarios', 'tipo_vehiculo', "ENUM('ninguno','carro','moto','ambos') NOT NULL DEFAULT 'ninguno'"));

habbit_migracion('v7', fn (PDO $__pdo) => habbit_agregar_columna($__pdo, 'usuarios', 'notif_noticias', "TINYINT(1) NOT NULL DEFAULT 1"));

habbit_migracion('v8', fn (PDO $__pdo) => habbit_agregar_columna($__pdo, 'facturas', 'notif_mora_enviada', "TINYINT(1) NOT NULL DEFAULT 0"));

habbit_migracion('v9', fn (PDO $__pdo) => habbit_agregar_columna($__pdo, 'facturas', 'notif_recordatorio_enviada', "TINYINT(1) NOT NULL DEFAULT 0"));


habbit_migracion('v10', function (PDO $__pdo): void {
    // Una sola query reemplaza las 16 anteriores a information_schema
    $__existIdx = array_flip($__pdo->query(
        "SELECT INDEX_NAME FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME IN ('facturas','tickets','historial_propiedad',
                              'asignaciones_parqueadero','reservas','pagos')"
    )->fetchAll(PDO::FETCH_COLUMN));

    $__alters = [
        'idx_f_usuario_arch_estado' => "ALTER TABLE facturas ADD INDEX idx_f_usuario_arch_estado (usuario_id, status_archivado, estado)",
        'idx_f_estado_arch'         => "ALTER TABLE facturas ADD INDEX idx_f_estado_arch (estado, status_archivado)",
        'idx_f_periodo'             => "ALTER TABLE facturas ADD INDEX idx_f_periodo (periodo)",
        'idx_f_fecha_limite'        => "ALTER TABLE facturas ADD INDEX idx_f_fecha_limite (fecha_limite)",
        'idx_f_mora_notif'          => "ALTER TABLE facturas ADD INDEX idx_f_mora_notif (notif_mora_enviada, estado, status_archivado)",
        'idx_t_creado_arch'         => "ALTER TABLE tickets ADD INDEX idx_t_creado_arch (creado_por, status_archivado)",
        'idx_t_estado_arch'         => "ALTER TABLE tickets ADD INDEX idx_t_estado_arch (estado, status_archivado)",
        'idx_hp_fin_usuario'        => "ALTER TABLE historial_propiedad ADD INDEX idx_hp_fin_usuario (fecha_fin, usuario_id)",
        'idx_hp_fin_apto'           => "ALTER TABLE historial_propiedad ADD INDEX idx_hp_fin_apto (fecha_fin, apartamento_id)",
        'idx_ap_usuario_fin'        => "ALTER TABLE asignaciones_parqueadero ADD INDEX idx_ap_usuario_fin (usuario_id, fecha_fin)",
        'idx_ap_parq_fin'           => "ALTER TABLE asignaciones_parqueadero ADD INDEX idx_ap_parq_fin (parqueadero_id, fecha_fin)",
        'idx_r_espacio_fecha_estado'=> "ALTER TABLE reservas ADD INDEX idx_r_espacio_fecha_estado (espacio_id, fecha_reserva, estado)",
        'idx_r_usuario_estado'      => "ALTER TABLE reservas ADD INDEX idx_r_usuario_estado (usuario_id, estado)",
        'idx_p_factura'             => "ALTER TABLE pagos ADD INDEX idx_p_factura (factura_id)",
        'idx_p_fecha'               => "ALTER TABLE pagos ADD INDEX idx_p_fecha (fecha_pago)",
    ];

    foreach ($__alters as $__name => $__sql) {
        if (!isset($__existIdx[$__name])) {
            try { $__pdo->exec($__sql); } catch (Throwable) {}
        }
    }
});

habbit_migracion('v11', function (PDO $__pdo): void {
    $__col = fn($t, $c) => habbit_columna_existe($__pdo, $t, $c);

    // ── categorias_ticket: columnas de criticidad/enrutamiento + reseed (solo la primera vez) ──
    if (!$__col('categorias_ticket', 'criticidad')) {
        $__pdo->exec("ALTER TABLE categorias_ticket ADD COLUMN criticidad ENUM('baja','media','urgente') NOT NULL DEFAULT 'media'");
        $__pdo->exec("ALTER TABLE categorias_ticket ADD COLUMN destino_rol ENUM('administrador','contador','convivencia') NOT NULL DEFAULT 'administrador'");
        $__pdo->exec("ALTER TABLE categorias_ticket ADD COLUMN exencion_admin TINYINT(1) NOT NULL DEFAULT 0");
        $__pdo->exec("ALTER TABLE categorias_ticket ADD COLUMN activo TINYINT(1) NOT NULL DEFAULT 1");

        // Las 55 categorías anteriores quedan desactivadas (los tickets históricos siguen apuntando a ellas por FK)
        $__pdo->exec("UPDATE categorias_ticket SET activo = 0");

        // [nombre, rol, criticidad, destino_rol, exencion_admin]
        $__categoriasV11 = habbit_filas(<<<'TXT'
            # ── Titular → Administrador / Contador ──
            Solicitud ingreso de trasteo | titular | baja | administrador | 0
            Solicitud salida de muebles, electrodomésticos u otros | titular | baja | administrador | 0
            Solicitud alquiler salón social | titular | baja | administrador | 0
            Reportar novedad en zonas comunes | titular | media | administrador | 0
            Solicitud de mantenimiento interno del apartamento | titular | media | administrador | 0
            Reporte de daños estructurales o filtraciones | titular | urgente | administrador | 0
            Autorización ingreso de técnicos o proveedores | titular | baja | administrador | 0
            Solicitud de paz y salvo | titular | baja | contador | 0
            Solicitud certificado de residencia | titular | baja | administrador | 0
            Solicitud copia de factura o estado de cuenta | titular | baja | contador | 0
            Otro tipo de solicitud contable | titular | baja | contador | 0
            Solicitud acuerdo de pago | titular | media | contador | 0
            Registro o actualización de vehículo | titular | baja | administrador | 0
            Reporte de vehículo desconocido | titular | media | administrador | 0
            Solicitud relacionada con parqueadero | titular | media | administrador | 0
            Registro de mascota | titular | baja | administrador | 0
            Reporte de paquete no entregado | titular | media | administrador | 0
            Enviar sugerencia o propuesta de mejora | titular | media | administrador | 0
            Reportar queja o reclamo | titular | media | administrador | 0
            Otro trámite administrativo o legal | titular | media | administrador | 0
            Reporte de riesgo de seguridad | titular | urgente | administrador | 0
            Reporte de contaminación, derrames, plagas o salubridad | titular | urgente | administrador | 0
            Reportar robo o daño mayor | titular | urgente | administrador | 0
            Fallas en servicios básicos del conjunto | titular | urgente | administrador | 0
            # ── Titular → Comité de Convivencia ──
            Reporte de incidente LEVE con mascota | titular | baja | convivencia | 0
            Reporte de incidente GRAVE con mascota | titular | urgente | convivencia | 1
            Reporte de desechos o excrementos de mascotas | titular | media | convivencia | 0
            Ruido excesivo o situaciones que perturban la tranquilidad | titular | media | convivencia | 0
            Conflictos entre vecinos o comportamientos inadecuados | titular | media | convivencia | 0
            Agresiones o situaciones de riesgo personal | titular | urgente | convivencia | 1
            Consumo o expendio de sustancias ilícitas | titular | urgente | convivencia | 1
            Robos, Daños o riesgos sobre bienes e infraestructura | titular | urgente | convivencia | 1
            Invasión de propiedad privada | titular | media | convivencia | 0
            Situaciones que ponen en peligro la salud pública | titular | urgente | convivencia | 1
            Situaciones que ponen en peligro la vida o integridad | titular | urgente | convivencia | 1
            Manejo inadecuado de basuras o desechos | titular | media | convivencia | 0
            Reporte de uso inadecuado de zonas comunes | titular | urgente | convivencia | 1
            Actividades ilegales realizadas dentro del conjunto | titular | media | convivencia | 0
            Solicitud de mesa conciliadora con otro vecino | titular | baja | convivencia | 0
            Alteración del orden público | titular | media | convivencia | 0
            Abandono o maltrato intrafamiliar | titular | urgente | convivencia | 1
            Enviar sugerencia o propuesta de mejora sobre convivencia entre vecinos | titular | baja | convivencia | 0
            Reportar queja o reclamo sobre un vecino o su comportamiento | titular | media | convivencia | 0
            # ── Celador → Administrador ──
            Reportar novedad o daño en zonas comunes | celador | media | administrador | 0
            Reporte de daños o mal funcionamiento de infraestructura | celador | urgente | administrador | 0
            Reporte relacionado con un vehículo | celador | media | administrador | 0
            Novedad relacionada con parqueadero | celador | media | administrador | 0
            Novedad relacionada con mascotas | celador | baja | administrador | 0
            Reporte relacionado con correspondencia o paquetes | celador | media | administrador | 0
            Otro trámite administrativo o legal | celador | media | administrador | 0
            Reporte de riesgo de seguridad | celador | urgente | administrador | 0
            Ingreso/salida de trasteo o elementos no autorizados | celador | media | administrador | 0
            Agresiones o amenazas a personal operativo | celador | urgente | administrador | 0
            Situaciones que ponen en peligro la seguridad o integridad del conjunto | celador | urgente | administrador | 0
            Reporte de contaminación, derrames, plagas o salubridad | celador | urgente | administrador | 0
            Reportar pérdida, robo o daño mayor | celador | urgente | administrador | 0
            Fallas en servicios básicos del conjunto | celador | urgente | administrador | 0
            # ── Celador → Comité de Convivencia ──
            Reporte de incidente LEVE con mascota | celador | baja | convivencia | 0
            Reporte de incidente GRAVE con mascota | celador | urgente | convivencia | 1
            Reporte de desechos o excrementos de mascotas | celador | media | convivencia | 0
            Ruido excesivo o situaciones que perturban la tranquilidad | celador | media | convivencia | 0
            Conflictos entre vecinos o comportamientos inadecuados | celador | media | convivencia | 0
            Agresiones o situaciones de riesgo personal | celador | urgente | convivencia | 1
            Consumo o expendio de sustancias ilícitas | celador | urgente | convivencia | 1
            Robos, Daños o riesgos sobre bienes e infraestructura | celador | urgente | convivencia | 1
            Invasión de propiedad privada | celador | media | convivencia | 0
            Situaciones que ponen en peligro la salud pública | celador | urgente | convivencia | 1
            Situaciones que ponen en peligro la vida o integridad | celador | urgente | convivencia | 1
            Manejo inadecuado de basuras o desechos | celador | media | convivencia | 0
            Reporte de uso inadecuado de zonas comunes | celador | urgente | convivencia | 1
            Actividades ilegales realizadas dentro del conjunto | celador | media | convivencia | 0
            Solicitud de mesa conciliadora con otro vecino | celador | baja | convivencia | 0
            Objetos no autorizados en el balcón - Recurrencia | celador | baja | convivencia | 0
            Alteración del orden público | celador | media | convivencia | 0
            Abandono o maltrato intrafamiliar | celador | urgente | convivencia | 1
            TXT);

        $__catStmt = $__pdo->prepare(
            "INSERT INTO categorias_ticket (nombre, rol, criticidad, destino_rol, exencion_admin, activo)
             VALUES (?, ?, ?, ?, ?, 1)"
        );
        foreach ($__categoriasV11 as $__cat) {
            $__catStmt->execute($__cat);
        }
    }

    // ── tickets: prioridad pasa a ser calculada por categoría + columnas de enrutamiento ──
    if (!$__col('tickets', 'destino_rol')) {
        $__pdo->exec("ALTER TABLE tickets MODIFY prioridad ENUM('baja','media','alta','urgente') NOT NULL DEFAULT 'media'");
        $__pdo->exec("UPDATE tickets SET prioridad = 'urgente' WHERE prioridad = 'alta'");
        $__pdo->exec("ALTER TABLE tickets MODIFY prioridad ENUM('baja','media','urgente') NOT NULL DEFAULT 'media'");

        $__pdo->exec("ALTER TABLE tickets ADD COLUMN destino_rol ENUM('administrador','contador','convivencia') NOT NULL DEFAULT 'administrador'");
        $__pdo->exec("ALTER TABLE tickets ADD COLUMN visible_admin_exencion TINYINT(1) NOT NULL DEFAULT 0");
        $__pdo->exec("ALTER TABLE tickets ADD COLUMN escalado_admin TINYINT(1) NOT NULL DEFAULT 0");
    }
});

habbit_migracion('v12', function (PDO $__pdo): void {
    // Rol interno "ingeniero" (invisible en la UI, con todos los poderes de administrador)
    $__existeRol = $__pdo->query("SELECT COUNT(*) FROM roles WHERE nombre = 'ingeniero'")->fetchColumn();
    if (!$__existeRol) {
        $__pdo->exec("INSERT INTO roles (nombre) VALUES ('ingeniero')");
    }

    // Parámetro editable del cargo de gestión del sistema (antes hardcodeado en 1000)
    $__existeParam = $__pdo->query("SELECT COUNT(*) FROM parametros WHERE clave = 'cargo_gestion_sistema'")->fetchColumn();
    if (!$__existeParam) {
        $__pdo->exec(
            "INSERT INTO parametros (clave, valor, descripcion) VALUES
             ('cargo_gestion_sistema', 1000.0000, 'Cargo de gestión del sistema por factura (solo editable por el rol interno ingeniero)')"
        );
    }
});

habbit_migracion('v13', function (PDO $__pdo): void {
    // Ciclo de vida de casos de Convivencia: se agregan como valores adicionales del
    // mismo ENUM (no se quitan abierto/en_proceso/cerrado, así los tickets históricos
    // de administrador/contador y los ya existentes de convivencia no se ven afectados).
    // Solo si al ENUM aún le faltan los estados de Convivencia. Sin esta guarda corría en
    // CADA sesión y su lista no trae los de la v16 (en_revision / en_tramite / tramitado):
    // con el sql_mode no estricto de XAMPP, MariaDB vaciaba en silencio el estado de esos
    // tickets (pasó con los #9 y #16) y la v16 ampliaba el ENUM después, sin recuperarlos.
    $__estadoV13 = $__pdo->query("SHOW COLUMNS FROM tickets LIKE 'estado'")->fetch(PDO::FETCH_ASSOC);
    if ($__estadoV13 && strpos($__estadoV13['Type'], "'en_revision_convivencia'") === false) {
        $__pdo->exec("ALTER TABLE tickets MODIFY estado ENUM(
            'abierto','en_proceso','cerrado',
            'en_revision_convivencia','llamado_atencion_pedagogico','citacion_conciliacion',
            'reincidente_requiere_atencion','acuerdo_compromisos','asignado_administracion',
            'cierre_preventivo','archivado'
        ) NOT NULL DEFAULT 'abierto'");
    }
});

habbit_migracion('v14', function (PDO $__pdo): void {
    $__col = fn($t, $c) => habbit_columna_existe($__pdo, $t, $c);

    // ── Espacios: valor por hora que define el administrador al crearlos ──
    if (!$__col('espacios_reserva', 'precio_hora')) {
        $__pdo->exec("ALTER TABLE espacios_reserva ADD COLUMN precio_hora DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER descripcion");
    }

    // ── Reservas: cobro, código de confirmación y verificación en portería ──
    if (!$__col('reservas', 'codigo_confirmacion')) {
        $__pdo->exec("ALTER TABLE reservas ADD COLUMN precio_total DECIMAL(12,2) NOT NULL DEFAULT 0");
        $__pdo->exec("ALTER TABLE reservas ADD COLUMN codigo_confirmacion VARCHAR(10) NOT NULL DEFAULT ''");
        $__pdo->exec("ALTER TABLE reservas ADD COLUMN factura_id INT UNSIGNED DEFAULT NULL");
        $__pdo->exec("ALTER TABLE reservas ADD COLUMN codigo_verificado_en TIMESTAMP NULL DEFAULT NULL");
        $__pdo->exec("ALTER TABLE reservas ADD COLUMN verificado_por INT UNSIGNED DEFAULT NULL");
        $__pdo->exec("ALTER TABLE reservas ADD INDEX idx_r_codigo (codigo_confirmacion)");
        $__pdo->exec("ALTER TABLE reservas ADD CONSTRAINT fk_reservas_factura
                      FOREIGN KEY (factura_id) REFERENCES facturas(id) ON DELETE SET NULL");

        // 'activa' → 'confirmada': se amplía el ENUM, se migran las filas y recién ahí se recorta,
        // para que ninguna reserva existente quede con un valor fuera del ENUM.
        $__pdo->exec("ALTER TABLE reservas MODIFY estado ENUM('activa','cancelada','pendiente_pago','confirmada') NOT NULL DEFAULT 'pendiente_pago'");
        $__pdo->exec("UPDATE reservas SET estado = 'confirmada' WHERE estado = 'activa'");
        $__pdo->exec("ALTER TABLE reservas MODIFY estado ENUM('pendiente_pago','confirmada','cancelada') NOT NULL DEFAULT 'pendiente_pago'");
    }

    // ── Concepto de cobro para las reservas (la factura que paga el titular) ──
    $__pdo->exec("ALTER TABLE conceptos_cobro MODIFY tipo ENUM('administracion','arriendo','multa','cuota_extraordinaria','parqueadero','reserva') NOT NULL");
    // Se busca por nombre (no por tipo) para no duplicar la fila si quedó guardada
    // con un tipo inválido por haberse sembrado antes de ampliar el ENUM.
    $__existeConcepto = $__pdo->query(
        "SELECT COUNT(*) FROM conceptos_cobro WHERE nombre = 'Reserva de espacio común'"
    )->fetchColumn();
    if ($__existeConcepto) {
        $__pdo->exec("UPDATE conceptos_cobro SET tipo = 'reserva' WHERE nombre = 'Reserva de espacio común' AND tipo <> 'reserva'");
    } else {
        $__pdo->exec(
            "INSERT INTO conceptos_cobro (nombre, tipo, aplica_mora, activo, valor_defecto) VALUES
             ('Reserva de espacio común', 'reserva', 0, 1, NULL)"
        );
    }
});

habbit_migracion('v15', function (PDO $__pdo): void {
    // Llamados de atención a titulares (los emiten celador, convivencia o administrador).
    // Quedan asociados al usuario indefinidamente hasta que uno de esos roles los retire;
    // el retiro es lógico (activo = 0) para conservar el historial.
    $__pdo->exec(
        "CREATE TABLE IF NOT EXISTS llamados_atencion (
            id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            usuario_id   INT UNSIGNED NOT NULL,
            creado_por   INT UNSIGNED NOT NULL,
            motivo       VARCHAR(150) NOT NULL,
            descripcion  TEXT         NOT NULL,
            activo       TINYINT(1)   NOT NULL DEFAULT 1,
            retirado_por INT UNSIGNED DEFAULT NULL,
            retirado_en  TIMESTAMP    NULL DEFAULT NULL,
            creado_en    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_la_usuario_activo (usuario_id, activo),
            FOREIGN KEY (usuario_id)   REFERENCES usuarios(id) ON DELETE CASCADE,
            FOREIGN KEY (creado_por)   REFERENCES usuarios(id),
            FOREIGN KEY (retirado_por) REFERENCES usuarios(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
});

/* =============================================================
   v16 — Estados propios del Administrador + documentos de proceso
   ============================================================= */
habbit_migracion('v16', function (PDO $__pdo): void {
    // Ciclo de estados propio del Administrador: En Revisión → En Trámite → Tramitado / Terminado.
    // Solo se AMPLÍA el ENUM (los valores viejos siguen vivos en tickets ya creados).
    $__col = $__pdo->query("SHOW COLUMNS FROM tickets LIKE 'estado'")->fetch(PDO::FETCH_ASSOC);
    if ($__col && strpos($__col['Type'], "'en_tramite'") === false) {
        $__pdo->exec(
            "ALTER TABLE tickets MODIFY estado ENUM(
                'abierto','en_proceso','cerrado',
                'en_revision','en_tramite','tramitado',
                'en_revision_convivencia','llamado_atencion_pedagogico','citacion_conciliacion',
                'reincidente_requiere_atencion','acuerdo_compromisos','asignado_administracion',
                'cierre_preventivo','archivado'
             ) NOT NULL DEFAULT 'abierto'"
        );
    }

    // Comprobantes del proceso (PDF / Word) adjuntos por administrador y convivencia.
    // El archivo vive fuera del alcance web directo y se sirve por routes/tickets.php.
    $__pdo->exec(
        "CREATE TABLE IF NOT EXISTS documentos_ticket (
            id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ticket_id       INT UNSIGNED NOT NULL,
            subido_por      INT UNSIGNED NOT NULL,
            nombre_original VARCHAR(255) NOT NULL,
            archivo         VARCHAR(255) NOT NULL,
            extension       VARCHAR(10)  NOT NULL,
            tamano          INT UNSIGNED NOT NULL DEFAULT 0,
            creado_en       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_doc_ticket (ticket_id),
            FOREIGN KEY (ticket_id)  REFERENCES tickets(id) ON DELETE CASCADE,
            FOREIGN KEY (subido_por) REFERENCES usuarios(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
});

/* =============================================================
   v17 — Destinatario de los documentos de una solicitud
   ============================================================= */
habbit_migracion('v17', function (PDO $__pdo): void {
    // 'interno'  → comprobante del proceso: solo administrador y convivencia.
    // 'titular'  → documento dirigido al propietario que radicó la solicitud (lo sube el contador).
    $__hay = $__pdo->query("SHOW COLUMNS FROM documentos_ticket LIKE 'visibilidad'")->fetch();
    if (!$__hay) {
        $__pdo->exec(
            "ALTER TABLE documentos_ticket
             ADD COLUMN visibilidad ENUM('interno','titular') NOT NULL DEFAULT 'interno' AFTER extension"
        );
    }
});

// ─── Migración v18: nombre del conjunto editable por el administrador ─────────
habbit_migracion('v18', function (PDO $__pdo): void {
    // `parametros.valor` es DECIMAL(15,4) y no sirve para texto, así que los
    // parámetros de texto (hoy solo el nombre del conjunto) viven en su propia
    // columna. Para esas filas `valor` queda en 0 y se ignora.
    $__hay = $__pdo->query("SHOW COLUMNS FROM parametros LIKE 'valor_texto'")->fetch();
    if (!$__hay) {
        $__pdo->exec("ALTER TABLE parametros ADD COLUMN valor_texto VARCHAR(255) DEFAULT NULL AFTER valor");
    }

    // Semilla con el valor que hasta ahora estaba fijo en la constante CONJUNTO_NOMBRE.
    $__existe = $__pdo->query("SELECT 1 FROM parametros WHERE clave = 'nombre_conjunto'")->fetchColumn();
    if (!$__existe) {
        $__stmt = $__pdo->prepare(
            "INSERT INTO parametros (clave, valor, valor_texto, descripcion)
             VALUES ('nombre_conjunto', 0, ?, 'Nombre del conjunto visible en la app y en los correos')"
        );
        $__stmt->execute([defined('CONJUNTO_NOMBRE') ? CONJUNTO_NOMBRE : 'Conjunto Residencial Habbit']);
    }
});

// ─── Migración v19: límite de 24 h para pagar una reserva ────────────────────
habbit_migracion('v19', function (PDO $__pdo): void {
    // Tres estados en una sola columna, para no añadir dos:
    //   NULL → la reserva no fue cancelada por vencimiento (activa, o cancelada a mano).
    //   0    → la canceló el vencimiento y falta avisarle al titular.
    //   1    → ya se le avisó. Lo marca cron/diario.php tras enviar el correo.
    $__hay = $__pdo->query("SHOW COLUMNS FROM reservas LIKE 'notif_vencimiento_enviada'")->fetch();
    if (!$__hay) {
        $__pdo->exec(
            "ALTER TABLE reservas
             ADD COLUMN notif_vencimiento_enviada TINYINT(1) DEFAULT NULL AFTER estado"
        );
    }
});

// ─── Migración v20: varios vehículos por titular ─────────────────────────────
habbit_migracion('v20', function (PDO $__pdo): void {
    // `usuarios.placa_vehiculo` solo admite una placa. Esta tabla guarda todas,
    // una fila por vehículo. La columna vieja se mantiene con la PRIMERA placa
    // porque la leen el sorteo, el reporte de parqueaderos y varias consultas.
    $__pdo->exec(
        "CREATE TABLE IF NOT EXISTS vehiculos_usuario (
            id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            usuario_id INT UNSIGNED NOT NULL,
            tipo       ENUM('carro','moto') NOT NULL,
            placa      VARCHAR(20)  NOT NULL,
            creado_en  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_vu_usuario (usuario_id, tipo),
            FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    // Traslada las placas que ya existían para no perder nada. Solo la primera vez:
    // si la tabla ya tiene filas de ese usuario, no se duplica.
    $__pdo->exec(
        "INSERT INTO vehiculos_usuario (usuario_id, tipo, placa)
         SELECT u.id,
                CASE WHEN u.tipo_vehiculo = 'moto' THEN 'moto' ELSE 'carro' END,
                u.placa_vehiculo
         FROM usuarios u
         WHERE u.placa_vehiculo IS NOT NULL AND u.placa_vehiculo <> ''
           AND NOT EXISTS (SELECT 1 FROM vehiculos_usuario v WHERE v.usuario_id = u.id)"
    );
});

// ─── Migración v21: el Admin lleva su propio estado en los casos escalados ───
habbit_migracion('v21', function (PDO $__pdo): void {
    // Un caso escalado desde Convivencia tiene DOS estados en paralelo:
    //   `estado`       → el de Convivencia, que queda congelado al escalar.
    //   `estado_admin` → el ciclo propio del Administrador sobre ese caso.
    // NULL significa que la solicitud nunca se designó al Admin.
    $__hay = $__pdo->query("SHOW COLUMNS FROM tickets LIKE 'estado_admin'")->fetch();
    if (!$__hay) {
        $__pdo->exec(
            "ALTER TABLE tickets
             ADD COLUMN estado_admin ENUM('en_revision','en_tramite','tramitado')
             DEFAULT NULL AFTER estado"
        );
        // Los que ya estaban escalados arrancan en el primer estado del ciclo.
        $__pdo->exec(
            "UPDATE tickets SET estado_admin = 'en_revision'
             WHERE escalado_admin = 1 AND estado_admin IS NULL"
        );
    }
});

// ─── Migración v22: notas internas en las solicitudes ───────────────────────
habbit_migracion('v22', function (PDO $__pdo): void {
    // `comentarios_ticket` ya era la conversación con quien radicó la solicitud
    // (cada respuesta del staff le manda correo). Esta bandera separa de ahí las
    // notas internas: interno = 1 solo las ven administrador y convivencia, y no
    // generan ningún aviso. Las filas existentes quedan en 0, o sea públicas.
    $__hay = $__pdo->query("SHOW COLUMNS FROM comentarios_ticket LIKE 'interno'")->fetch();
    if (!$__hay) {
        $__pdo->exec(
            "ALTER TABLE comentarios_ticket
             ADD COLUMN interno TINYINT(1) NOT NULL DEFAULT 0 AFTER comentario"
        );
    }
});

// ─── Migración v23: medidas aplicadas a una solicitud ───────────────────────
habbit_migracion('v23', function (PDO $__pdo): void {
    // Una fila por medida marcada, con quién la marcó y cuándo: son sanciones,
    // así que interesa el rastro, no solo el estado final.
    // `medida` es VARCHAR y no ENUM a propósito: el catálogo vive en
    // habbit_medidas_solicitud() y agregar una opción no debe exigir migración.
    $__pdo->exec(
        "CREATE TABLE IF NOT EXISTS medidas_ticket (
            id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ticket_id   INT UNSIGNED NOT NULL,
            medida      VARCHAR(50)  NOT NULL,
            marcado_por INT UNSIGNED NOT NULL,
            creado_en   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_medida_ticket (ticket_id, medida),
            FOREIGN KEY (ticket_id)   REFERENCES tickets(id) ON DELETE CASCADE,
            FOREIGN KEY (marcado_por) REFERENCES usuarios(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
});

// ─── Migración v24: permiso para cambiar la información de vehículo ─────────
habbit_migracion('v24', function (PDO $__pdo): void {
    // Tras el primer registro, el titular necesita autorización del admin para
    // tocar sus vehículos. Cada solicitud guarda las dos fotos y, al aprobarse,
    // un código de un solo uso que el titular pega en su perfil para desbloquear.
    $__pdo->exec(
        "CREATE TABLE IF NOT EXISTS permisos_vehiculo (
            id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            usuario_id    INT UNSIGNED NOT NULL,
            ticket_id     INT UNSIGNED DEFAULT NULL,
            tarjeta_url   VARCHAR(255) NOT NULL,
            soat_url      VARCHAR(255) NOT NULL,
            estado        ENUM('pendiente','aprobado','denegado') NOT NULL DEFAULT 'pendiente',
            codigo        VARCHAR(12)  DEFAULT NULL,
            usado         TINYINT(1)   NOT NULL DEFAULT 0,
            respuesta     TEXT         DEFAULT NULL,
            resuelto_por  INT UNSIGNED DEFAULT NULL,
            resuelto_en   TIMESTAMP    NULL DEFAULT NULL,
            creado_en     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_pv_usuario (usuario_id, estado, usado),
            FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
            FOREIGN KEY (ticket_id)  REFERENCES tickets(id)  ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    // Categoría del ticket que le llega al Admin. Va con activo = 0 a propósito:
    // el sistema la crea sola, no debe ofrecerse en el selector del titular
    // (getCategorias() filtra por activo = 1).
    $__existe = $__pdo->query(
        "SELECT id FROM categorias_ticket
         WHERE nombre = 'Autorización de cambio de información de vehículo'"
    )->fetchColumn();
    if (!$__existe) {
        $__pdo->exec(
            "INSERT INTO categorias_ticket (nombre, rol, criticidad, destino_rol, exencion_admin, activo)
             VALUES ('Autorización de cambio de información de vehículo', 'titular', 'media', 'administrador', 0, 0)"
        );
    }
});

// ─── Migración v25: documentos adjuntos a los llamados de atención ──────────
habbit_migracion('v25', function (PDO $__pdo): void {
    // Soportes (PDF, Word o fotos) que adjunta quien emite el llamado. Los ve el
    // staff del módulo y el titular al que va dirigido; el archivo vive en
    // uploads/documentos/ (bloqueada por .htaccess) y solo sale por routes/llamados.php.
    $__pdo->exec(
        "CREATE TABLE IF NOT EXISTS documentos_llamado (
            id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            llamado_id      INT UNSIGNED NOT NULL,
            subido_por      INT UNSIGNED NOT NULL,
            nombre_original VARCHAR(255) NOT NULL,
            archivo         VARCHAR(255) NOT NULL,
            extension       VARCHAR(10)  NOT NULL,
            tamano          INT UNSIGNED NOT NULL DEFAULT 0,
            creado_en       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_dl_llamado (llamado_id),
            FOREIGN KEY (llamado_id) REFERENCES llamados_atencion(id) ON DELETE CASCADE,
            FOREIGN KEY (subido_por) REFERENCES usuarios(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
});

// ─── Migración v26: fecha en que se pagó cada factura ──────────────────────
habbit_migracion('v26', function (PDO $__pdo): void {
    // Va en la factura y no se deriva de pagos porque el botón «marcar como pagada»
    // del admin (FacturaController::marcarPagado()) no crea fila en pagos. La fija
    // FacturaModel::marcarPagado(), que es por donde pasan los dos caminos de pago.
    $__hay = $__pdo->query("SHOW COLUMNS FROM facturas LIKE 'fecha_pago'")->fetch();
    if (!$__hay) {
        $__pdo->exec("ALTER TABLE facturas ADD COLUMN fecha_pago TIMESTAMP NULL DEFAULT NULL AFTER estado");
        // Facturas ya pagadas: se toma la fecha de su último pago registrado. Las que
        // se marcaron a mano no tienen pagos y quedan en NULL (fecha desconocida).
        $__pdo->exec(
            "UPDATE facturas f
             JOIN (SELECT factura_id, MAX(fecha_pago) AS fp FROM pagos GROUP BY factura_id) p
               ON p.factura_id = f.id
             SET f.fecha_pago = p.fp
             WHERE f.estado = 'pagado'"
        );
    }
});

// ─── Migración v27: fotos y documentos adjuntos a las noticias ──────────────
habbit_migracion('v27', function (PDO $__pdo): void {
    // Varias fotos y documentos por noticia (ver NoticiaAdjuntoModel). La columna
    // noticias.imagen_url se conserva para las noticias que ya tenían su imagen única.
    $__pdo->exec(
        "CREATE TABLE IF NOT EXISTS adjuntos_noticia (
            id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            noticia_id      INT UNSIGNED NOT NULL,
            tipo            ENUM('imagen','documento') NOT NULL,
            nombre_original VARCHAR(255) NOT NULL,
            archivo         VARCHAR(255) NOT NULL,
            extension       VARCHAR(10)  NOT NULL,
            tamano          INT UNSIGNED NOT NULL DEFAULT 0,
            creado_en       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_an_noticia (noticia_id),
            FOREIGN KEY (noticia_id) REFERENCES noticias(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
});

// ─── Migración v28: datos del conjunto para el encabezado de la factura ──────
habbit_migracion('v28', function (PDO $__pdo): void {
    // La información legal no cabe en 255 caracteres. Pasar a TEXT no es un ENUM,
    // pero igual va detrás de la guarda para no repetir el ALTER en cada sesión.
    $__col = $__pdo->query("SHOW COLUMNS FROM parametros LIKE 'valor_texto'")->fetch();
    if ($__col && stripos((string) $__col['Type'], 'varchar') !== false) {
        $__pdo->exec("ALTER TABLE parametros MODIFY valor_texto TEXT NULL");
    }

    $__stmt = $__pdo->prepare(
        "INSERT IGNORE INTO parametros (clave, valor, valor_texto, descripcion) VALUES (?, 0, NULL, ?)"
    );
    foreach (habbit_filas(<<<TXT
        conjunto_nit         | NIT del conjunto (factura)
        conjunto_direccion   | Dirección del conjunto (factura)
        conjunto_telefono    | Teléfono del conjunto (factura)
        conjunto_email       | Email del conjunto (factura)
        conjunto_info_legal  | Información legal al pie de la factura
        TXT) as [$__clave, $__desc]) {
        $__stmt->execute([$__clave, $__desc]);
    }
});

// ─── Migración v29: correo de factura nueva pendiente de enviar ──────────────
// Tres estados: NULL = no aplica (facturas viejas, reservas, factura individual) ·
// 0 = cobro creado, falta su correo · 1 = correo enviado. El cobro masivo la deja en 0 y
// envía después de responderle al admin; lo que quede en 0 lo recoge cron/diario.php.
habbit_migracion('v29', fn (PDO $__pdo) => habbit_agregar_columna($__pdo, 'facturas', 'notif_factura_enviada', "TINYINT(1) NULL DEFAULT NULL"));

// ─── Migración v30: reparar solicitudes con el estado vacío ──────────────────
// La v13 redefinía tickets.estado en cada sesión sin los valores de la v16, y con el
// sql_mode no estricto eso dejaba en '' las solicitudes del Administrador que estaban en
// en_revision / en_tramite / tramitado (ya tiene guarda, pero el daño pudo quedar en una
// instalación que corrió la versión vieja). Se devuelven a un estado válido: las cerradas
// a 'tramitado' (incluye los permisos de vehículo, que es el único que les pone
// VehiculoController::resolver()); las abiertas a 'en_revision', porque ya no se puede
// saber si iban en trámite y así al menos vuelven a la bandeja del admin.
habbit_migracion('v30', function (PDO $__pdo): void {
    $__pdo->exec(
        "UPDATE tickets
         SET estado = IF(cerrado_en IS NOT NULL, 'tramitado', 'en_revision')
         WHERE estado = '' AND destino_rol = 'administrador'"
    );
});

// ─── Migración v31: freno de intentos (inicio de sesión y recuperación de contraseña) ─
// Una fila por intento; `clave` es el SHA-256 del correo o de la IP (ver IntentoModel).
habbit_migracion('v31', function (PDO $__pdo): void {
    $__pdo->exec(
        "CREATE TABLE IF NOT EXISTS intentos_acceso (
            id        BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tipo      VARCHAR(20) NOT NULL,
            clave     CHAR(64)    NOT NULL,
            creado_en TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ia_buscar (tipo, clave, creado_en)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
});

// ─── Migración v32: pagos en línea por Wompi ─────────────────────────────────
// Una fila por intento de pago (cada vez que el titular pulsa «Pagar en línea»).
// `referencia` es la que se le manda a Wompi y no se repite; `wompi_id` es el id que Wompi
// le da a la transacción; `aplicada` = 1 si ese pago fue el que dejó pagada la factura.
// factura_id y usuario_id quedan en NULL si la factura o el usuario se borran: el registro
// de un dinero recibido no puede desaparecer con ellos. `estado` es VARCHAR y no ENUM a
// propósito, para no tener que alterar la tabla si mañana aparece un estado nuevo
// (iniciada · pendiente · aprobada · rechazada · anulada · error · vencida).
habbit_migracion('v32', function (PDO $__pdo): void {
    $__pdo->exec(
        "CREATE TABLE IF NOT EXISTS transacciones_wompi (
            id             INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
            factura_id     INT UNSIGNED    NULL,
            usuario_id     INT UNSIGNED    NULL,
            referencia     VARCHAR(60)     NOT NULL,
            monto_centavos BIGINT UNSIGNED NOT NULL,
            costo_centavos BIGINT UNSIGNED NOT NULL DEFAULT 0,
            estado         VARCHAR(20)     NOT NULL DEFAULT 'iniciada',
            wompi_id       VARCHAR(60)     NULL,
            metodo         VARCHAR(40)     NULL,
            aplicada       TINYINT(1)      NOT NULL DEFAULT 0,
            detalle        VARCHAR(255)    NULL,
            revisado_en    TIMESTAMP       NULL DEFAULT NULL,
            creado_en      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
            actualizado_en TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_tw_referencia (referencia),
            INDEX idx_tw_factura (factura_id),
            INDEX idx_tw_usuario (usuario_id),
            INDEX idx_tw_estado  (estado, creado_en),
            INDEX idx_tw_wompi   (wompi_id),
            CONSTRAINT fk_tw_factura FOREIGN KEY (factura_id) REFERENCES facturas(id) ON DELETE SET NULL,
            CONSTRAINT fk_tw_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
});

// ─── Migración v33: costo de transacción de Wompi dentro de cada intento ──────
// monto_centavos es todo lo que paga el titular; costo_centavos, la parte de ese total que
// se queda Wompi (ver WompiService::costoTransaccion()). La v32 ya crea la columna en una
// instalación nueva; esta la agrega donde la tabla nació sin ella (07/10/2026).
habbit_migracion('v33', fn (PDO $__pdo) => habbit_agregar_columna($__pdo, 'transacciones_wompi', 'costo_centavos', "BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER monto_centavos"));

// ─── Migración v34: autorización de ingreso de trasteo ──────────────────────
// El titular pide permiso para ingresar un trasteo. El Administrador solo puede
// autorizarlo (genera un código de portería de un solo uso) o no autorizarlo
// (con el motivo obligatorio). El celador valida el código en «Reservas y
// Autorizaciones». Cada ticket de la categoría «Solicitud ingreso de trasteo»
// tiene una fila aquí.
habbit_migracion('v34', function (PDO $__pdo): void {
    $__pdo->exec(
        "CREATE TABLE IF NOT EXISTS permisos_trasteo (
            id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ticket_id      INT UNSIGNED NOT NULL,
            usuario_id     INT UNSIGNED NOT NULL,
            estado         ENUM('pendiente','aprobado','denegado') NOT NULL DEFAULT 'pendiente',
            codigo         VARCHAR(12)  DEFAULT NULL,
            usado          TINYINT(1)   NOT NULL DEFAULT 0,
            respuesta      TEXT         DEFAULT NULL,
            resuelto_por   INT UNSIGNED DEFAULT NULL,
            resuelto_en    TIMESTAMP    NULL DEFAULT NULL,
            verificado_por INT UNSIGNED DEFAULT NULL,
            verificado_en  TIMESTAMP    NULL DEFAULT NULL,
            creado_en      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_pt_ticket (ticket_id),
            INDEX idx_pt_codigo (codigo),
            INDEX idx_pt_usuario (usuario_id, estado),
            FOREIGN KEY (ticket_id)      REFERENCES tickets(id)  ON DELETE CASCADE,
            FOREIGN KEY (usuario_id)     REFERENCES usuarios(id) ON DELETE CASCADE,
            FOREIGN KEY (resuelto_por)   REFERENCES usuarios(id) ON DELETE SET NULL,
            FOREIGN KEY (verificado_por) REFERENCES usuarios(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    // Las solicitudes de trasteo que ya estaban abiertas antes de esta migración
    // también entran al flujo (una fila pendiente por ticket, sin duplicar).
    $__pdo->exec(
        "INSERT IGNORE INTO permisos_trasteo (ticket_id, usuario_id)
         SELECT t.id, t.creado_por
         FROM tickets t
         JOIN categorias_ticket c ON c.id = t.categoria_id
         WHERE c.nombre = 'Solicitud ingreso de trasteo'
           AND t.status_archivado = 0
           AND t.cerrado_en IS NULL
           AND t.estado NOT IN ('cerrado', 'tramitado', 'archivado')"
    );

    // En una instalación vieja la categoría pudo no existir (la siembra la v11).
    $__existe = $__pdo->query(
        "SELECT id FROM categorias_ticket WHERE nombre = 'Solicitud ingreso de trasteo' LIMIT 1"
    )->fetchColumn();
    if (!$__existe) {
        $__pdo->exec(
            "INSERT INTO categorias_ticket (nombre, rol, criticidad, destino_rol, exencion_admin, activo)
             VALUES ('Solicitud ingreso de trasteo', 'titular', 'baja', 'administrador', 0, 1)"
        );
    }
});

// ─── Migración v35: fotos y documentos adjuntos a las encuestas ───────────────
habbit_migracion('v35', function (PDO $__pdo): void {
    $__pdo->exec(
        "CREATE TABLE IF NOT EXISTS adjuntos_encuesta (
            id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            encuesta_id     INT UNSIGNED NOT NULL,
            tipo            ENUM('imagen','documento') NOT NULL,
            nombre_original VARCHAR(255) NOT NULL,
            archivo         VARCHAR(255) NOT NULL,
            extension       VARCHAR(10)  NOT NULL,
            tamano          INT UNSIGNED NOT NULL DEFAULT 0,
            creado_en       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ae_encuesta (encuesta_id),
            FOREIGN KEY (encuesta_id) REFERENCES encuestas(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
});

require_once __DIR__ . '/helpers.php';
