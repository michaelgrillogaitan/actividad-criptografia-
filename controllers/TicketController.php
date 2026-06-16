<?php
require_once __DIR__ . '/../models/TicketModel.php';
require_once __DIR__ . '/../config/auth.php';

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
            $evidenciaUrl = $this->subirEvidencia();

            $data = [
                'creado_por'     => $_SESSION['usuario_id'],
                'categoria_id'   => (int) filter_input(INPUT_POST, 'categoria_id', FILTER_SANITIZE_NUMBER_INT),
                'titulo'         => filter_input(INPUT_POST, 'titulo',      FILTER_SANITIZE_SPECIAL_CHARS),
                'descripcion'    => filter_input(INPUT_POST, 'descripcion', FILTER_SANITIZE_SPECIAL_CHARS),
                'prioridad'      => filter_input(INPUT_POST, 'prioridad',   FILTER_SANITIZE_SPECIAL_CHARS),
                'evidencia_url'  => $evidenciaUrl,
            ];

            $this->tickets->crear($data);
            $_SESSION['success'] = 'Solicitud creada exitosamente.';
            header('Location: ' . BASE_URL . 'views/celador/mis_tickets.php');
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
        $tickets = $this->tickets->getTodos($filtros);
        include_once __DIR__ . '/../views/administrador/tickets.php';
    }

    public function actualizarEstado(): void {
        Auth::requerir(['administrador', 'convivencia']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $ticketId = (int) filter_input(INPUT_POST, 'ticket_id', FILTER_SANITIZE_NUMBER_INT);
        $estado   = filter_input(INPUT_POST, 'estado', FILTER_SANITIZE_SPECIAL_CHARS);
        $estados  = ['abierto', 'en_proceso', 'cerrado'];

        if (in_array($estado, $estados, true)) {
            $this->tickets->cambiarEstado($ticketId, $estado, $_SESSION['usuario_id']);
        }

        $destino = ($_SESSION['usuario_rol'] === 'convivencia')
            ? BASE_URL . 'views/convivencia/tickets.php'
            : BASE_URL . 'views/administrador/tickets.php';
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

    public function reenviarConvivencia(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $ticketId = (int) filter_input(INPUT_POST, 'ticket_id', FILTER_SANITIZE_NUMBER_INT);
        if ($ticketId) {
            $this->tickets->toggleReenvioConvivencia($ticketId);
        }
        header('Location: ' . BASE_URL . 'views/administrador/tickets.php');
        exit;
    }

    public function listaConvivencia(): void {
        Auth::requerir('convivencia');
        $filtros = [
            'estado'   => filter_input(INPUT_GET, 'estado',   FILTER_SANITIZE_SPECIAL_CHARS),
            'prioridad'=> filter_input(INPUT_GET, 'prioridad', FILTER_SANITIZE_SPECIAL_CHARS),
        ];
        $tickets = $this->tickets->getConvivencia($filtros);
        include_once __DIR__ . '/../views/convivencia/tickets.php';
    }

    public function responder(): void {
        Auth::requerir(['administrador', 'convivencia', 'titular']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $ticketId   = (int) filter_input(INPUT_POST, 'ticket_id',  FILTER_SANITIZE_NUMBER_INT);
        $comentario = trim(filter_input(INPUT_POST, 'comentario',  FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $rol        = $_SESSION['usuario_rol'];

        if ($rol === 'titular' && !$this->tickets->perteneceAUsuario($ticketId, $_SESSION['usuario_id'])) {
            header('Location: ' . BASE_URL . 'views/titular/mis_tickets.php');
            exit;
        }

        if ($ticketId && $comentario !== '') {
            $this->tickets->agregarComentario($ticketId, $_SESSION['usuario_id'], $comentario);
            $_SESSION['success'] = 'Respuesta enviada.';
        }

        if ($rol === 'titular') {
            $destino = BASE_URL . 'views/titular/mis_tickets.php';
        } elseif ($rol === 'convivencia') {
            $destino = BASE_URL . 'views/convivencia/tickets.php';
        } else {
            $destino = BASE_URL . 'views/administrador/tickets.php';
        }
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
