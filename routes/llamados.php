<?php
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/LlamadoController.php';

$ctrl   = new LlamadoController();
$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS);

match ($action) {
    'crear'   => $ctrl->crear(),
    'retirar'   => $ctrl->retirar(),
    'descargar' => $ctrl->descargar(),
    default   => header('Location: ' . BASE_URL . 'views/administrador/llamados.php'),
};
