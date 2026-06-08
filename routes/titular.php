<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/TitularController.php';

$ctrl   = new TitularController();
$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? '';

match ($action) {
    'agregar_residente'  => $ctrl->agregarResidente(),
    'eliminar_residente' => $ctrl->eliminarResidente(),
    default              => header('Location: ' . BASE_URL . 'views/titular/mis_residentes.php'),
};
