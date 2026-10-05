<?php
/**
 * Endpoint de chat – reemplaza POST /api/chat del servicio Node.js.
 * Solo responde a quien tiene sesión iniciada con un rol que usa el asistente
 * (administrador, celador, convivencia; ingeniero cuenta como administrador).
 */
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../services/ChatbotService.php';

header('Content-Type: application/json; charset=utf-8');

// Sin sesión no hay asistente: antes cualquiera en internet podía preguntarle, gastando la
// cuota de Gemini y leyendo el manual de convivencia del conjunto.
$rolSesion = $_SESSION['usuario_rol'] ?? '';
if ($rolSesion === 'ingeniero') { $rolSesion = 'administrador'; }
if (empty($_SESSION['usuario_id']) || !in_array($rolSesion, ['administrador', 'celador', 'convivencia'], true)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Inicia sesión para usar el asistente.']);
    exit;
}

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
// El tono del asistente depende del rol de la SESIÓN, no del que diga el navegador.
$role    = $rolSesion;

if ($message === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'El mensaje no puede estar vacío.']);
    exit;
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
