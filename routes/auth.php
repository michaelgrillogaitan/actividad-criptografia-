<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/AuthController.php';

$ctrl   = new AuthController();
$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS);

match ($action) {
    'login'          => $ctrl->login(),
    'logout'         => $ctrl->logout(),
    'verificar_2fa'  => $ctrl->verificar2fa(),
    'reenviar_2fa'   => $ctrl->reenviar2fa(),
    'cancelar_2fa'   => $ctrl->cancelar2fa(),
    default          => header('Location: ' . BASE_URL . 'views/auth/login.php'),
};
