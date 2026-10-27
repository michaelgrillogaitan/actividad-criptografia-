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
 * Datos del conjunto que encabezan la factura (migración v28): nit, direccion, telefono,
 * email e info_legal. Los edita el administrador en «Identidad del conjunto». Un dato
 * vacío llega como '' y la factura simplemente no pinta esa línea.
 */
function habbit_datos_conjunto(): array
{
    static $cache = null;
    if ($cache !== null) return $cache;

    $cache = array_fill_keys(['nit', 'direccion', 'telefono', 'email', 'info_legal'], '');
    try {
        require_once ROOT_DIR . '/config/database.php';
        $filas = Database::getConnection()
            ->query("SELECT clave, valor_texto FROM parametros WHERE clave LIKE 'conjunto\\_%'")
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($cache as $campo => $_) {
            $cache[$campo] = trim((string) ($filas['conjunto_' . $campo] ?? ''));
        }
    } catch (\Throwable $e) {
        // Sin la migración v28 la factura sale sin estos datos, nunca rota.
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

/* ── Vistas de solicitudes del staff (administrador / contador / convivencia) ──────────
 * Piezas que las tres vistas armaban igual. Cada vista sigue agregando lo suyo. */

/** Filtros comunes del listado, leídos de la URL. */
function habbit_sol_filtros_get(): array
{
    return [
        'estado'         => filter_input(INPUT_GET, 'estado',         FILTER_SANITIZE_SPECIAL_CHARS) ?? '',
        'prioridad'      => filter_input(INPUT_GET, 'prioridad',      FILTER_SANITIZE_SPECIAL_CHARS) ?? '',
        'categoria_id'   => filter_input(INPUT_GET, 'categoria_id',   FILTER_SANITIZE_NUMBER_INT)    ?? '',
        'torre_id'       => filter_input(INPUT_GET, 'torre_id',       FILTER_SANITIZE_NUMBER_INT)    ?? '',
        'apartamento_id' => filter_input(INPUT_GET, 'apartamento_id', FILTER_SANITIZE_NUMBER_INT)    ?? '',
        // '' = urgentes primero (el de siempre) · 'recientes' · 'antiguas'. Lo valida el modelo.
        'orden'          => filter_input(INPUT_GET, 'orden',          FILTER_SANITIZE_SPECIAL_CHARS) ?? '',
    ];
}

/** Rango de fechas del listado (por defecto, el mes en curso hasta hoy): [desde, hasta]. */
function habbit_sol_rango_get(): array
{
    return [
        filter_input(INPUT_GET, 'fecha_desde', FILTER_SANITIZE_SPECIAL_CHARS) ?: date('Y-m-01'),
        filter_input(INPUT_GET, 'fecha_hasta', FILTER_SANITIZE_SPECIAL_CHARS) ?: date('Y-m-d'),
    ];
}

/** Deja solo las solicitudes creadas entre $desde y $hasta (fechas Y-m-d, inclusive). */
function habbit_sol_por_fecha(array $tickets, string $desde, string $hasta): array
{
    return array_values(array_filter(
        $tickets,
        fn($t) => substr($t['creado_en'], 0, 10) >= $desde
               && substr($t['creado_en'], 0, 10) <= $hasta
    ));
}

/** «Octubre 2026» para el botón del selector de mes. */
function habbit_mes_label(string $fecha): string
{
    $meses = [1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',
              7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre'];
    return ($meses[(int) date('n', strtotime($fecha))] ?? '') . ' ' . date('Y', strtotime($fecha));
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

/** Badge de prioridad de una solicitud: [clases, etiqueta]. */
function habbit_sol_prioridad(string $prioridad): array
{
    return match ($prioridad) {
        'urgente' => ['bg-red-100 text-red-700', 'Urgente'],
        'media'   => ['bg-yellow-100 text-yellow-700', 'Media'],
        default   => ['bg-green-100 text-green-700', 'Baja'],
    };
}

/**
 * Comentarios de una solicitud para el panel de detalle.
 * $interno = null → todos · 0 → la conversación con quien radicó · 1 → notas internas
 * (estas llevan además el rol de quien escribió).
 */
function habbit_sol_comentarios(array $comentarios, ?int $interno = null): array
{
    if ($interno !== null) {
        $comentarios = array_values(array_filter($comentarios, fn($c) => (int) $c['interno'] === $interno));
    }
    return array_map(fn($c) => [
        'nombre'     => $c['nombre'] . ' ' . $c['apellido'],
    ] + ($interno === 1 ? ['rol' => ucfirst($c['autor_rol'])] : []) + [
        'comentario' => $c['comentario'],
        'fecha'      => date('d/m/Y H:i', strtotime($c['creado_en'])),
    ], $comentarios);
}

/** Documentos de una solicitud para el panel. $borrar decide, por documento, si se puede eliminar. */
function habbit_sol_documentos(array $documentos, callable $borrar): array
{
    return array_map(fn($d) => [
        'id'     => (int) $d['id'],
        'nombre' => htmlspecialchars($d['nombre_original'], ENT_QUOTES),
        'ext'    => $d['extension'],
        'peso'   => habbit_peso_archivo((int) $d['tamano']),
        'autor'  => htmlspecialchars($d['nombre'] . ' ' . $d['apellido'] . ' · ' . ucfirst($d['rol'])),
        'fecha'  => date('d/m/Y H:i', strtotime($d['creado_en'])),
        'borrar' => $borrar($d),
    ], $documentos);
}

/** Datos comunes de una solicitud para el panel de detalle (cada vista agrega los suyos). */
/**
 * Antecedentes de quien radicó una solicitud, para el recuadro «Datos del solicitante» del
 * detalle: cuántas solicitudes ha radicado en total (archivadas incluidas, y contando la que
 * se está viendo) y cuántos llamados de atención tiene (vigentes y en total).
 *
 * La primera llamada carga los conteos de todos los usuarios con dos consultas agrupadas y
 * los deja en memoria: el listado llama a esta función una vez por fila.
 */
function habbit_sol_antecedentes(int $usuarioId): array
{
    static $solicitudes = null, $llamados = null;
    if ($solicitudes === null) {
        $solicitudes = $llamados = [];
        try {
            require_once ROOT_DIR . '/config/database.php';
            $db = Database::getConnection();
            $solicitudes = $db->query("SELECT creado_por, COUNT(*) FROM tickets GROUP BY creado_por")
                              ->fetchAll(PDO::FETCH_KEY_PAIR);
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
        'solicitudes'      => (int) ($solicitudes[$usuarioId] ?? 0),
        'llamados'         => $vigentes,
        'llamados_total'   => $total,
    ];
}

function habbit_sol_datos(array $t): array
{
    $antecedentes = habbit_sol_antecedentes((int) ($t['creado_por'] ?? 0));
    return [
        'id'          => $t['id'],
        'titulo'      => $t['titulo'],
        'descripcion' => $t['descripcion'],
        'estado'      => $t['estado'],
        'prioridad'   => $t['prioridad'],
        'categoria'   => $t['categoria'],
        'evidencia'   => $t['evidencia_url'] ?? '',
        'creador'     => $t['creador_nombre'] . ' ' . $t['creador_apellido'],
        // Antecedentes del solicitante (ver habbit_sol_antecedentes). Los llamados de atención
        // solo existen para titulares: con otro rol el panel no pinta esa casilla.
        'creador_rol'            => $t['creador_rol'] ?? '',
        'creador_solicitudes'    => $antecedentes['solicitudes'],
        'creador_llamados'       => $antecedentes['llamados'],
        'creador_llamados_total' => $antecedentes['llamados_total'],
        // Apartamento señalado como posible implicado (lo pone el celador o el titular; opcional).
        'implicado'   => trim((string)($t['implicado_torre'] ?? '')
                       . (!empty($t['implicado_apto']) ? ' - Apto ' . $t['implicado_apto'] : '')),
        // Su id, para dejarlo elegido cuando el staff abre el formulario de edición (0 = ninguno).
        'implicado_id' => (int) ($t['apartamento_id'] ?? 0),
        'creado_en'   => $t['creado_en'],
    ];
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
 * Cierra la sesión sin perder los avisos de $_SESSION['success'] / ['error']. Las vistas que
 * tardan (cartera, estado de cuenta) cierran la sesión al empezar para no tener bloqueadas
 * las demás pestañas del usuario.
 *
 * _alert.php borra el aviso al pintarlo, pero con la sesión ya cerrada ese borrado no se
 * guardaba y el mismo aviso volvía a salir en la página siguiente. Aquí se sacan de la
 * sesión antes de cerrarla y se dejan solo en memoria, que es de donde los lee _alert.php.
 */
function habbit_cerrar_sesion_con_avisos(): void
{
    $avisos = array_intersect_key($_SESSION, ['success' => 1, 'error' => 1]);
    unset($_SESSION['success'], $_SESSION['error']);
    session_write_close();
    $_SESSION = $avisos + $_SESSION;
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
 * Envía el correo de «factura nueva» (o de multa) de las facturas que lo tienen pendiente
 * (facturas.notif_factura_enviada = 0) y marca cada una al salir su correo.
 *
 * Con $ids: las de un cobro recién creado (FacturaController::crearCobro(), ya respondido
 * el navegador). Sin $ids: las que quedaron pendientes de corridas anteriores, desde
 * cron/diario.php. Devuelve cuántos correos salieron.
 */
function habbit_notif_facturas_nuevas(FacturaModel $fm, ?array $ids = null): int
{
    // 30 min de margen para el cron: no pisar el envío inmediato de un cobro en curso.
    $facturas = $fm->getFacturasSinNotificar($ids, 30);
    if (empty($facturas)) return 0;

    require_once ROOT_DIR . '/services/EmailService.php';

    try {
        $correos = [];
        foreach ($facturas as $f) {
            if (empty($f['email'])) {
                // Sin correo no hay nada que enviar; se marca para no reintentarlo cada día.
                $fm->marcarFacturaNotificada((int) $f['id']);
                continue;
            }
            // Mismo cálculo que se aplicará al pagar, para que monto y fecha coincidan.
            $descuento = $fm->getDescuentoPuntual($f);
            $datosDesc = [
                'descuento_monto' => $descuento['monto'] ?? 0,
                'descuento_hasta' => $descuento ? date('Y-m-d H:i', $descuento['hasta']) : '',
            ];
            if ($f['concepto_tipo'] === 'multa') {
                $html   = EmailService::renderPlantilla('factura_multa', [
                    'residente_nombre'    => $f['residente_nombre'],
                    'apartamento_torre'   => $f['torre_nombre'],
                    'apartamento_numero'  => $f['apto_num'],
                    'descripcion_multa'   => $f['concepto'],
                    'articulo_reglamento' => '',
                    'fecha_infraccion'    => date('Y-m-d', strtotime($f['creado_en'])),
                    'monto'               => (float) $f['monto_base'],
                    'total'               => (float) $f['monto_base'] + (float) $f['cargo_gestion'],
                    'fecha_limite'        => $f['fecha_limite'],
                    'base_url'            => BASE_URL,
                    'tiene_adjunto'       => false,
                ] + $datosDesc);
                $asunto = 'Notificación de multa – Habbit';
            } else {
                $html   = EmailService::renderPlantilla('factura_administracion', [
                    'residente_nombre'   => $f['residente_nombre'],
                    'concepto_nombre'    => $f['concepto'],
                    'apartamento_torre'  => $f['torre_nombre'],
                    'apartamento_numero' => $f['apto_num'],
                    'periodo'            => $f['periodo'],
                    'monto_base'         => (float) $f['monto_base'],
                    'cargo_gestion'      => (float) $f['cargo_gestion'],
                    'cargo_mora'         => 0,
                    'total'              => (float) $f['monto_base'] + (float) $f['cargo_gestion'],
                    'fecha_limite'       => $f['fecha_limite'],
                    'base_url'           => BASE_URL,
                ] + $datosDesc);
                $asunto = 'Nueva factura: ' . $f['concepto'] . ' – Habbit';
            }
            // La clave es el id de la factura: es lo que recibe el callback de abajo
            $correos[(int) $f['id']] = ['email' => $f['email'], 'asunto' => $asunto, 'html' => $html];
        }
        // Se marca factura por factura al salir su correo: si el proceso se corta, el cron
        // del día siguiente manda solo las que faltaron.
        $enviados = (new EmailService())->enviarLote(
            $correos,
            fn($facturaId) => $fm->marcarFacturaNotificada((int) $facturaId)
        );
        if ($enviados < count($correos)) {
            error_log('[Factura nueva] Se enviaron ' . $enviados . ' de ' . count($correos) . ' correos');
        }
        return $enviados;
    } catch (\Throwable $e) {
        error_log('[Factura nueva] ' . $e->getMessage());
        return 0;
    }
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
