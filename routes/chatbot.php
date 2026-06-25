<?php
/**
 * Endpoint de chat – reemplaza POST /api/chat del servicio Node.js.
 * No requiere autenticación (solo lectura del manual indexado).
 */
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../services/ChatbotService.php';

header('Content-Type: application/json; charset=utf-8');

// Limpiar historial al cerrar el chat
if (($_GET['action'] ?? '') === 'limpiar') {
    unset($_SESSION['chatbot_history']);
    echo json_encode(['success' => true]);
    exit;
}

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

// Historial de conversación en sesión (máx. 20 turnos = 10 intercambios)
$history = $_SESSION['chatbot_history'] ?? [];

try {
    $service = new ChatbotService();
    $answer  = $service->chat($message, $role, $history);

    // Guardar el mensaje del usuario y la respuesta en el historial
    $history[] = ['role' => 'user',  'parts' => [['text' => $message]]];
    $history[] = ['role' => 'model', 'parts' => [['text' => $answer]]];

    // Limitar a los últimos 20 mensajes para no crecer indefinidamente
    if (count($history) > 20) {
        $history = array_slice($history, -20);
    }

    $_SESSION['chatbot_history'] = $history;

    echo json_encode(['success' => true, 'answer' => $answer], JSON_UNESCAPED_UNICODE);
} catch (\Throwable $e) {
    error_log('[Chatbot PHP] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error interno del asistente. Intenta de nuevo.']);
}
