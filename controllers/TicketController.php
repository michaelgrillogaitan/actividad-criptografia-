<?php
require_once __DIR__ . '/../models/TicketModel.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../services/EmailService.php';

class TicketController {
    private TicketModel $tickets;

    public function __construct() {
        $this->tickets = new TicketModel();
    }

    public function crear(): void {
        Auth::requerir(['titular', 'celador']);
        $categorias = $this->tickets->getCategorias($_SESSION['usuario_rol'] ?? '');

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Auth::verificarCsrf();

            $categoriaId = (int) filter_input(INPUT_POST, 'categoria_id', FILTER_SANITIZE_NUMBER_INT);
            $categoria   = $this->tickets->getCategoriaPorId($categoriaId);

            if (!$categoria) {
                $_SESSION['error'] = 'Selecciona una categoría válida.';
                header('Location: ' . BASE_URL . 'views/celador/crear_ticket.php');
                exit;
            }

            $evidenciaUrl = $this->subirEvidencia();

            $data = [
                'creado_por'             => $_SESSION['usuario_id'],
                'categoria_id'           => $categoriaId,
                'titulo'                 => filter_input(INPUT_POST, 'titulo',      FILTER_SANITIZE_SPECIAL_CHARS),
                'descripcion'            => filter_input(INPUT_POST, 'descripcion', FILTER_SANITIZE_SPECIAL_CHARS),
                'prioridad'              => $categoria['criticidad'],
                'destino_rol'            => $categoria['destino_rol'],
                'visible_admin_exencion' => (int) $categoria['exencion_admin'],
                'evidencia_url'          => $evidenciaUrl,
            ];

            $ticketId = $this->tickets->crear($data);
            $_SESSION['success'] = 'Solicitud creada exitosamente.';

            // Email al rol responsable (administrador / contador / convivencia)
            try {
                $db = Database::getConnection();

                $rolesDestino = [$data['destino_rol']];
                if ($data['destino_rol'] === 'convivencia' && $data['visible_admin_exencion']) {
                    $rolesDestino[] = 'administrador';
                }

                $placeholders = implode(',', array_fill(0, count($rolesDestino), '?'));
                $destinatarios = $db->prepare(
                    "SELECT u.email, u.nombre FROM usuarios u
                     JOIN roles r ON r.id = u.rol_id AND r.nombre IN ($placeholders)
                     WHERE u.activo = 1 AND u.email IS NOT NULL AND u.email != ''"
                );
                $destinatarios->execute($rolesDestino);
                $destinatarios = $destinatarios->fetchAll(PDO::FETCH_ASSOC);

                $mailer = new EmailService();

                foreach ($destinatarios as $dest) {
                    $html = EmailService::renderPlantilla('ticket_nueva_solicitud', [
                        'admin_nombre'   => $dest['nombre'],
                        'creador_nombre' => $_SESSION['usuario_nombre'],
                        'creador_rol'    => ucfirst($_SESSION['usuario_rol'] ?? ''),
                        'ticket_id'      => $ticketId,
                        'titulo'         => $data['titulo'],
                        'descripcion'    => $data['descripcion'],
                        'categoria'      => $categoria['nombre'],
                        'prioridad'      => $data['prioridad'],
                        'fecha_creacion' => date('Y-m-d H:i:s'),
                        'base_url'       => BASE_URL,
                    ]);
                    $mailer->enviar($dest['email'], 'Nueva solicitud #' . $ticketId . ' – Habbit', $html);
                }

                // Email de confirmación al creador (titular o celador) — sin prioridad, el creador no la ve
                $stmtCreador = $db->prepare("SELECT email FROM usuarios WHERE id = ?");
                $stmtCreador->execute([$data['creado_por']]);
                $emailCreador = $stmtCreador->fetchColumn();
                if ($emailCreador) {
                    $html = EmailService::renderPlantilla('ticket_confirmacion', [
                        'residente_nombre' => $_SESSION['usuario_nombre'],
                        'ticket_id'        => $ticketId,
                        'titulo'           => $data['titulo'],
                        'descripcion'      => $data['descripcion'],
                        'categoria'        => $categoria['nombre'],
                        'fecha_creacion'   => date('Y-m-d H:i:s'),
                        'base_url'         => BASE_URL,
                    ]);
                    $mailer->enviar($emailCreador, 'Solicitud #' . $ticketId . ' radicada – Habbit', $html);
                }
            } catch (\Throwable) {}

            $destino = ($_SESSION['usuario_rol'] === 'titular')
                ? BASE_URL . 'views/titular/mis_tickets.php'
                : BASE_URL . 'views/celador/mis_tickets.php';
            header('Location: ' . $destino);
            exit;
        }

