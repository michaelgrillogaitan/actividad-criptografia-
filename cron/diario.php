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
