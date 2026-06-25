<?php
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/UsuarioController.php';

$ctrl   = new UsuarioController();
$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS);

match ($action) {
    'lista'                  => $ctrl->lista(),
    'crear'                  => $ctrl->crear(),
    'actualizar'             => $ctrl->actualizar(),
    'desactivar'             => $ctrl->desactivar(),
    'eliminar_definitivo'    => $ctrl->eliminarDefinitivo(),
    'toggle_notif_noticias'  => $ctrl->toggleNotifNoticias(),
    default                  => header('Location: ' . BASE_URL . 'views/administrador/usuarios.php'),
};
