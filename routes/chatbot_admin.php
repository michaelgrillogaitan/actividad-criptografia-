<?php
/**
 * Endpoints de administración del chatbot – reemplaza los endpoints Node.js:
 *   GET  ?action=status  → estado del índice
 *   POST ?action=upload  → subir y procesar PDF/TXT
 *
 * Protegido por sesión PHP (Auth::requerir) + CSRF en el upload.
 */
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../services/ChatbotService.php';

Auth::requerir('administrador');

header('Content-Type: application/json; charset=utf-8');

$action = filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? '';

// ── Estado del manual ─────────────────────────────────────────────────────────
if ($action === 'status') {
    $index = ChatbotService::loadIndex();
    if (!$index) {
        echo json_encode(['loaded' => false]);
    } else {
        echo json_encode([
            'loaded'       => true,
            'totalChunks'  => $index['totalChunks'],
            'updatedAt'    => $index['updatedAt'],
            'originalName' => $index['meta']['originalName'] ?? 'desconocido',
            'characters'   => $index['meta']['characterCount'] ?? 0,
        ]);
    }
    exit;
}

// ── Upload del manual ─────────────────────────────────────────────────────────
if ($action === 'upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::verificarCsrf();

    if (empty($_FILES['manual']) || $_FILES['manual']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'No se recibió ningún archivo.']);
        exit;
    }

    $file = $_FILES['manual'];
    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!in_array($ext, ['pdf', 'txt'], true)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Solo se aceptan archivos PDF o TXT.']);
        exit;
    }

    if ($file['size'] > 20 * 1024 * 1024) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'El archivo no puede superar 20 MB.']);
        exit;
    }

    try {
        $index = ChatbotService::processAndSave($file['tmp_name'], $ext, $file['name']);
        echo json_encode([
            'success' => true,
            'message' => 'Manual procesado y guardado correctamente.',
            'summary' => [
                'originalName' => $file['name'],
                'totalChunks'  => $index['totalChunks'],
                'updatedAt'    => $index['updatedAt'],
                'characters'   => $index['meta']['characterCount'] ?? 0,
            ],
        ], JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $e) {
        error_log('[ChatbotAdmin] ' . $e->getMessage());
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Error al procesar: ' . $e->getMessage()]);
    }
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'error' => 'Acción no reconocida.']);
