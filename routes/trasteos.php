<?php
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/TrasteoController.php';

$ctrl   = new TrasteoController();
$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? '';

match ($action) {
    'resolver'        => $ctrl->resolver(),
    'confirmar_codigo'=> $ctrl->confirmarCodigo(),
    default           => header('Location: ' . BASE_URL . 'views/celador/reservas.php'),
};
