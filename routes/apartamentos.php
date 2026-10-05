<?php
/**
 * Datos de apartamentos que las pantallas piden al vuelo (JSON).
 *   ?action=detalle&id=N → detalle de un apartamento, para la ventana que abren el mapa de
 *                          torres del inicio del administrador y la pantalla Apartamentos.
 * Lo usan el administrador y el celador, que son quienes abren esas pantallas.
 */
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../models/DetalleApartamentoModel.php';

Auth::requerir(['administrador', 'celador']);
session_write_close();   // solo lectura: no hace falta retener la sesión mientras se consulta

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');

$action = filter_input(INPUT_GET, 'action', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';

if ($action === 'detalle') {
    $id      = (int) filter_input(INPUT_GET, 'id', FILTER_SANITIZE_NUMBER_INT);
    $detalle = $id > 0 ? (new DetalleApartamentoModel())->get($id) : null;
    if (!$detalle) {
        http_response_code(404);
        echo json_encode(['error' => 'El apartamento no existe.']);
        exit;
    }
    echo json_encode($detalle, JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Acción no válida.']);
