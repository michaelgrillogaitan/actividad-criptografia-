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
 *   0. Confirma con Wompi los pagos en línea que quedaron abiertos (solo con la pasarela encendida)
 *   1. Detecta facturas vencidas y actualiza estado a 'mora' + envía emails
 *   2. Envía recordatorios de pago a facturas que vencen en N días
 *   3. Cancela las reservas que no se pagaron a tiempo y avisa al titular
 *   4. Archiva las autorizaciones de vehículo resueltas hace más de 24 h
 *   5. Envía los correos de factura que un cobro masivo dejó pendientes
 *   6. Publica las encuestas programadas que llegan a su fecha y avisa a los titulares
 *   7. Borra la información antigua (ver models/LimpiezaModel.php)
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
require_once $root . '/models/FacturaModel.php';
require_once $root . '/config/helpers.php';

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

$fm = new FacturaModel();

// ── 0. Pagos en línea sin confirmar ───────────────────────────────────────────
// Va primero a propósito: un pago que Wompi ya aprobó y del que Habbit no se enteró (el
// titular cerró la pestaña y el aviso de Wompi no llegó) se aplica antes de calcular la
// mora y de mandar avisos de cobro por una factura que en realidad ya está pagada.
require_once $root . '/services/WompiService.php';
$pagosEnLinea = 0;
if (WompiService::activo()) {
    try {
        $pagosEnLinea = (new WompiService())->revisarAbiertas(null, 200);
    } catch (\Throwable $e) {
        error_log('[Wompi] Cron: ' . $e->getMessage());
    }
    echo '[' . date('Y-m-d H:i:s') . "] Pagos en línea aplicados: {$pagosEnLinea}.\n";
}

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

// ── 3. Reservas vencidas sin pago ─────────────────────────────────────────────
// La cancelación también corre al abrir las vistas de reservas; aquí se repite por si
// nadie las abrió, y además se envía el aviso al titular (que las vistas no mandan).
require_once $root . '/models/ReservaModel.php';
require_once $root . '/services/EmailService.php';

$rm         = new ReservaModel();
$canceladas = $rm->cancelarVencidas();
echo '[' . date('Y-m-d H:i:s') . "] Reservas vencidas sin pago canceladas: {$canceladas}.\n";

$avisos = 0;
try {
    $mailer = new EmailService();
    foreach ($rm->getVencidasSinNotificar() as $r) {
        if (empty($r['residente_email'])) {
            // Sin correo no hay nada que enviar, pero se marca igual para no reintentarlo cada día.
            $rm->marcarVencimientoNotificado((int) $r['id']);
            continue;
        }
        $html = EmailService::renderPlantilla('reserva_cancelacion', [
            'residente_nombre' => $r['residente_nombre'] . ' ' . $r['residente_apellido'],
            'espacio'          => $r['espacio'],
            'fecha'            => $r['fecha_reserva'],
            'hora_inicio'      => $r['hora_inicio'],
            'hora_fin'         => $r['hora_fin'],
            'motivo'           => 'No se registró el pago dentro de las '
                                  . ReservaModel::HORAS_LIMITE_PAGO . ' horas siguientes a la reserva.',
            'base_url'         => BASE_URL,
        ]);
        // Se marca uno por uno al enviarlo: si el cron muere a mitad, lo ya avisado no se repite.
        if ($mailer->enviar($r['residente_email'], 'Reserva cancelada por falta de pago – Habbit', $html)) {
            $rm->marcarVencimientoNotificado((int) $r['id']);
            $avisos++;
        } else {
            error_log('[Reserva vencida] Fallo al avisar a: ' . $r['residente_email']);
        }
    }
} catch (\Throwable $e) {
    error_log('[Reserva vencida] ' . $e->getMessage());
}
echo '[' . date('Y-m-d H:i:s') . "] Avisos de reserva vencida enviados: {$avisos}.\n";

// ── 4. Autorizaciones de cambio de vehículo ───────────────────────────────────
// Se archivan 24 h después de que el admin las resolvió; también corre al abrir
// las vistas de solicitudes, aquí por si nadie las abrió.
require_once $root . '/models/TicketModel.php';
$archivadasVeh = (new TicketModel())->archivarPermisosVehiculoVencidos();
echo '[' . date('Y-m-d H:i:s') . "] Autorizaciones de vehículo archivadas: {$archivadasVeh}.\n";

// ── 5. Correos de factura que quedaron pendientes ─────────────────────────────
// El cobro masivo envía sus correos justo después de responderle al admin; si ese envío
// se cortó, aquí salen los que faltaron (los marca uno por uno, no se repiten).
$facturasAvisadas = habbit_notif_facturas_nuevas($fm);
echo '[' . date('Y-m-d H:i:s') . "] Correos de factura pendientes enviados: {$facturasAvisadas}.\n";

// ── 6. Encuestas programadas ──────────────────────────────────────────────────
// Se publican el día de su fecha de publicación y se avisa a sus titulares.
require_once $root . '/models/EncuestaModel.php';
$em         = new EncuestaModel();
$publicadas = $em->activarProgramadas();
foreach ($publicadas as $encuestaId) {
    $avisados = habbit_notif_encuesta_nueva($em, $encuestaId);
    echo '[' . date('Y-m-d H:i:s') . "] Encuesta #{$encuestaId} publicada; avisos enviados: {$avisados}.\n";
}
echo '[' . date('Y-m-d H:i:s') . '] Encuestas programadas publicadas: ' . count($publicadas) . ".\n";

// ── 7. Borrado automático de información antigua ──────────────────────────────
// Facturas pagadas, solicitudes cerradas, noticias y encuestas con más de 2 años, y reservas
// con más de 1 año desde su día. Las reglas y los plazos están en models/LimpiezaModel.php.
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

// ── 8. Intentos de acceso que ya no cuentan para ningún límite ─────────────────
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
    $resumen = "mora: {$afectadas}, reservas canceladas: {$canceladas}, "
             . "avisos de reserva: {$avisos}, permisos de vehículo archivados: {$archivadasVeh}, "
             . "correos de factura pendientes: {$facturasAvisadas}, encuestas publicadas: " . count($publicadas)
             . ", registros antiguos borrados: {$totalBorrados}"
             . ", pagos en línea aplicados: {$pagosEnLinea}";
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
