<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../models/PermisoVehiculoModel.php';
require_once __DIR__ . '/../models/TicketModel.php';
require_once __DIR__ . '/../services/EmailService.php';

/**
 * Permiso de cambio de información de vehículo.
 *
 * El titular pide permiso adjuntando tarjeta de propiedad + SOAT; eso genera una
 * solicitud para el Administrador. Al aprobarla se emite un código de un solo uso
 * que el titular pega en su perfil para desbloquear el formulario de vehículo.
 */
class VehiculoController
{
    /** Tipos aceptados para las dos fotos. */
    private const FOTO_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
    private const FOTO_EXTS  = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
    private const FOTO_MAX   = 8 * 1024 * 1024; // 8 MB

    private PermisoVehiculoModel $permisos;
    private TicketModel $tickets;

    public function __construct()
    {
        $this->permisos = new PermisoVehiculoModel();
        $this->tickets  = new TicketModel();
    }

    // ───────────────────────────────────────────────────────────── Titular ──

    public function pedirPermiso(): void
    {
        Auth::requerir('titular');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $userId  = (int) $_SESSION['usuario_id'];
        $destino = BASE_URL . 'views/perfil.php';

        // Una sola solicitud en curso por titular.
        if ($this->permisos->getPendiente($userId)) {
            $_SESSION['error'] = 'Ya tienes una solicitud de cambio en revisión.';
            header('Location: ' . $destino);
            exit;
        }

        // Las dos fotos son obligatorias: sin una de ellas no se crea nada.
        $tarjeta = $this->subirFoto('tarjeta_propiedad');
        $soat    = $this->subirFoto('soat');
        if (!$tarjeta || !$soat) {
            // Si una subió y la otra no, se borra la huérfana.
            foreach ([$tarjeta, $soat] as $huerfano) {
                if ($huerfano) @unlink(ROOT_DIR . '/uploads/documentos/' . $huerfano);
            }
            $_SESSION['error'] = 'Debes adjuntar las dos fotos (tarjeta de propiedad y SOAT). '
                               . 'Formatos: JPG, PNG, WEBP o PDF, máx. 8 MB cada una.';
            header('Location: ' . $destino);
            exit;
        }

        $permisoId = $this->permisos->crear($userId, $tarjeta, $soat);

        // La solicitud que le llega al Admin. La categoría está sembrada con
        // activo = 0 para que no aparezca en el selector del titular.
        $catId = (int) $this->tickets->getIdCategoriaPermisoVehiculo();
        if ($catId) {
            $ticketId = $this->tickets->crear([
                'creado_por'             => $userId,
                'categoria_id'           => $catId,
                'titulo'                 => 'Autorización de cambio de información de vehículo',
                'descripcion'            => 'El titular solicita autorización para modificar la información '
                                          . 'de su vehículo. Adjunta tarjeta de propiedad y SOAT.',
                'prioridad'              => 'media',
                'destino_rol'            => 'administrador',
                'visible_admin_exencion' => 0,
            ]);
            $this->permisos->vincularTicket($permisoId, $ticketId);
        }

        $_SESSION['success'] = 'Solicitud enviada. La administración revisará tus documentos.';
        header('Location: ' . $destino);
        exit;
    }

