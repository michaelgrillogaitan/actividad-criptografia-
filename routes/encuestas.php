<?php
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/EncuestaController.php';

$ctrl   = new EncuestaController();
$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS);

$esFallback = false;
match ($action) {
    'crear'            => $ctrl->crear(),
    'guardar'          => $ctrl->guardar(),
    'cerrar'           => $ctrl->cerrar(),
    'agregar_opcion'   => $ctrl->agregarOpcion(),
    'eliminar_opcion'  => $ctrl->eliminarOpcion(),
    'eliminar_adjunto' => $ctrl->eliminarAdjunto(),
    'votar'            => $ctrl->votar(),
    'descargar'        => $ctrl->descargar(),
    default            => ($esFallback = true),
};

if ($esFallback) {
    ob_end_clean();
    $destino = (Auth::rolActual() === 'administrador')
        ? BASE_URL . 'views/administrador/encuestas.php'
        : BASE_URL . 'views/titular/encuestas.php';
    header('Location: ' . $destino);
    exit;
}
ob_end_flush();
