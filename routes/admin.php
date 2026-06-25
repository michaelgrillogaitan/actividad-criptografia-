<?php
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/auth.php';

Auth::requerir('administrador');

$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS);

if ($action === 'subir_logo' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::verificarCsrf();

    $file = $_FILES['logo'] ?? null;
    if ($file && $file['error'] === UPLOAD_ERR_OK && $file['size'] <= 2 * 1024 * 1024) {
        $mimePermitidos = ['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml'];
        $extMap = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/svg+xml' => 'svg'];

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($file['tmp_name']);

        if (in_array($mime, $mimePermitidos, true)) {
            // Eliminar logo anterior
            foreach (['png','jpg','jpeg','webp','svg'] as $e) {
                $prev = UPLOAD_DIR . 'logo_conjunto.' . $e;
                if (file_exists($prev)) unlink($prev);
            }
            $ext  = $extMap[$mime];
            $dest = UPLOAD_DIR . 'logo_conjunto.' . $ext;
            move_uploaded_file($file['tmp_name'], $dest);
            $_SESSION['success'] = 'Logo actualizado correctamente.';
        } else {
            $_SESSION['error'] = 'Formato no permitido. Usa PNG, JPG, WEBP o SVG.';
        }
    } else {
        $_SESSION['error'] = 'Error al subir el archivo. Máximo 2 MB.';
    }
    header('Location: ' . BASE_URL . 'views/administrador/dashboard.php');
    exit;
}

header('Location: ' . BASE_URL . 'views/administrador/dashboard.php');
exit;
