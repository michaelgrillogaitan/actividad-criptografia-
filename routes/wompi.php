<?php
// Pago en línea: el titular pulsa «Pagar en línea» y sale hacia la página de pago de Wompi.
// La vuelta y los avisos de Wompi entran por routes/wompi_retorno.php y routes/wompi_eventos.php.
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/WompiController.php';

$ctrl   = new WompiController();
$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? '';

match ($action) {
    'iniciar' => $ctrl->iniciar(),
    'probar'  => $ctrl->probar(),
    default   => header('Location: ' . BASE_URL . 'views/titular/estado_cuenta.php'),
};
