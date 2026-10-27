<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../models/TrasteoModel.php';
require_once __DIR__ . '/../models/TicketModel.php';
require_once __DIR__ . '/../services/EmailService.php';

/**
 * Autorización de ingreso de trasteo.
 *
 * El Administrador solo puede autorizar (se emite un código de portería que
 * recibe el titular) o no autorizar (con el motivo obligatorio, que también
 * recibe el titular). El celador valida el código en «Reservas y Autorizaciones».
 */
class TrasteoController
{
    private TrasteoModel $permisos;
    private TicketModel $tickets;

    public function __construct()
    {
        $this->permisos = new TrasteoModel();
        $this->tickets  = new TicketModel();
    }

    /** Autorizar / No autorizar desde el detalle de la solicitud (solo Admin). */
    public function resolver(): void
    {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $ticketId  = (int) filter_input(INPUT_POST, 'ticket_id', FILTER_SANITIZE_NUMBER_INT);
        $decision  = filter_input(INPUT_POST, 'decision', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
        $respuesta = trim(filter_input(INPUT_POST, 'respuesta', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $destino   = BASE_URL . 'views/administrador/tickets.php';

        $ticket = $ticketId ? $this->tickets->getConPropietario($ticketId) : false;

        if (!$ticket || (int) $ticket['categoria_id'] !== $this->tickets->getIdCategoriaTrasteo()) {
            $_SESSION['error'] = 'La solicitud no es de ingreso de trasteo.';
            header('Location: ' . $destino);
            exit;
        }
        if (habbit_estado_ticket_es_final($ticket['estado'])) {
            $_SESSION['error'] = 'Esa solicitud ya fue cerrada.';
            header('Location: ' . $destino);
            exit;
        }
        if (!in_array($decision, ['autorizar', 'denegar'], true)) {
            $_SESSION['error'] = 'Selecciona Autorizar o No autorizar.';
            header('Location: ' . $destino);
            exit;
        }
        // No autorizar exige explicarle al titular el porqué; autorizar puede
        // llevar una nota opcional para él.
        if ($decision === 'denegar' && $respuesta === '') {
            $_SESSION['error'] = 'Para no autorizar el trasteo debes explicar el motivo.';
            header('Location: ' . $destino);
            exit;
        }

        $permiso = $this->permisos->getPorTicket($ticketId);
        if (!$permiso) {
            // Las solicitudes anteriores a esta función no tienen fila propia.
            $this->permisos->crear($ticketId, (int) $ticket['creado_por']);
            $permiso = $this->permisos->getPorTicket($ticketId);
        }
        if (!$permiso || $permiso['estado'] !== 'pendiente') {
            $_SESSION['error'] = 'Esa solicitud de trasteo ya fue resuelta.';
            header('Location: ' . $destino);
            exit;
        }

        if ($decision === 'autorizar') {
            $codigo = $this->permisos->aprobar((int) $permiso['id'], (int) $_SESSION['usuario_id'], $respuesta);
            if ($codigo === '') {
                // Otro usuario la resolvió entre la lectura y la escritura.
                $_SESSION['error'] = 'Esa solicitud de trasteo ya fue resuelta.';
                header('Location: ' . $destino);
                exit;
            }

            // El código viaja al titular por dos vías: como respuesta en la
            // solicitud (la ve en «Mis Solicitudes») y por correo.
            $texto = trim(($respuesta !== '' ? $respuesta . "\n\n" : '')
                . "Solicitud de ingreso de trasteo autorizada.\n"
                . "Código de autorización: " . $codigo . "\n"
                . "Preséntalo en portería el día del trasteo.");
            $this->tickets->agregarComentario($ticketId, (int) $_SESSION['usuario_id'], $texto);
            $this->notificar($ticketId, $codigo, $respuesta, true);
            $_SESSION['success'] = 'Solicitud autorizada. Se envió el código de portería al titular.';
        } else {
            if (!$this->permisos->denegar((int) $permiso['id'], (int) $_SESSION['usuario_id'], $respuesta)) {
                $_SESSION['error'] = 'Esa solicitud de trasteo ya fue resuelta.';
                header('Location: ' . $destino);
                exit;
            }
            $this->tickets->agregarComentario(
                $ticketId,
                (int) $_SESSION['usuario_id'],
                "Solicitud denegada.\nMotivo: " . $respuesta
            );
            $this->notificar($ticketId, '', $respuesta, false);
            $_SESSION['success'] = 'Solicitud no autorizada. Se avisó al titular el motivo.';
        }

        // Se cierra pero NO se archiva: el titular tiene que seguir viéndola en
        // «Mis Solicitudes», que es donde lee la respuesta y el código.
        $this->tickets->cerrarSinArchivar($ticketId, 'tramitado', (int) $_SESSION['usuario_id']);

        header('Location: ' . $destino);
        exit;
    }

    /** Validar el código que presenta el titular en portería (celador o admin). */
    public function confirmarCodigo(): void
    {
        Auth::requerir(['celador', 'administrador']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $codigo  = strtoupper(trim(filter_input(INPUT_POST, 'codigo', FILTER_SANITIZE_SPECIAL_CHARS) ?? ''));
        $permiso = $codigo !== '' ? $this->permisos->buscarPorCodigo($codigo) : null;

        if (!$permiso) {
            $_SESSION['error'] = 'Código no válido: no existe ninguna autorización de trasteo con ese código.';
        } elseif ($permiso['estado'] === 'pendiente') {
            $_SESSION['error'] = 'Esa solicitud de trasteo aún no ha sido autorizada por la administración.';
        } elseif ($permiso['estado'] === 'denegado') {
            $_SESSION['error'] = 'Esa solicitud de trasteo fue denegada y no autoriza el ingreso.';
        } elseif (!empty($permiso['usado'])) {
            $_SESSION['error'] = 'Ese código ya fue utilizado el '
                . date('d/m/Y H:i', strtotime($permiso['verificado_en'])) . '.';
        } elseif (!$this->permisos->marcarVerificado((int) $permiso['id'], (int) $_SESSION['usuario_id'])) {
            // Otro celador lo consumió entre la lectura y la escritura.
            $_SESSION['error'] = 'Ese código ya fue utilizado.';
        } else {
            $ubicacion = ($permiso['torre'] && $permiso['apartamento'])
                ? ' (' . $permiso['torre'] . ' – ' . $permiso['apartamento'] . ')'
                : '';
            $_SESSION['success'] = 'Código válido. Ingreso de trasteo autorizado para '
                . $permiso['titular_nombre'] . ' ' . $permiso['titular_apellido'] . $ubicacion
                . ' · ' . $permiso['titulo'];
        }

        $destino = in_array($_SESSION['usuario_rol'] ?? '', ['administrador', 'ingeniero'], true)
            ? BASE_URL . 'views/administrador/reservas.php'
            : BASE_URL . 'views/celador/reservas.php';
        header('Location: ' . $destino);
        exit;
    }

    /** Correo al titular con el resultado (y el código si fue autorizado). */
    private function notificar(int $ticketId, string $codigo, string $respuesta, bool $autorizado): void
    {
        try {
            $ticket = $this->tickets->getConPropietario($ticketId);
            if (!$ticket || empty($ticket['owner_email'])) return;

            $html = EmailService::renderPlantilla('trasteo_permiso', [
                'residente_nombre' => $ticket['owner_nombre'],
                'autorizado'       => $autorizado,
                'codigo'           => $codigo,
                'respuesta'        => $respuesta,
                'base_url'         => BASE_URL,
            ]);
            (new EmailService())->enviar(
                $ticket['owner_email'],
                $autorizado
                    ? 'Solicitud de ingreso de trasteo autorizada – Habbit'
                    : 'Solicitud de ingreso de trasteo denegada – Habbit',
                $html
            );
        } catch (\Throwable $e) {
            error_log('[Trasteo] ' . $e->getMessage());
        }
    }
}
