<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/BaseModel.php';
require_once __DIR__ . '/../models/ReservaModel.php';
require_once __DIR__ . '/../services/EmailService.php';

Auth::requerir(['administrador', 'titular']);

$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS);

$model = new ReservaModel();
$rol   = $_SESSION['usuario_rol'];

// ── Acciones de Espacios (solo administrador) ─────────────────────
if (in_array($action, ['crear_espacio', 'actualizar_espacio', 'toggle_espacio', 'eliminar_espacio'], true)) {
    Auth::requerir('administrador');
    Auth::verificarCsrf();

    if ($action === 'crear_espacio') {
        $nombre      = trim(filter_input(INPUT_POST, 'nombre',      FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $descripcion = trim(filter_input(INPUT_POST, 'descripcion', FILTER_DEFAULT) ?? '');
        if ($nombre !== '') {
            $model->crearEspacio($nombre, strip_tags($descripcion));
            $_SESSION['success'] = 'Espacio creado correctamente.';
        } else {
            $_SESSION['error'] = 'El nombre del espacio es obligatorio.';
        }
        header('Location: ' . BASE_URL . 'views/administrador/reservas.php');
        exit;
    }

    if ($action === 'actualizar_espacio') {
        $id          = (int) filter_input(INPUT_POST, 'id',          FILTER_SANITIZE_NUMBER_INT);
        $nombre      = trim(filter_input(INPUT_POST, 'nombre',       FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $descripcion = trim(filter_input(INPUT_POST, 'descripcion',  FILTER_DEFAULT) ?? '');
        if ($id && $nombre !== '') {
            $model->actualizarEspacio($id, $nombre, strip_tags($descripcion));
            $_SESSION['success'] = 'Espacio actualizado.';
        }
        header('Location: ' . BASE_URL . 'views/administrador/reservas.php');
        exit;
    }

    if ($action === 'toggle_espacio') {
        $id = (int) filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT);
        if ($id) $model->toggleEspacio($id);
        header('Location: ' . BASE_URL . 'views/administrador/reservas.php');
        exit;
    }

    if ($action === 'eliminar_espacio') {
        $id = (int) filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT);
        if ($id) {
            if (!$model->eliminarEspacio($id)) {
                $_SESSION['error'] = 'No se puede eliminar: el espacio tiene reservas activas.';
            } else {
                $_SESSION['success'] = 'Espacio eliminado.';
            }
        }
        header('Location: ' . BASE_URL . 'views/administrador/reservas.php');
        exit;
    }
}

// ── Crear reserva (titular) ────────────────────────────────────────
if ($action === 'crear_reserva') {
    Auth::requerir('titular');
    Auth::verificarCsrf();

    $espacioId  = (int)    filter_input(INPUT_POST, 'espacio_id',  FILTER_SANITIZE_NUMBER_INT);
    $fecha      =          filter_input(INPUT_POST, 'fecha',       FILTER_SANITIZE_SPECIAL_CHARS);
    $horaInicio =          filter_input(INPUT_POST, 'hora_inicio', FILTER_SANITIZE_SPECIAL_CHARS);
    $horaFin    =          filter_input(INPUT_POST, 'hora_fin',    FILTER_SANITIZE_SPECIAL_CHARS);
    $usuarioId  = (int)    $_SESSION['usuario_id'];

    if (!$espacioId || !$fecha || !$horaInicio || !$horaFin) {
        $_SESSION['error'] = 'Todos los campos son obligatorios.';
        header('Location: ' . BASE_URL . 'views/titular/reservas.php');
        exit;
    }

    if ($horaFin <= $horaInicio) {
        $_SESSION['error'] = 'La hora de fin debe ser posterior a la hora de inicio.';
        header('Location: ' . BASE_URL . 'views/titular/reservas.php');
        exit;
    }

    if ($fecha < date('Y-m-d')) {
        $_SESSION['error'] = 'No puedes reservar en una fecha pasada.';
        header('Location: ' . BASE_URL . 'views/titular/reservas.php');
        exit;
    }

    if ($model->hayConflicto($espacioId, $fecha, $horaInicio, $horaFin)) {
        $_SESSION['error'] = 'Ese espacio ya está reservado en el horario seleccionado.';
        header('Location: ' . BASE_URL . 'views/titular/reservas.php');
        exit;
    }

    $model->crearReserva($espacioId, $usuarioId, $fecha, $horaInicio, $horaFin);

    // Email de confirmación al titular
    try {
        $db = Database::getConnection();
        $espNombre  = $db->prepare("SELECT nombre FROM espacios_reserva WHERE id = ?");
        $espNombre->execute([$espacioId]);
        $espNombre  = (string) $espNombre->fetchColumn();

        $mailer = new EmailService();
        $html   = EmailService::renderPlantilla('reserva_confirmacion', [
            'residente_nombre' => $_SESSION['usuario_nombre'],
            'espacio'          => $espNombre,
            'fecha'            => $fecha,
            'hora_inicio'      => $horaInicio,
            'hora_fin'         => $horaFin,
            'base_url'         => BASE_URL,
        ]);
        $emailUsuario = $db->prepare("SELECT email FROM usuarios WHERE id = ?");
        $emailUsuario->execute([$usuarioId]);
        $emailUsuario = (string) $emailUsuario->fetchColumn();
        if ($emailUsuario) {
            $mailer->enviar($emailUsuario, 'Reserva confirmada – Habbit', $html);
        }
    } catch (\Throwable) {}

    $_SESSION['success'] = '¡Reserva realizada con éxito!';
    header('Location: ' . BASE_URL . 'views/titular/reservas.php');
    exit;
}

// ── Cancelar reserva (admin o titular) ────────────────────────────
if ($action === 'cancelar_reserva') {
    Auth::verificarCsrf();
    $id = (int) filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT);
    if ($id) {
        // Obtener datos antes de cancelar para el email
        $reserva = $model->getById($id);
        $model->cancelarReserva($id);

        // Email de cancelación al titular
        if ($reserva && !empty($reserva['residente_email'])) {
            try {
                $mailer = new EmailService();
                $html   = EmailService::renderPlantilla('reserva_cancelacion', [
                    'residente_nombre' => $reserva['residente_nombre'] . ' ' . $reserva['residente_apellido'],
                    'espacio'          => $reserva['espacio'],
                    'fecha'            => $reserva['fecha_reserva'],
                    'hora_inicio'      => $reserva['hora_inicio'],
                    'hora_fin'         => $reserva['hora_fin'],
                    'base_url'         => BASE_URL,
                ]);
                $mailer->enviar($reserva['residente_email'], 'Reserva cancelada – Habbit', $html);
            } catch (\Throwable) {}
        }

        $_SESSION['success'] = 'Reserva cancelada.';
    }
    $destino = $rol === 'administrador'
        ? 'views/administrador/reservas.php'
        : 'views/titular/reservas.php';
    header('Location: ' . BASE_URL . $destino);
    exit;
}

// Fallback
$destino = $rol === 'administrador'
    ? 'views/administrador/reservas.php'
    : 'views/titular/reservas.php';
header('Location: ' . BASE_URL . $destino);
exit;
