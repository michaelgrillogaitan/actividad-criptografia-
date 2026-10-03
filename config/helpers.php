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
 * Catálogo de medidas que el Administrador puede marcar sobre una solicitud.
 * Agregar una opción aquí es suficiente: `medidas_ticket.medida` es VARCHAR y la
 * validación del controlador se hace contra las claves de este arreglo.
 */
function habbit_medidas_solicitud(): array
{
    return [
        'llamado_atencion_formal'   => 'Llamado de atención formal',
        'restriccion_zonas_comunes' => 'Restricción de Zonas Comunes',
        'multa_economica'           => 'Multa económica',
        'retiro_parqueadero'        => 'Retiro de Parqueadero',
        'proceso_legal'             => 'Proceso Legal / Autoridades / Policía / Juzgado',
    ];
}

/**
 * Nombre del conjunto. Lo edita el administrador y se guarda en
 * parametros.valor_texto bajo la clave 'nombre_conjunto' (migración v18).
 *
 * Cae a la constante CONJUNTO_NOMBRE de config.php si la migración todavía no
 * corrió, si la fila no existe o si la consulta falla: así una plantilla de correo
 * renderizada desde el cron nunca se queda sin nombre.
 */
function habbit_nombre_conjunto(): string
{
    static $cache = null;
    if ($cache !== null) return $cache;

    $porDefecto = defined('CONJUNTO_NOMBRE') ? CONJUNTO_NOMBRE : 'Habbit';
    try {
        require_once ROOT_DIR . '/config/database.php';
        $valor = Database::getConnection()
            ->query("SELECT valor_texto FROM parametros WHERE clave = 'nombre_conjunto'")
            ->fetchColumn();
        $cache = (is_string($valor) && trim($valor) !== '') ? trim($valor) : $porDefecto;
    } catch (\Throwable $e) {
        $cache = $porDefecto;
    }
    return $cache;
}

/**
 * URL del logo que el administrador subió para el conjunto, o null si aún no hay ninguno.
 * El archivo vive en uploads/logo_conjunto.<ext>, lo escribe routes/admin.php?action=subir_logo,
 * que borra las extensiones anteriores al subir: por eso solo puede existir una a la vez.
 */
function habbit_logo_conjunto(): ?string
{
    foreach (['png', 'jpg', 'jpeg', 'webp', 'svg'] as $ext) {
        $ruta = ROOT_DIR . '/uploads/logo_conjunto.' . $ext;
        if (file_exists($ruta)) {
            // ?v= con la fecha de modificación: el logo nuevo se guarda con el mismo nombre,
            // y sin esto el navegador del admin (que ya tenía el viejo) seguía mostrándolo
            // desde la caché mientras los demás roles veían el nuevo.
            return BASE_URL . 'uploads/logo_conjunto.' . $ext . '?v=' . filemtime($ruta);
        }
    }
    return null;
}

/**
 * Contenido de una noticia en HTML: cada línea es un párrafo y las que empiezan con «•»
 * forman una lista. Lo usan la vista del admin y la de los demás roles, que solo
 * difieren en las clases: $clases = ['p' => …, 'li' => …, 'ul' => …].
 */
function habbit_contenido_noticia(string $texto, array $clases): string
{
    $lines  = explode("\n", $texto);
    $html   = '';
    $inList = false;
    foreach ($lines as $line) {
        $t = trim($line);
        if (str_starts_with($t, '•')) {
            if (!$inList) { $html .= '<ul class="' . $clases['ul'] . '">'; $inList = true; }
            $html .= '<li class="' . $clases['li'] . '">' . htmlspecialchars(ltrim(substr($t, mb_strlen('•')))) . '</li>';
        } else {
            if ($inList) { $html .= '</ul>'; $inList = false; }
            if ($t !== '') $html .= '<p class="' . $clases['p'] . '">' . htmlspecialchars($t) . '</p>';
        }
    }
    if ($inList) $html .= '</ul>';
    return $html;
}

/**
 * Clases y etiqueta del badge de tipo de encuesta: [clases, etiqueta].
 */
function habbit_badge_tipo_encuesta(string $tipo): array
{
    return match ($tipo) {
        'si_no'        => ['bg-purple-100 text-purple-700', 'Sí / No'],
        'calificacion' => ['bg-yellow-100 text-yellow-700', 'Calificación'],
        default        => ['bg-blue-100 text-blue-700',     'Opción múltiple'],
    };
}

/**
 * Bloquea el acceso web directo a una carpeta de uploads/ escribiendo su .htaccess
 * (Require all denied + fallback Deny from all) si todavía no existe.
 *
 * uploads/ sí es servible por el navegador: se bloquea el acceso directo a la carpeta
 * de comprobantes para que solo puedan leerse vía descargar_documento.
 * Lo usan los documentos de solicitudes, de llamados de atención y de noticias.
 */
function habbit_proteger_directorio(string $dir): void
{
    $htaccess = $dir . '.htaccess';
    if (is_file($htaccess)) { return; }
    $reglas = "<IfModule mod_authz_core.c>" . PHP_EOL
            . "    Require all denied" . PHP_EOL
            . "</IfModule>" . PHP_EOL
            . "<IfModule !mod_authz_core.c>" . PHP_EOL
            . "    Order allow,deny" . PHP_EOL
            . "    Deny from all" . PHP_EOL
            . "</IfModule>" . PHP_EOL;
    @file_put_contents($htaccess, $reglas);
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
        $correos = [];
        foreach ($usuarios as $u) {
            if (empty($u['email'])) continue;
            $html = EmailService::renderPlantilla('mora_notificacion', [
                'residente_nombre' => $u['nombre'],
                'cantidad_mora'    => (int)  $u['cantidad_mora'],
                'total_mora'       => (float) $u['total_mora'],
                'base_url'         => BASE_URL,
            ]);
            // La clave es el id del usuario: es lo que recibe el callback de abajo
            $correos[(int) $u['id']] = ['email' => $u['email'], 'asunto' => 'Aviso de cartera en mora – Habbit', 'html' => $html];
        }
        // Se marca a cada usuario en cuanto su correo sale, no al final del
        // lote: si el proceso muere a mitad, quien ya fue avisado no se reenvía.
        // enviarLote() llama al callback por cada correo apenas sale su tanda.
        $enviados = (new EmailService())->enviarLote(
            $correos,
            fn($usuarioId) => $fm->marcarMoraNotificadaUsuario((int) $usuarioId)
        );
        if ($enviados < count($correos)) {
            error_log('[Mora auto] Se enviaron ' . $enviados . ' de ' . count($correos) . ' avisos');
        }
    } catch (\Throwable $e) {
        error_log('[Mora auto] ' . $e->getMessage());
    }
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

    try {
        $correos = [];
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
            // La clave es el id de la factura: es lo que recibe el callback de abajo
            $correos[(int) $f['id']] = [
                'email'  => $f['email'],
                'asunto' => "Recordatorio: tu pago vence en {$dias} días – Habbit",
                'html'   => $html,
            ];
        }
        // Igual que en la mora: se marca factura por factura al enviarla,
        // para que un corte del cron no provoque recordatorios duplicados.
        $enviados = (new EmailService())->enviarLote(
            $correos,
            fn($facturaId) => $fm->marcarRecordatorioEnviado([(int) $facturaId])
        );
        if ($enviados < count($correos)) {
            error_log('[Recordatorio] Se enviaron ' . $enviados . ' de ' . count($correos) . ' recordatorios');
        }
    } catch (\Throwable $e) {
        error_log('[Recordatorio] Error: ' . $e->getMessage());
    }
}