    /**
     * El titular pega el código aprobado y se desbloquea el formulario.
     * El desbloqueo vive en la sesión; el permiso se consume al guardar.
     */
    public function desbloquear(): void
    {
        Auth::requerir('titular');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $codigo  = (string) (filter_input(INPUT_POST, 'codigo', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $permiso = $this->permisos->validarCodigo((int) $_SESSION['usuario_id'], $codigo);

        if ($permiso) {
            $_SESSION['_veh_permiso'] = (int) $permiso['id'];
            $_SESSION['success'] = 'Código válido. Ya puedes editar la información de tu vehículo.';
        } else {
            unset($_SESSION['_veh_permiso']);
            $_SESSION['error'] = 'El código no es válido o ya fue utilizado.';
        }

        header('Location: ' . BASE_URL . 'views/perfil.php');
        exit;
    }

    // ────────────────────────────────────────────────────────────── Admin ──

    /** Aprueba o deniega desde el detalle de la solicitud. */
    public function resolver(): void
    {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $ticketId  = (int) filter_input(INPUT_POST, 'ticket_id', FILTER_SANITIZE_NUMBER_INT);
        $decision  = filter_input(INPUT_POST, 'decision', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
        $respuesta = trim(filter_input(INPUT_POST, 'respuesta', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $destino   = BASE_URL . 'views/administrador/tickets.php';

        $permiso = $this->permisos->getPorTicket($ticketId);
        if (!$permiso || $permiso['estado'] !== 'pendiente' || !in_array($decision, ['aprobado', 'denegado'], true)) {
            $_SESSION['error'] = 'Esa solicitud ya fue resuelta o no es válida.';
            header('Location: ' . $destino);
            exit;
        }

        if ($decision === 'aprobado') {
            $codigo = $this->permisos->aprobar((int) $permiso['id'], (int) $_SESSION['usuario_id'], $respuesta);
            // El código viaja al titular por dos vías: como respuesta en la solicitud
            // (para que lo vea en «Mis Solicitudes») y por correo.
            $texto = trim($respuesta . "\n\nCódigo de aprobación: " . $codigo
                   . "\nPégalo en tu perfil, en «Código de aprobación», para editar tu vehículo.");
            $this->tickets->agregarComentario($ticketId, $_SESSION['usuario_id'], $texto);
            $this->notificar($ticketId, $codigo, $respuesta, true);
            $_SESSION['success'] = 'Solicitud aprobada. Se envió el código al titular.';
        } else {
            $this->permisos->denegar((int) $permiso['id'], (int) $_SESSION['usuario_id'], $respuesta);
            $this->tickets->agregarComentario(
                $ticketId, $_SESSION['usuario_id'],
                trim("Solicitud denegada.\n" . $respuesta)
            );
            $this->notificar($ticketId, '', $respuesta, false);
            $_SESSION['success'] = 'Solicitud denegada.';
        }

        // Se cierra pero NO se archiva: el titular tiene que seguir viéndola en
        // «Mis Solicitudes», que es donde lee la respuesta y el código.
        $this->tickets->cerrarSinArchivar($ticketId, 'tramitado', (int) $_SESSION['usuario_id']);

        header('Location: ' . $destino);
        exit;
    }

    // ─────────────────────────────────────────────────────────── Archivos ──

    /**
     * Sirve una de las dos fotos. Viven en uploads/documentos/, que el .htaccess
     * bloquea, así que este es el único camino: solo el admin y el propio titular.
     */
    public function verFoto(): void
    {
        Auth::requerir(['administrador', 'titular']);

        $permisoId = (int) filter_input(INPUT_GET, 'permiso_id', FILTER_SANITIZE_NUMBER_INT);
        $cual      = filter_input(INPUT_GET, 'foto', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';

        $permiso = $this->permisos->getPorId($permisoId);
        $esDueno = $permiso && (int) $permiso['usuario_id'] === (int) $_SESSION['usuario_id'];
        $esAdmin = in_array(Auth::rolActual(), ['administrador', 'ingeniero'], true);

        if (!$permiso || !in_array($cual, ['tarjeta', 'soat'], true) || (!$esAdmin && !$esDueno)) {
            http_response_code(404);
            exit('Archivo no encontrado.');
        }

        $nombre = $cual === 'tarjeta' ? $permiso['tarjeta_url'] : $permiso['soat_url'];
        $ruta   = ROOT_DIR . '/uploads/documentos/' . basename($nombre);
        if (!is_file($ruta)) {
            http_response_code(404);
            exit('Archivo no encontrado.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        header('Content-Type: ' . ($finfo->file($ruta) ?: 'application/octet-stream'));
        header('Content-Length: ' . filesize($ruta));
        header('Content-Disposition: inline; filename="' . basename($nombre) . '"');
        readfile($ruta);
        exit;
    }

    // ──────────────────────────────────────────────────────────── Privado ──

    /** Guarda una foto en uploads/documentos/ y devuelve su nombre en disco. */
    private function subirFoto(string $campo): ?string
    {
        if (!isset($_FILES[$campo]) || $_FILES[$campo]['error'] !== UPLOAD_ERR_OK) return null;
        $file = $_FILES[$campo];
        if ($file['size'] <= 0 || $file['size'] > self::FOTO_MAX) return null;

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, self::FOTO_EXTS, true)) return null;

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        if (!in_array($finfo->file($file['tmp_name']), self::FOTO_MIMES, true)) return null;

        $dir = ROOT_DIR . '/uploads/documentos/';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);

        $nombre = uniqid('veh_', true) . '.' . $ext;
        return move_uploaded_file($file['tmp_name'], $dir . $nombre) ? $nombre : null;
    }

    /** Correo al titular con el resultado (y el código si fue aprobado). */
    private function notificar(int $ticketId, string $codigo, string $respuesta, bool $aprobado): void
    {
        try {
            $ticket = $this->tickets->getConPropietario($ticketId);
            if (!$ticket || empty($ticket['owner_email'])) return;

            $html = EmailService::renderPlantilla('vehiculo_permiso', [
                'residente_nombre' => $ticket['owner_nombre'],
                'aprobado'         => $aprobado,
                'codigo'           => $codigo,
                'respuesta'        => $respuesta,
                'base_url'         => BASE_URL,
            ]);
            (new EmailService())->enviar(
                $ticket['owner_email'],
                $aprobado
                    ? 'Cambio de información de vehículo aprobado – Habbit'
                    : 'Cambio de información de vehículo denegado – Habbit',
                $html
            );
        } catch (\Throwable $e) {
            error_log('[Permiso vehículo] ' . $e->getMessage());
        }
    }
}
