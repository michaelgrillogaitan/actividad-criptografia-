<?php
/**
 * Cron diario de Habbit — ejecutar a las 7:00 am vía cPanel o task scheduler.
 *
 * cPanel → Cron Jobs:
 *   0 7 * * *   php /home/usuario/public_html/cron/diario.php >> /home/usuario/logs/habbit_cron.log 2>&1
 *
 * XAMPP local (Windows Task Scheduler):
 *   C:\xampp\php\php.exe C:\xampp\htdocs\Kabash Retail_1\cron\diario.php
 *
 * Tareas:
 *   1. Detecta facturas vencidas y actualiza estado a 'mora' + envía emails
 *   2. Envía recordatorios de pago a facturas que vencen en N días
 */

// CLI no usa cookies de sesión; iniciamos sesión en archivo temporal para que
// config.php pueda ejecutar las migraciones sin errores
if (php_sapi_name() === 'cli') {
    ini_set('session.use_cookies', '0');
    ini_set('session.use_only_cookies', '0');
}

@session_start();

$root = dirname(__DIR__);
require_once $root . '/config/config.php';
require_once $root . '/config/database.php';
require_once $root . '/models/BaseModel.php';
require_once $root . '/models/FacturaModel.php';
require_once $root . '/config/helpers.php';

$fm = new FacturaModel();

// ── 1. Mora ──────────────────────────────────────────────────────────────────
$afectadas = $fm->actualizarMora();
echo '[' . date('Y-m-d H:i:s') . '] Mora: ' . $afectadas . " factura(s) actualizadas.\n";

habbit_notif_mora($fm);
echo '[' . date('Y-m-d H:i:s') . "] Notificaciones de mora procesadas.\n";

// ── 2. Recordatorio de pago ───────────────────────────────────────────────────
// Lee días de antelación desde parámetros (default 5)
$dias = (int) $fm->getParametro('dias_recordatorio_pago') ?: 5;
habbit_recordatorio_pago($fm, $dias);
echo '[' . date('Y-m-d H:i:s') . "] Recordatorios de pago ({$dias} días antes) procesados.\n";
