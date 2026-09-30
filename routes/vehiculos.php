<?php
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/VehiculoController.php';

$ctrl   = new VehiculoController();
$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? '';

match ($action) {
    'pedir_permiso' => $ctrl->pedirPermiso(),
    'desbloquear'   => $ctrl->desbloquear(),
    'resolver'      => $ctrl->resolver(),
    'ver_foto'      => $ctrl->verFoto(),
    default         => header('Location: ' . BASE_URL . 'views/perfil.php'),
};
