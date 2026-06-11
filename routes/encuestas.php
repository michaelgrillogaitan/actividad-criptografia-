<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/EncuestaController.php';

$ctrl   = new EncuestaController();
$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS);

match ($action) {
    'crear'          => $ctrl->crear(),
    'guardar'        => $ctrl->guardar(),
    'cerrar'         => $ctrl->cerrar(),
    'agregar_opcion' => $ctrl->agregarOpcion(),
    'eliminar_opcion'=> $ctrl->eliminarOpcion(),
    default          => header('Location: ' . BASE_URL . 'views/administrador/encuestas.php'),
};
