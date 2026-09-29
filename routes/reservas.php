<?php
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/BaseModel.php';
require_once __DIR__ . '/../models/ReservaModel.php';
require_once __DIR__ . '/../models/FacturaModel.php';
require_once __DIR__ . '/../services/EmailService.php';

Auth::requerir(['administrador', 'titular', 'celador']);

$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS);

$model = new ReservaModel();
$rol   = $_SESSION['usuario_rol'];

$destinoPorRol = fn(string $rol) => match ($rol) {
    'celador' => 'views/celador/reservas.php',
    'titular' => 'views/titular/reservas.php',
    default   => 'views/administrador/reservas.php',
};

// ── Acciones de Espacios (solo administrador) ─────────────────────
if (in_array($action, ['crear_espacio', 'actualizar_espacio', 'toggle_espacio', 'eliminar_espacio'], true)) {
    Auth::requerir('administrador');
    Auth::verificarCsrf();

    if ($action === 'crear_espacio') {
        $nombre      = trim(filter_input(INPUT_POST, 'nombre',      FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $descripcion = trim(filter_input(INPUT_POST, 'descripcion', FILTER_DEFAULT) ?? '');
        $precioHora  = (float) filter_input(INPUT_POST, 'precio_hora', FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);

        if ($nombre === '') {
            $_SESSION['error'] = 'El nombre del espacio es obligatorio.';
        } elseif ($precioHora <= 0) {
            $_SESSION['error'] = 'Debes indicar el valor por hora reservada (mayor a cero).';
        } else {
            $model->crearEspacio($nombre, strip_tags($descripcion), $precioHora);
            $_SESSION['success'] = 'Espacio creado correctamente.';
        }
        header('Location: ' . BASE_URL . 'views/administrador/reservas.php');
        exit;
    }

    if ($action === 'actualizar_espacio') {
        $id          = (int) filter_input(INPUT_POST, 'id',          FILTER_SANITIZE_NUMBER_INT);
        $nombre      = trim(filter_input(INPUT_POST, 'nombre',       FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $descripcion = trim(filter_input(INPUT_POST, 'descripcion',  FILTER_DEFAULT) ?? '');
        $precioHora  = (float) filter_input(INPUT_POST, 'precio_hora', FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);

        if (!$id || $nombre === '') {
            $_SESSION['error'] = 'Datos inválidos para actualizar el espacio.';
        } elseif ($precioHora <= 0) {
            $_SESSION['error'] = 'Debes indicar el valor por hora reservada (mayor a cero).';
        } else {
            $model->actualizarEspacio($id, $nombre, strip_tags($descripcion), $precioHora);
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
                $_SESSION['error'] = 'No se puede eliminar: el espacio tiene reservas vigentes.';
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

    $espacioId  = (int) filter_input(INPUT_POST, 'espacio_id',  FILTER_SANITIZE_NUMBER_INT);
    $fecha      =       filter_input(INPUT_POST, 'fecha',       FILTER_SANITIZE_SPECIAL_CHARS);
    $horaInicio =       filter_input(INPUT_POST, 'hora_inicio', FILTER_SANITIZE_SPECIAL_CHARS);
    $horaFin    =       filter_input(INPUT_POST, 'hora_fin',    FILTER_SANITIZE_SPECIAL_CHARS);
    $usuarioId  = (int) $_SESSION['usuario_id'];

    $volver = function (string $error) {
        $_SESSION['error'] = $error;
        header('Location: ' . BASE_URL . 'views/titular/reservas.php');
        exit;
    };

    if (!$espacioId || !$fecha || !$horaInicio || !$horaFin) {
        $volver('Todos los campos son obligatorios.');
    }
    if ($horaFin <= $horaInicio) {
        $volver('La hora de fin debe ser posterior a la hora de inicio.');
    }
    if ($fecha < date('Y-m-d')) {
        $volver('No puedes reservar en una fecha pasada.');
    }

    $espacio = $model->getEspacioPorId($espacioId);
    if (!$espacio) {
        $volver('El espacio seleccionado no está disponible.');
    }
    if ((float) $espacio['precio_hora'] <= 0) {
        $volver('Ese espacio aún no tiene un valor por hora configurado. Contacta a la administración.');
    }
    if ($model->hayConflicto($espacioId, $fecha, $horaInicio, $horaFin)) {
        $volver('Ese espacio ya está reservado en el horario seleccionado.');
    }

    // El titular debe tener un apartamento vigente para poder facturarle la reserva
    $db   = Database::getConnection();
    $stmt = $db->prepare(
        "SELECT apartamento_id FROM historial_propiedad
         WHERE usuario_id = ? AND fecha_fin IS NULL LIMIT 1"
    );
    $stmt->execute([$usuarioId]);
    $apartamentoId = (int) $stmt->fetchColumn();
    if (!$apartamentoId) {
        $volver('No tienes un apartamento vigente asociado, no es posible generar el cobro de la reserva.');
    }

    $conceptoId = (int) $db->query(
        "SELECT id FROM conceptos_cobro WHERE tipo = 'reserva' AND activo = 1 LIMIT 1"
    )->fetchColumn();
    if (!$conceptoId) {
        $volver('No hay un concepto de cobro para reservas configurado. Contacta a la administración.');
    }

    $horas       = (strtotime($horaFin) - strtotime($horaInicio)) / 3600;
    $precioTotal = round((float) $espacio['precio_hora'] * $horas, 2);

    // Código que el residente deberá mostrar en portería
    $codigo = '';
    for ($i = 0; $i < 5; $i++) {
        $codigo = strtoupper(bin2hex(random_bytes(3)));
        if (!$model->existeCodigo($codigo)) break;
    }

    $fm           = new FacturaModel();
    $cargoGestion = $fm->getParametro('cargo_gestion_sistema');

    $db->beginTransaction();
    try {
        $reservaId = $model->crearReserva($espacioId, $usuarioId, $fecha, $horaInicio, $horaFin, $precioTotal, $codigo);

        $facturaId = $fm->crear([
            'usuario_id'     => $usuarioId,
            'apartamento_id' => $apartamentoId,
            'concepto_id'    => $conceptoId,
            'periodo'        => date('Y-m-01'),
            'monto_base'     => $precioTotal,
            'cargo_gestion'  => $cargoGestion,
            'fecha_limite'   => $fecha,
        ]);

        $model->vincularFactura($reservaId, $facturaId);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        error_log('[Reserva] ' . $e->getMessage());
        $volver('No se pudo registrar la reserva. Intenta nuevamente.');
    }

    // Mismo criterio que ReservaModel::SQL_LIMITE_PAGO: 24 h desde ahora, pero nunca
    // más allá del inicio de la reserva.
    $limitePago = date('Y-m-d H:i:s', min(
        time() + ReservaModel::HORAS_LIMITE_PAGO * 3600,
        strtotime($fecha . ' ' . $horaInicio)
    ));

    // Email al titular: reserva registrada, pendiente de pago
    try {
        $emailStmt = $db->prepare("SELECT email FROM usuarios WHERE id = ?");
        $emailStmt->execute([$usuarioId]);
        $emailUsuario = (string) $emailStmt->fetchColumn();

        if ($emailUsuario) {
            $mailer = new EmailService();
            $html   = EmailService::renderPlantilla('reserva_pendiente_pago', [
                'residente_nombre' => $_SESSION['usuario_nombre'],
                'espacio'          => $espacio['nombre'],
                'fecha'            => $fecha,
                'hora_inicio'      => $horaInicio,
                'hora_fin'         => $horaFin,
                'horas'            => $horas,
                'precio_hora'      => (float) $espacio['precio_hora'],
                'precio_total'     => $precioTotal,
                'cargo_gestion'    => $cargoGestion,
                'codigo'           => $codigo,
                'limite_pago'      => $limitePago,
                'horas_limite'     => ReservaModel::HORAS_LIMITE_PAGO,
                'base_url'         => BASE_URL,
            ]);
            $mailer->enviar($emailUsuario, 'Reserva registrada – pendiente de pago – Habbit', $html);
        }
    } catch (\Throwable) {}

    $_SESSION['success'] = 'Reserva registrada. Se generó el recibo de pago: la reserva quedará'
        . ' confirmada al registrarse el pago. Tienes hasta el ' . date('d/m/Y H:i', strtotime($limitePago))
        . ' para pagarla o se cancelará automáticamente.';
    header('Location: ' . BASE_URL . 'views/titular/reservas.php');
    exit;
}

// ── Cancelar reserva (admin, o el titular dueño de la reserva) ─────
if ($action === 'cancelar_reserva') {
    Auth::requerir(['administrador', 'titular']);
    Auth::verificarCsrf();

    $id = (int) filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT);
    if ($id && ($rol === 'administrador' || $model->perteneceAUsuario($id, (int) $_SESSION['usuario_id']))) {
        $reserva = $model->getById($id);
        $model->cancelarReserva($id);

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
    } else {
        $_SESSION['error'] = 'No tienes permiso para cancelar esa reserva.';
    }

    header('Location: ' . BASE_URL . $destinoPorRol($rol));
    exit;
}

// ── Confirmar código en portería (celador o administrador) ────────
if ($action === 'confirmar_codigo') {
    Auth::requerir(['celador', 'administrador']);
    Auth::verificarCsrf();

    $codigo  = strtoupper(trim(filter_input(INPUT_POST, 'codigo', FILTER_SANITIZE_SPECIAL_CHARS) ?? ''));
    $reserva = $codigo !== '' ? $model->buscarPorCodigo($codigo) : null;

    if (!$reserva) {
        $_SESSION['error'] = 'Código no válido: no existe ninguna reserva con ese código.';
    } elseif ($reserva['estado'] === 'cancelada') {
        $_SESSION['error'] = 'Esa reserva fue cancelada y no es válida.';
    } elseif ($reserva['estado'] === 'pendiente_pago') {
        $_SESSION['error'] = 'La reserva aún no está pagada, por lo tanto no está confirmada.';
    } elseif ($reserva['fecha_reserva'] !== date('Y-m-d')) {
        $_SESSION['error'] = 'La reserva no es para hoy (es del ' . date('d/m/Y', strtotime($reserva['fecha_reserva'])) . ').';
    } elseif (!empty($reserva['codigo_verificado_en'])) {
        $_SESSION['error'] = 'Ese código ya fue verificado el ' . date('d/m/Y H:i', strtotime($reserva['codigo_verificado_en'])) . '.';
    } else {
        $model->marcarCodigoVerificado((int) $reserva['id'], (int) $_SESSION['usuario_id']);
        $ubicacion = ($reserva['torre'] && $reserva['apartamento'])
            ? ' (' . $reserva['torre'] . ' – ' . $reserva['apartamento'] . ')'
            : '';
        $_SESSION['success'] = 'Código válido. ' . $reserva['espacio'] . ' · '
            . substr($reserva['hora_inicio'], 0, 5) . ' a ' . substr($reserva['hora_fin'], 0, 5)
            . ' · ' . $reserva['residente_nombre'] . ' ' . $reserva['residente_apellido'] . $ubicacion;
    }

    header('Location: ' . BASE_URL . $destinoPorRol($rol));
    exit;
}

// Fallback
header('Location: ' . BASE_URL . $destinoPorRol($rol));
exit;
