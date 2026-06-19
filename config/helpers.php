<?php
/**
 * Helpers globales de Habbit.
 * Incluido automáticamente desde config/config.php.
 */

/**
 * Envía notificación de mora a todos los residentes cuyas facturas
 * acaban de entrar en estado 'mora' y aún no han sido notificados.
 * Se llama justo después de FacturaModel::actualizarMora().
 */
function habbit_notif_mora(FacturaModel $fm): void
{
    $usuarios = $fm->getUsuariosNuevaMora();
    if (empty($usuarios)) return;

    require_once ROOT_DIR . '/config/database.php';
    require_once ROOT_DIR . '/services/EmailService.php';

    try {
        $mailer = new EmailService();
        foreach ($usuarios as $u) {
            if (empty($u['email'])) continue;
            $html = EmailService::renderPlantilla('mora_notificacion', [
                'residente_nombre' => $u['nombre'],
                'cantidad_mora'    => (int)  $u['cantidad_mora'],
                'total_mora'       => (float) $u['total_mora'],
                'base_url'         => BASE_URL,
            ]);
            $mailer->enviar($u['email'], 'Aviso de cartera en mora – Habbit', $html);
        }
    } catch (\Throwable $e) {
        error_log('[Mora auto] ' . $e->getMessage());
    }

    // Marca todas las facturas recién detectadas para no reenviar
    $fm->marcarMoraNotificada();
}

/**
 * Envía recordatorio de pago a titulares con facturas que vencen en $dias días.
 * Se llama desde el cron diario.
 */
function habbit_recordatorio_pago(FacturaModel $fm, int $dias = 5): void
{
    $facturas = $fm->getFacturasARecordar($dias);
    if (empty($facturas)) return;

    require_once ROOT_DIR . '/config/database.php';
    require_once ROOT_DIR . '/services/EmailService.php';

    $enviados = [];
    try {
        $mailer = new EmailService();
        foreach ($facturas as $f) {
            if (empty($f['email'])) continue;
            $html = EmailService::renderPlantilla('recordatorio_pago', [
                'residente_nombre' => $f['nombre'] . ' ' . $f['apellido'],
                'concepto'         => $f['concepto'],
                'periodo'          => $f['periodo'],
                'total'            => (float) $f['total'],
                'fecha_limite'     => $f['fecha_limite'],
                'dias_restantes'   => $dias,
                'base_url'         => BASE_URL,
            ]);
            if ($mailer->enviar($f['email'], "Recordatorio: tu pago vence en {$dias} días – Habbit", $html)) {
                $enviados[] = $f['id'];
            } else {
                error_log('[Recordatorio] Fallo al enviar a: ' . $f['email']);
            }
        }
    } catch (\Throwable $e) {
        error_log('[Recordatorio] Error: ' . $e->getMessage());
    }

    if (!empty($enviados)) {
        $fm->marcarRecordatorioEnviado($enviados);
    }
}