        include_once __DIR__ . '/../views/celador/crear_ticket.php';
    }

    public function lista(): void {
        Auth::requerir('administrador');
        $filtros = [
            'estado'      => filter_input(INPUT_GET, 'estado',      FILTER_SANITIZE_SPECIAL_CHARS),
            'prioridad'   => filter_input(INPUT_GET, 'prioridad',   FILTER_SANITIZE_SPECIAL_CHARS),
            'rol_creador' => filter_input(INPUT_GET, 'rol_creador', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'titular',
        ];
        $tickets = $this->tickets->getParaAdministrador($filtros);
        include_once __DIR__ . '/../views/administrador/tickets.php';
    }

    public function listaContador(): void {
        Auth::requerir('contador');
        $filtros = [
            'estado'    => filter_input(INPUT_GET, 'estado',    FILTER_SANITIZE_SPECIAL_CHARS),
            'prioridad' => filter_input(INPUT_GET, 'prioridad', FILTER_SANITIZE_SPECIAL_CHARS),
        ];
        $tickets = $this->tickets->getParaContador($filtros);
        include_once __DIR__ . '/../views/contador/tickets.php';
    }

    public function listaConvivencia(): void {
        Auth::requerir('convivencia');
        $filtros = [
            'estado'   => filter_input(INPUT_GET, 'estado',   FILTER_SANITIZE_SPECIAL_CHARS),
            'prioridad'=> filter_input(INPUT_GET, 'prioridad', FILTER_SANITIZE_SPECIAL_CHARS),
        ];
        $tickets = $this->tickets->getParaConvivencia($filtros);
        include_once __DIR__ . '/../views/convivencia/tickets.php';
    }

    /**
     * Determina si un rol de staff puede cambiar el estado / gestionar un ticket dado su enrutamiento actual.
     */
    private function puedeGestionar(array $ticket, string $rol): bool {
        return match ($rol) {
            'administrador' => $ticket['destino_rol'] === 'administrador' || (int) $ticket['escalado_admin'] === 1,
            'contador'      => $ticket['destino_rol'] === 'contador',
            'convivencia'   => $ticket['destino_rol'] === 'convivencia' && (int) $ticket['escalado_admin'] === 0,
            default         => false,
        };
    }

    public function actualizarEstado(): void {
        Auth::requerir(['administrador', 'convivencia', 'contador']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $ticketId = (int) filter_input(INPUT_POST, 'ticket_id', FILTER_SANITIZE_NUMBER_INT);
        $estado   = filter_input(INPUT_POST, 'estado', FILTER_SANITIZE_SPECIAL_CHARS);
        $rol      = $_SESSION['usuario_rol'];

        $ticket = $this->tickets->getConPropietario($ticketId);

        // Los tickets enrutados a Convivencia (incluso ya escalados a Admin) usan su propio
        // ciclo de vida de estados; el resto sigue con Abierto/En proceso/Cerrado.
        $estados = ($ticket && $ticket['destino_rol'] === 'convivencia')
            ? habbit_estados_convivencia()
            : ['abierto', 'en_proceso', 'cerrado'];

        if ($ticket && in_array($estado, $estados, true) && $this->puedeGestionar($ticket, $rol)) {
            $this->tickets->cambiarEstado($ticketId, $estado, $_SESSION['usuario_id']);
        } else {
            $_SESSION['error'] = 'No tienes permiso para cambiar el estado de esta solicitud.';
        }

        $destino = match ($rol) {
            'convivencia' => BASE_URL . 'views/convivencia/tickets.php',
            'contador'    => BASE_URL . 'views/contador/tickets.php',
            default       => BASE_URL . 'views/administrador/tickets.php',
        };
        header('Location: ' . $destino);
        exit;
    }

    public function agregarCategoriaTicket(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $nombre = trim(filter_input(INPUT_POST, 'nombre_categoria', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $rol    = filter_input(INPUT_POST, 'rol_categoria', FILTER_SANITIZE_SPECIAL_CHARS);

        if (!$nombre || !in_array($rol, ['titular', 'celador'], true)) {
            $_SESSION['error'] = 'Datos inválidos para la nueva categoría.';
            header('Location: ' . BASE_URL . 'views/administrador/tickets.php');
            exit;
        }

        $this->tickets->agregarCategoria($nombre, $rol);
        $_SESSION['success'] = 'Categoría "' . htmlspecialchars($nombre) . '" agregada.';
        header('Location: ' . BASE_URL . 'views/administrador/tickets.php?rol_creador=' . $rol);
        exit;
    }

    public function escalarAdmin(): void {
        Auth::requerir('convivencia');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $ticketId = (int) filter_input(INPUT_POST, 'ticket_id', FILTER_SANITIZE_NUMBER_INT);
        if ($ticketId) {
            $this->tickets->escalarAAdmin($ticketId);
            $_SESSION['success'] = 'La solicitud fue reenviada al Administrador.';

            try {
                $ticket = $this->tickets->getConPropietario($ticketId);
                if ($ticket) {
                    $db     = Database::getConnection();
                    $admins = $db->query(
                        "SELECT u.email, u.nombre FROM usuarios u
                         JOIN roles r ON r.id = u.rol_id AND r.nombre = 'administrador'
                         WHERE u.activo = 1 AND u.email IS NOT NULL AND u.email != ''"
                    )->fetchAll(PDO::FETCH_ASSOC);

                    $mailer = new EmailService();
                    foreach ($admins as $admin) {
                        $html = EmailService::renderPlantilla('ticket_nueva_solicitud', [
                            'admin_nombre'   => $admin['nombre'],
                            'creador_nombre' => $ticket['owner_nombre'] . ' ' . $ticket['owner_apellido'],
                            'creador_rol'    => 'Convivencia (reenviado)',
                            'ticket_id'      => $ticket['id'],
                            'titulo'         => $ticket['titulo'],
                            'descripcion'    => $ticket['descripcion'],
                            'categoria'      => $ticket['categoria_nombre'],
                            'prioridad'      => $ticket['prioridad'],
                            'fecha_creacion' => date('Y-m-d H:i:s'),
                            'base_url'       => BASE_URL,
                        ]);
                        $mailer->enviar($admin['email'], 'Caso escalado #' . $ticket['id'] . ' – Habbit', $html);
                    }
                }
            } catch (\Throwable) {}
        }
        header('Location: ' . BASE_URL . 'views/convivencia/tickets.php');
        exit;
    }

    public function responder(): void {
        Auth::requerir(['administrador', 'convivencia', 'contador', 'titular', 'celador']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $ticketId   = (int) filter_input(INPUT_POST, 'ticket_id',  FILTER_SANITIZE_NUMBER_INT);
        $comentario = trim(filter_input(INPUT_POST, 'comentario',  FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $rol        = $_SESSION['usuario_rol'];

        if (in_array($rol, ['titular', 'celador'], true)
            && !$this->tickets->perteneceAUsuario($ticketId, $_SESSION['usuario_id'])) {
            $destinoCreador = $rol === 'titular'
                ? BASE_URL . 'views/titular/mis_tickets.php'
                : BASE_URL . 'views/celador/mis_tickets.php';
            header('Location: ' . $destinoCreador);
            exit;
        }

        if (in_array($rol, ['administrador', 'contador', 'convivencia'], true)) {
            $ticket = $this->tickets->getConPropietario($ticketId);
            $esExencionSoloLectura = $rol === 'administrador' && $ticket && (int) $ticket['visible_admin_exencion'] === 1;
            if (!$ticket || (!$this->puedeGestionar($ticket, $rol) && !$esExencionSoloLectura)) {
                $_SESSION['error'] = 'No tienes permiso para responder esta solicitud.';
                $destinoSinPermiso = match ($rol) {
                    'convivencia' => BASE_URL . 'views/convivencia/tickets.php',
                    'contador'    => BASE_URL . 'views/contador/tickets.php',
                    default       => BASE_URL . 'views/administrador/tickets.php',
                };
                header('Location: ' . $destinoSinPermiso);
                exit;
            }
        }

        if ($ticketId && $comentario !== '') {
            $this->tickets->agregarComentario($ticketId, $_SESSION['usuario_id'], $comentario);
            $_SESSION['success'] = 'Respuesta enviada.';

            // Email al creador solo cuando responde un rol de staff, no cuando comenta el propio creador
            if (!in_array($rol, ['titular', 'celador'], true)) {
                try {
                    $ticket = $this->tickets->getConPropietario($ticketId);
                    if ($ticket && !empty($ticket['owner_email'])) {
                        $mailer = new EmailService();
                        $html   = EmailService::renderPlantilla('ticket_respuesta', [
                            'residente_nombre' => $ticket['owner_nombre'],
                            'ticket_id'        => $ticket['id'],
                            'titulo_ticket'    => $ticket['titulo'],
                            'respuesta_admin'  => $comentario,
                            'estado_nuevo'     => $ticket['estado'],
                            'admin_nombre'     => $_SESSION['usuario_nombre'],
                            'fecha_respuesta'  => date('Y-m-d H:i:s'),
                            'base_url'         => BASE_URL,
                        ]);
                        $mailer->enviar(
                            $ticket['owner_email'],
                            'Respuesta a tu solicitud #' . $ticket['id'] . ' – Habbit',
                            $html
                        );
                    }
                } catch (\Throwable) {}
            }
        }

        $destino = match ($rol) {
            'titular'     => BASE_URL . 'views/titular/mis_tickets.php',
            'celador'     => BASE_URL . 'views/celador/mis_tickets.php',
            'convivencia' => BASE_URL . 'views/convivencia/tickets.php',
            'contador'    => BASE_URL . 'views/contador/tickets.php',
            default       => BASE_URL . 'views/administrador/tickets.php',
        };
        header('Location: ' . $destino);
        exit;
    }

    private function subirEvidencia(): ?string {
        if (!isset($_FILES['evidencia']) || $_FILES['evidencia']['error'] !== UPLOAD_ERR_OK) {
            return null;
        }
        $file = $_FILES['evidencia'];

        if ($file['size'] > 5 * 1024 * 1024) {
            return null;
        }

        $mimePermitidos = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
        $extPermitidos  = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        $ext            = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, $extPermitidos, true)) {
            return null;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($file['tmp_name']);

        if (!in_array($mime, $mimePermitidos, true)) {
            return null;
        }

        $nombre = uniqid('ev_', true) . '.' . $ext;
        $dest   = UPLOAD_DIR . $nombre;
        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            return null;
        }
        return 'uploads/' . $nombre;
    }
}
