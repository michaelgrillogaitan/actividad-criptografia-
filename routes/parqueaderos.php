<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/ParqueaderoController.php';

$ctrl   = new ParqueaderoController();
$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS);

match ($action) {
    'crear_zona'        => $ctrl->crearZona(),
    'editar_zona'       => $ctrl->editarZona(),
    'eliminar_zona'     => $ctrl->eliminarZona(),
    'crear_parqueadero' => $ctrl->crearParqueadero(),
    'asignar'           => $ctrl->asignar(),
    'desasignar'        => $ctrl->desasignar(),
    'sortear'           => $ctrl->sortear(),
    'sortear_total'     => $ctrl->sortearTotal(),
    'reporte'           => $ctrl->reporte(),
    'actualizar_vehiculo' => $ctrl->actualizarVehiculo(),
    default             => $ctrl->mostrar(),
};
