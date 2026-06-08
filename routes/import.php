<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/ImportController.php';

$ctrl   = new ImportController();
$action = filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? '';

match ($action) {
    'plantilla' => $ctrl->descargarPlantilla(),
    'importar'  => $ctrl->importar(),
    default     => $ctrl->mostrar(),
};
