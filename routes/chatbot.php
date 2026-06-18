<?php
/**
 * Endpoint de chat – reemplaza POST /api/chat del servicio Node.js.
 * No requiere autenticación (solo lectura del manual indexado).
 */
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../services/ChatbotService.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido.']);
    exit;
}

$body    = json_decode(file_get_contents('php://input'), true) ?? [];
$message = trim($body['message'] ?? '');
$role    = trim($body['role']    ?? 'administrador');

if ($message === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'El mensaje no puede estar vacío.']);
    exit;
}

$rolesValidos = ['administrador', 'celador', 'convivencia'];
if (!in_array($role, $rolesValidos, true)) {
    $role = 'administrador';
}

try {
    $service = new ChatbotService();
    $answer  = $service->chat($message, $role);
    echo json_encode(['success' => true, 'answer' => $answer], JSON_UNESCAPED_UNICODE);
} catch (\Throwable $e) {
    error_log('[Chatbot PHP] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error interno del asistente. Intenta de nuevo.']);
}
