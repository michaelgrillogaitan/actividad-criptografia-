<?php
require_once __DIR__ . '/../models/LlamadoAtencionModel.php';
require_once __DIR__ . '/../models/AuditoriaModel.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../services/EmailService.php';

class LlamadoController {
    private LlamadoAtencionModel $llamados;
    private AuditoriaModel       $auditoria;

    private const DESTINO = 'views/administrador/llamados.php';

    // Soportes que se pueden adjuntar al emitir un llamado, con los MIME que libmagic
    // suele devolver para cada extensión (mismo criterio que TicketController::DOC_MIMES:
    // .docx es un zip y .doc un contenedor OLE, por eso aparecen los genéricos).
    private const DOC_MIMES = [
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword', 'application/vnd.ms-office',
                   'application/x-ole-storage', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                   'application/zip', 'application/octet-stream'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
    ];

    private const DOC_TIPOS = [
        'pdf'  => 'application/pdf',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
    ];

    private const MAX_DOCUMENTOS = 5;
    private const MAX_BYTES      = 10 * 1024 * 1024;

    public function __construct() {
        $this->llamados  = new LlamadoAtencionModel();
        $this->auditoria = new AuditoriaModel();
    }

    // El celador NO puede emitir llamados: solo administrador y convivencia.
    // Sí conserva poder retirarlos (ver retirar()).
    public function crear(): void {
        Auth::requerir(['administrador', 'convivencia']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $usuarioId   = (int) filter_input(INPUT_POST, 'usuario_id', FILTER_SANITIZE_NUMBER_INT);
        $motivo      = trim(filter_input(INPUT_POST, 'motivo',      FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $descripcion = trim(filter_input(INPUT_POST, 'descripcion', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');

        if (!$usuarioId || $motivo === '' || $descripcion === '') {
            $_SESSION['error'] = 'Completa el titular, el motivo y la descripción del llamado.';
            $this->volver();
        }

        if (!$this->llamados->esTitular($usuarioId)) {
            $_SESSION['error'] = 'Solo se pueden emitir llamados de atención a titulares activos.';
            $this->volver();
        }

        // Los adjuntos se validan todos ANTES de crear el llamado: si uno no sirve,
        // se rechaza el envío completo en vez de dejar un llamado a medias.
        $archivos = $this->archivosRecibidos();
        if (is_string($archivos)) {
            $_SESSION['error'] = $archivos;
            $this->volver();
        }

        $llamadoId = $this->llamados->crear([
            'usuario_id'  => $usuarioId,
            'creado_por'  => $_SESSION['usuario_id'],
            'motivo'      => $motivo,
            'descripcion' => $descripcion,
        ]);

        $this->auditoria->registrar(
            $_SESSION['usuario_id'],
            'crear_llamado_atencion',
            'llamados_atencion',
            $llamadoId,
            null,
            null,
            ['usuario_id' => $usuarioId, 'motivo' => $motivo]
        );

        $fallidos = $this->guardarDocumentos($llamadoId, $archivos);

        try {
            $llamado = $this->llamados->getById($llamadoId);
            if ($llamado && !empty($llamado['titular_email'])) {
                $mailer = new EmailService();
                $html   = EmailService::renderPlantilla('llamado_atencion', [
                    'residente_nombre' => $llamado['titular_nombre'] . ' ' . $llamado['titular_apellido'],
                    'motivo'           => $motivo,
                    'descripcion'      => $descripcion,
                    'emisor_nombre'    => $_SESSION['usuario_nombre'],
                    'emisor_rol'       => ucfirst($_SESSION['usuario_rol'] ?? ''),
                    'fecha'            => date('Y-m-d'),
                    'base_url'         => BASE_URL,
                ]);
                $mailer->enviar($llamado['titular_email'], 'Llamado de atención – Habbit', $html);
            }
        } catch (\Throwable $e) {
            error_log('[Llamado atención] ' . $e->getMessage());
        }

        $_SESSION['success'] = 'Llamado de atención emitido y notificado al titular.'
            . ($archivos ? ' Documentos adjuntos: ' . (count($archivos) - $fallidos) . '.' : '');
        if ($fallidos) {
            $_SESSION['error'] = "No se pudo guardar $fallidos de los documentos adjuntos.";
        }
        $this->volver();
    }

    // Al celador se le quitó el acceso completo al módulo: ni emite ni retira.
    public function retirar(): void {
        Auth::requerir(['administrador', 'convivencia']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $id      = (int) filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT);
        $llamado = $id ? $this->llamados->getById($id) : null;

        if (!$llamado || (int) $llamado['activo'] !== 1) {
            $_SESSION['error'] = 'Ese llamado de atención ya no está vigente.';
            $this->volver();
        }

        // Cualquiera de los roles autorizados puede retirarlo, no solo quien lo emitió
        $this->llamados->retirar($id, (int) $_SESSION['usuario_id']);

        $this->auditoria->registrar(
            $_SESSION['usuario_id'],
            'retirar_llamado_atencion',
            'llamados_atencion',
            $id,
            null,
            null,
            ['usuario_id' => (int) $llamado['usuario_id'], 'motivo' => $llamado['motivo']]
        );

        $_SESSION['success'] = 'Llamado de atención retirado.';
        $this->volver();
    }

    // Descarga de un adjunto: lo alcanza el staff del módulo y el titular al que va
    // dirigido el llamado. La carpeta está bloqueada por .htaccess, así que esta es la
    // única vía para leer el archivo.
    public function descargar(): void {
        Auth::requerir(['administrador', 'convivencia', 'titular']);

        $id  = (int) filter_input(INPUT_GET, 'id', FILTER_SANITIZE_NUMBER_INT);
        $doc = $id ? $this->llamados->getDocumento($id) : null;

        $esStaff = Auth::rolActual() !== 'titular';
        if (!$doc || (!$esStaff && (int) $doc['titular_id'] !== (int) $_SESSION['usuario_id'])) {
            header('HTTP/1.1 403 Forbidden');
            exit('No tienes acceso a este documento.');
        }

        $ruta = $this->dirDocumentos() . basename($doc['archivo']);
        if (!is_file($ruta)) {
            header('HTTP/1.1 404 Not Found');
            exit('El documento ya no está disponible.');
        }

        while (ob_get_level() > 0) { ob_end_clean(); }
        header('Content-Type: ' . (self::DOC_TIPOS[$doc['extension']] ?? 'application/octet-stream'));
        header('Content-Length: ' . filesize($ruta));
        header('Content-Disposition: inline; filename="' . str_replace('"', '', $doc['nombre_original']) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($ruta);
        exit;
    }

    private function dirDocumentos(): string {
        return UPLOAD_DIR . 'documentos/';
    }

    // Devuelve la lista de archivos válidos de documentos[] o un mensaje de error.
    // documentos[] es un arreglo: sin archivos elegidos, el navegador manda una sola
    // entrada con UPLOAD_ERR_NO_FILE, que se descarta.
    private function archivosRecibidos(): array|string {
        $f = $_FILES['documentos'] ?? null;
        if (!$f || !is_array($f['name'])) { return []; }

        $validos = [];
        foreach ($f['name'] as $i => $nombre) {
            $error = $f['error'][$i];
            if ($error === UPLOAD_ERR_NO_FILE) { continue; }
            if ($error !== UPLOAD_ERR_OK || $f['size'][$i] > self::MAX_BYTES) {
                return "«{$nombre}» supera el límite de 10 MB o no se recibió completo.";
            }

            $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
            if (!isset(self::DOC_MIMES[$ext])) {
                return "«{$nombre}» no es un formato permitido (PDF, Word, JPG o PNG).";
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name'][$i]);
            if (!in_array($mime, self::DOC_MIMES[$ext], true)) {
                return "El contenido de «{$nombre}» no corresponde a un archivo {$ext} válido.";
            }

            $validos[] = [
                'nombre' => mb_substr(basename($nombre), 0, 255),
                'tmp'    => $f['tmp_name'][$i],
                'ext'    => $ext,
                'tamano' => (int) $f['size'][$i],
            ];
        }

        if (count($validos) > self::MAX_DOCUMENTOS) {
            return 'Puedes adjuntar como máximo ' . self::MAX_DOCUMENTOS . ' documentos por llamado.';
        }
        return $validos;
    }

    // Mueve los archivos ya validados y los registra. Devuelve cuántos fallaron.
    private function guardarDocumentos(int $llamadoId, array $archivos): int {
        if (!$archivos) { return 0; }

        $dir = $this->dirDocumentos();
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return count($archivos);
        }
        $this->protegerDirectorio($dir);

        $fallidos = 0;
        foreach ($archivos as $a) {
            $nombreArchivo = uniqid('lla_', true) . '.' . $a['ext'];
            if (!move_uploaded_file($a['tmp'], $dir . $nombreArchivo)) {
                $fallidos++;
                continue;
            }
            $this->llamados->agregarDocumento([
                'llamado_id'      => $llamadoId,
                'subido_por'      => $_SESSION['usuario_id'],
                'nombre_original' => $a['nombre'],
                'archivo'         => $nombreArchivo,
                'extension'       => $a['ext'],
                'tamano'          => $a['tamano'],
            ]);
        }
        return $fallidos;
    }

    // Misma regla que TicketController::protegerDirectorio(): sin acceso directo a la carpeta
    private function protegerDirectorio(string $dir): void {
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

    private function volver(): never {
        header('Location: ' . BASE_URL . self::DESTINO);
        exit;
    }
}
