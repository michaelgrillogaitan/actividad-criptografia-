<?php
/**
 * Cron diario de Habbit — ejecutar a las 7:00 am vía cPanel o task scheduler.
 *
 * cPanel → Cron Jobs (camino normal, por línea de comandos):
 *   0 7 * * *   /usr/local/bin/php /home/USUARIO/public_html/habbit/cron/diario.php >> /home/USUARIO/habbit_cron.log 2>&1
 *
 * Alternativa si el hosting no deja ejecutar php por línea de comandos: llamarlo por web
 * con el token secreto CRON_TOKEN de config.php (vacío = la vía web queda cerrada):
 *   0 7 * * *   curl -s "https://dominio/habbit/cron/diario.php?token=EL_TOKEN" >> /home/USUARIO/habbit_cron.log 2>&1
 *
 * XAMPP local (Windows Task Scheduler):
 *   C:\xampp\php\php.exe C:\xampp\htdocs\Kabash Retail_1\cron\diario.php
 *
 * Tareas:
 *   1. Publica las encuestas programadas que llegan a su fecha y avisa a los titulares
 *   2. Borra la información antigua (ver models/LimpiezaModel.php)
 *   3. Purga los intentos de acceso que ya no cuentan para ningún límite
 *
 * Al terminar deja la fecha y el resumen en parametros.cron_ultima_ejecucion, que el
 * panel del administrador usa para avisar si el cron lleva más de un día sin correr.
 */

// CLI no usa cookies de sesión; config.php inicia la sesión en archivo temporal para
// poder ejecutar las migraciones sin errores
if (php_sapi_name() === 'cli') {
    ini_set('session.use_cookies', '0');
    ini_set('session.use_only_cookies', '0');
}

$root = dirname(__DIR__);
require_once $root . '/config/config.php';
require_once $root . '/config/database.php';
require_once $root . '/models/BaseModel.php';

// Por web solo entra quien trae el token: sin esta guarda cualquiera podía disparar el
// envío de correos abriendo la URL (el .htaccess deja pasar los .php).
if (php_sapi_name() !== 'cli') {
    $token = (string) ($_GET['token'] ?? '');
    if (!defined('CRON_TOKEN') || CRON_TOKEN === '' || !hash_equals(CRON_TOKEN, $token)) {
        http_response_code(403);
        exit('Acceso denegado.');
    }
    header('Content-Type: text/plain; charset=utf-8');
    ignore_user_abort(true);
}
set_time_limit(0);

// Una sola ejecución a la vez: dos corridas simultáneas mandarían los mismos correos.
// El hash solo arma un nombre de archivo distinto por instalación (no protege nada), pero
// se usa SHA-256 para no dejar un algoritmo débil en el código.
$candado = fopen(sys_get_temp_dir() . '/habbit_cron_' . substr(hash('sha256', $root), 0, 32) . '.lock', 'c');
if (!$candado || !flock($candado, LOCK_EX | LOCK_NB)) {
    exit('[' . date('Y-m-d H:i:s') . "] Ya hay una ejecución del cron en curso; esta se omite.\n");
}

// ── 1. Encuestas programadas ──────────────────────────────────────────────────
// Se publican el día de su fecha de publicación y se avisa a sus titulares.
require_once $root . '/models/EncuestaModel.php';
$em         = new EncuestaModel();
$publicadas = $em->activarProgramadas();
foreach ($publicadas as $encuestaId) {
    $avisados = habbit_notif_encuesta_nueva($em, $encuestaId);
    echo '[' . date('Y-m-d H:i:s') . "] Encuesta #{$encuestaId} publicada; avisos enviados: {$avisados}.\n";
}
echo '[' . date('Y-m-d H:i:s') . '] Encuestas programadas publicadas: ' . count($publicadas) . ".\n";

// ── 2. Borrado automático de información antigua ──────────────────────────────
// Encuestas con más de 2 años y reservas con más de 1 año desde su día. Las reglas y los
// plazos están en models/LimpiezaModel.php.
require_once $root . '/models/LimpiezaModel.php';
$borrados = [];
try {
    $borrados = (new LimpiezaModel())->ejecutar();
} catch (\Throwable $e) {
    error_log('[Borrado automático] ' . $e->getMessage());
}
$totalBorrados = array_sum($borrados);
echo '[' . date('Y-m-d H:i:s') . "] Borrado automático: {$totalBorrados} registro(s)"
   . ($totalBorrados > 0 ? ' — ' . json_encode($borrados) : '') . ".\n";

// ── 3. Intentos de acceso que ya no cuentan para ningún límite ─────────────────
require_once $root . '/models/IntentoModel.php';
try {
    $intentosPurgados = (new IntentoModel())->purgar();
    echo '[' . date('Y-m-d H:i:s') . "] Intentos de acceso antiguos borrados: {$intentosPurgados}.\n";
} catch (\Throwable $e) {
    error_log('[Intentos] ' . $e->getMessage());
}

// ── Registro de la ejecución ──────────────────────────────────────────────────
// Formato «AAAA-MM-DD HH:MM:SS | resumen». Lo lee habbit_cron_ultima_ejecucion().
try {
    $resumen = 'encuestas publicadas: ' . count($publicadas)
             . ", registros antiguos borrados: {$totalBorrados}";
    Database::getConnection()->prepare(
        "INSERT INTO parametros (clave, valor, valor_texto, descripcion)
         VALUES ('cron_ultima_ejecucion', 0, ?, 'Última ejecución de cron/diario.php')
         ON DUPLICATE KEY UPDATE valor_texto = VALUES(valor_texto)"
    )->execute([date('Y-m-d H:i:s') . ' | ' . $resumen]);
} catch (\Throwable $e) {
    error_log('[Cron] No se pudo registrar la ejecución: ' . $e->getMessage());
}
echo '[' . date('Y-m-d H:i:s') . "] Cron diario terminado.\n";

flock($candado, LOCK_UN);
// La sesión solo existió para las migraciones de config.php: no dejar un archivo por día.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}
