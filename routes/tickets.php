<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/TicketController.php';

$ctrl   = new TicketController();
$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS);

match ($action) {
    'crear'                    => $ctrl->crear(),
    'actualizar_estado'        => $ctrl->actualizarEstado(),
    'lista'                    => $ctrl->lista(),
    'agregar_categoria_ticket' => $ctrl->agregarCategoriaTicket(),
    'reenviar_convivencia'     => $ctrl->reenviarConvivencia(),
    'lista_convivencia'        => $ctrl->listaConvivencia(),
    'responder'                => $ctrl->responder(),
    default                    => header('Location: ' . BASE_URL),
};
