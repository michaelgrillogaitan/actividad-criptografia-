<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/TicketController.php';

$ctrl   = new TicketController();
$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS);

match ($action) {
    'crear'                    => $ctrl->crear(),
    'actualizar_estado'        => $ctrl->actualizarEstado(),
    'lista'                    => $ctrl->lista(),
    'lista_contador'           => $ctrl->listaContador(),
    'agregar_categoria_ticket' => $ctrl->agregarCategoriaTicket(),
    'escalar_admin'            => $ctrl->escalarAdmin(),
    'lista_convivencia'        => $ctrl->listaConvivencia(),
    'responder'                => $ctrl->responder(),
    'comentario_interno' => $ctrl->comentarioInterno(),
    'actualizar_medidas' => $ctrl->actualizarMedidas(),
    'actualizar_implicado'     => $ctrl->actualizarImplicado(),
    'subir_documento'          => $ctrl->subirDocumento(),
    'descargar_documento'      => $ctrl->descargarDocumento(),
    'eliminar_documento'       => $ctrl->eliminarDocumento(),
    'descargar_caso'           => $ctrl->descargarCaso(),
    default                    => header('Location: ' . BASE_URL),
};
