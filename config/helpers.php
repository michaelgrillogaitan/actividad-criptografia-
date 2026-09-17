<?php
/**
 * Helpers globales de Habbit.
 * Incluido automáticamente desde config/config.php.
 */

/**
 * Catálogo de todos los estados posibles de un ticket (genéricos + ciclo de vida de Convivencia)
 * con su etiqueta y clases Tailwind para el badge. Usado por las vistas de titular, administrador
 * y convivencia para que el estado se vea igual en todas partes.
 */
function habbit_catalogo_estados_ticket(): array
{
    return [
        'abierto'                      => ['label' => 'Abierto',                        'bg' => 'bg-blue-100',   'text' => 'text-blue-700',   'dot' => 'bg-blue-500'],
        'en_proceso'                    => ['label' => 'En proceso',                      'bg' => 'bg-yellow-100', 'text' => 'text-yellow-700', 'dot' => 'bg-yellow-500'],
        'cerrado'                       => ['label' => 'Cerrado',                         'bg' => 'bg-green-100',  'text' => 'text-green-700',  'dot' => 'bg-green-500'],
        'en_revision'                   => ['label' => 'En Revisión',                     'bg' => 'bg-blue-100',   'text' => 'text-blue-700',   'dot' => 'bg-blue-500'],
        'en_tramite'                    => ['label' => 'En Trámite',                      'bg' => 'bg-yellow-100', 'text' => 'text-yellow-700', 'dot' => 'bg-yellow-500'],
        'tramitado'                     => ['label' => 'Tramitado / Terminado',           'bg' => 'bg-green-100',  'text' => 'text-green-700',  'dot' => 'bg-green-500'],
        'en_revision_convivencia'       => ['label' => 'En Revisión de Convivencia',      'bg' => 'bg-blue-100',   'text' => 'text-blue-700',   'dot' => 'bg-blue-500'],
        'llamado_atencion_pedagogico'   => ['label' => 'Llamado de Atención Pedagógico',  'bg' => 'bg-yellow-100', 'text' => 'text-yellow-700', 'dot' => 'bg-yellow-500'],
        'citacion_conciliacion'         => ['label' => 'Citación Conciliación',           'bg' => 'bg-orange-100', 'text' => 'text-orange-700', 'dot' => 'bg-orange-500'],
        'reincidente_requiere_atencion' => ['label' => 'Reincidente - Requiere Atención', 'bg' => 'bg-red-100',    'text' => 'text-red-700',    'dot' => 'bg-red-500'],
        'acuerdo_compromisos'           => ['label' => 'Acuerdo / Compromisos',           'bg' => 'bg-purple-100', 'text' => 'text-purple-700', 'dot' => 'bg-purple-500'],
        'asignado_administracion'       => ['label' => 'Asignado a Administración',       'bg' => 'bg-indigo-100', 'text' => 'text-indigo-700', 'dot' => 'bg-indigo-500'],
        'cierre_preventivo'             => ['label' => 'Cierre Preventivo',               'bg' => 'bg-slate-200',  'text' => 'text-slate-700',  'dot' => 'bg-slate-500'],
        'archivado'                     => ['label' => 'Archivado',                       'bg' => 'bg-slate-100',  'text' => 'text-slate-500',  'dot' => 'bg-slate-400'],
    ];
}

/**
 * Estados seleccionables para el ciclo de vida de un caso de Convivencia, en orden.
 * Reemplazan Abierto/En proceso/Cerrado únicamente para tickets con destino_rol='convivencia'.
 */
function habbit_estados_convivencia(): array
{
    return [
        'en_revision_convivencia',
        'llamado_atencion_pedagogico',
        'citacion_conciliacion',
        'reincidente_requiere_atencion',
        'acuerdo_compromisos',
        'asignado_administracion',
        'cierre_preventivo',
        'archivado',
    ];
}

/**
 * Estados seleccionables del ciclo de vida de una solicitud propia del Administrador
 * (destino_rol = 'administrador'), en orden. Reemplazan Abierto/En proceso/Cerrado.
 * El Contador conserva el trío genérico.
 */
function habbit_estados_administrador(): array
{
    return [
        'en_revision',
        'en_tramite',
        'tramitado',
    ];
}

/**
 * Un ticket se considera en estado final (no admite más seguimiento) si está
 * Cerrado (flujo genérico), Tramitado / Terminado (flujo del Administrador)
 * o Archivado (flujo de Convivencia).
 */
function habbit_estado_ticket_es_final(string $estado): bool
{
    return in_array($estado, ['cerrado', 'tramitado', 'archivado'], true);
}

/**
 * Estados que además archivan la solicitud (status_archivado = 1): la deja de ver
 * todo el mundo en los listados normales y solo se consulta con el filtro de archivadas.
 * 'archivado' lo pone Convivencia; 'tramitado' lo pone el Administrador.
 */
function habbit_estado_ticket_archiva(string $estado): bool
{
    return in_array($estado, ['tramitado', 'archivado'], true);
}

/**
 * Peso de un archivo en formato legible, para el listado de documentos de proceso.
 */
function habbit_peso_archivo(int $bytes): string
{
    if ($bytes >= 1048576) return round($bytes / 1048576, 1) . ' MB';
    if ($bytes >= 1024)    return round($bytes / 1024) . ' KB';
    return $bytes . ' B';
}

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
