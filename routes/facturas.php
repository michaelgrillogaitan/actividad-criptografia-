<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/FacturaController.php';

$ctrl   = new FacturaController();
$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS);

match ($action) {
    'pagar'         => $ctrl->registrarPago(),
    'mora'          => $ctrl->aplicarMora((int)filter_input(INPUT_POST,'factura_id',FILTER_SANITIZE_NUMBER_INT)),
    'marcar_pagado' => $ctrl->marcarPagado(),
    'editar'              => $ctrl->editarFactura(),
    'agregar_tipo_multa'  => $ctrl->agregarConceptoMulta(),
    'editar_tipo_multa'   => $ctrl->editarConceptoMulta(),
    'actualizar_parametro'         => $ctrl->actualizarParametro(),
    'actualizar_config_financiera' => $ctrl->actualizarConfigFinanciera(),
    'actualizar_cargo_gestion_sistema' => $ctrl->actualizarCargoGestionSistema(),
    'notificar_mora'               => $ctrl->notificarMora(),
    'eliminar'            => $ctrl->eliminarFactura(),
    'crear'         => $ctrl->crearFactura(),
    'crear_cobro'   => $ctrl->crearCobro(),
    'estado'        => $ctrl->estadoCuenta(),
    'reporte'       => $ctrl->reporte(),
    default         => header('Location: ' . BASE_URL),
};
