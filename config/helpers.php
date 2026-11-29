<?php
/**
 * Helpers globales de Habbit.
 * Incluido automáticamente desde config/config.php.
 */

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
 * Última ejecución de cron/diario.php: ['fecha' => timestamp, 'resumen' => string], o null
 * si nunca ha corrido. El cron la guarda en parametros.cron_ultima_ejecucion al terminar.
 */
function habbit_cron_ultima_ejecucion(): ?array
{
    try {
        require_once ROOT_DIR . '/config/database.php';
        $valor = Database::getConnection()
            ->query("SELECT valor_texto FROM parametros WHERE clave = 'cron_ultima_ejecucion'")
            ->fetchColumn();
        if (!is_string($valor) || $valor === '') return null;
        [$fecha, $resumen] = array_pad(explode(' | ', $valor, 2), 2, '');
        $ts = strtotime($fecha);
        return $ts ? ['fecha' => $ts, 'resumen' => $resumen] : null;
    } catch (\Throwable $e) {
        return null;
    }
}

/**
 * <link> de los estilos de Tailwind ya compilados (assets/css/tailwind.css). Reemplaza al
 * script de cdn.tailwindcss.com, que armaba los estilos en el navegador de cada usuario.
 *
 * Va SIEMPRE al final del <head>, después de los demás estilos: ahí los ponía el script, y
 * moverlo cambia qué regla gana cuando dos pesan lo mismo. El ?v= hace que el navegador
 * recargue el archivo cada vez que se vuelve a compilar (compilar_css.bat).
 */
function habbit_css_tailwind(): string
{
    $version = @filemtime(ROOT_DIR . '/assets/css/tailwind.css') ?: 1;
    return '<link rel="stylesheet" href="' . BASE_URL . 'assets/css/tailwind.css?v=' . $version . '">';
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
 * date() con los meses en español: «F» sale como «octubre» y «M» como «Oct». PHP los da en
 * inglés («October», «Aug», «Dec») y no hay locale es_CO garantizado en el hosting.
 * $fecha es lo que acepte strtotime(); sin ella, ahora.
 */
function habbit_fecha_es(string $formato, string $fecha = 'now'): string
{
    static $meses = [
        'January' => 'enero', 'February' => 'febrero', 'March' => 'marzo', 'April' => 'abril',
        'June' => 'junio', 'July' => 'julio', 'August' => 'agosto', 'September' => 'septiembre',
        'October' => 'octubre', 'November' => 'noviembre', 'December' => 'diciembre', 'May' => 'mayo',
        'Jan' => 'Ene', 'Apr' => 'Abr', 'Aug' => 'Ago', 'Dec' => 'Dic',
    ];
    $ts = strtotime($fecha);
    if ($ts === false) return '';
    // «May» es a la vez nombre completo y abreviatura: solo se traduce si el formato pide «F».
    $mapa = $meses;
    if (!str_contains($formato, 'F')) unset($mapa['May']);
    return strtr(date($formato, $ts), $mapa);
}

/**
 * Antecedentes de un usuario para el recuadro «Datos del solicitante» y la ficha de
 * administrador/usuarios.php: cuántos llamados de atención tiene (vigentes y en total).
 *
 * La primera llamada carga los conteos de todos los usuarios con una consulta agrupada y
 * los deja en memoria: el listado llama a esta función una vez por fila.
 */
function habbit_sol_antecedentes(int $usuarioId): array
{
    static $llamados = null;
    if ($llamados === null) {
        $llamados = [];
        try {
            require_once ROOT_DIR . '/config/database.php';
            $db = Database::getConnection();
            foreach ($db->query("SELECT usuario_id, SUM(activo = 1) AS vigentes, COUNT(*) AS total
                                 FROM llamados_atencion GROUP BY usuario_id") as $f) {
                $llamados[(int) $f['usuario_id']] = [(int) $f['vigentes'], (int) $f['total']];
            }
        } catch (\Throwable $e) {
            // Sin la tabla de llamados (instalación muy vieja) se muestran en cero.
        }
    }
    [$vigentes, $total] = $llamados[$usuarioId] ?? [0, 0];
    return [
        'llamados'       => $vigentes,
        'llamados_total' => $total,
    ];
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
 * Lo usan los documentos de llamados de atención y los adjuntos de encuestas.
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
 * Manda el redirect al navegador y deja el script corriendo, para hacer después lo que
 * tarda (un lote de correos) sin tener al usuario esperando ni chocar con el timeout.
 * Lo que venga después de llamarla ya no puede escribir en la sesión ni en la respuesta:
 * los mensajes de $_SESSION hay que ponerlos ANTES.
 */
function habbit_responder_y_continuar(string $url): void
{
    session_write_close();
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Location: ' . $url);
    header('Connection: close');
    header('Content-Length: 0');
    flush();
    // Con PHP-FPM (el hosting) esto es lo que de verdad suelta la conexión.
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    ignore_user_abort(true);
    set_time_limit(0);
}

/**
 * Aviso de encuesta nueva a los titulares que la pueden responder. Mismo HTML para todos,
 * así que se arma una vez y sale por enviarLote(). Lo usan EncuestaController::crear()
 * (encuesta activa) y cron/diario.php (encuesta programada que llega a su fecha).
 * Devuelve cuántos correos salieron.
 */
function habbit_notif_encuesta_nueva(EncuestaModel $em, int $encuestaId): int
{
    try {
        require_once ROOT_DIR . '/services/EmailService.php';
        $encuesta = $em->getById($encuestaId);
        if (!$encuesta) { return 0; }

        $correos = $em->getDestinatarios($encuesta);
        if (!$correos) { return 0; }

        $alcance = 'Todo el conjunto';
        if ($encuesta['destinatario'] === 'torre' && !empty($encuesta['torre_id'])) {
            $torre   = Database::getConnection()->prepare("SELECT nombre FROM torres WHERE id = ?");
            $torre->execute([(int) $encuesta['torre_id']]);
            $alcance = $torre->fetchColumn() ?: 'Tu torre';
        }

        $html = EmailService::renderPlantilla('encuesta_nueva', [
            'encuesta_id'  => $encuestaId,
            'titulo'       => $encuesta['titulo'],
            'pregunta'     => $encuesta['pregunta'],
            'fecha_cierre' => $encuesta['fecha_cierre'],
            'alcance'      => $alcance,
            'base_url'     => BASE_URL,
        ]);
        $asunto = 'Nueva encuesta: ' . html_entity_decode($encuesta['titulo'], ENT_QUOTES, 'UTF-8') . ' – Habbit';

        $mensajes = array_map(fn($email) => ['email' => $email, 'asunto' => $asunto, 'html' => $html], $correos);
        return (new EmailService())->enviarLote($mensajes);
    } catch (\Throwable $e) {
        error_log('[Encuesta nueva] ' . $e->getMessage());
        return 0;
    }
}
