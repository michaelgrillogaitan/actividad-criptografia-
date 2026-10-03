<?php
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/auth.php';

Auth::requerir('administrador');

$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET,  'action', FILTER_SANITIZE_SPECIAL_CHARS);

if ($action === 'actualizar_nombre_conjunto' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::verificarCsrf();

    $nombre = trim((string) ($_POST['nombre_conjunto'] ?? ''));
    if ($nombre === '' || mb_strlen($nombre) > 120) {
        $_SESSION['error'] = 'El nombre del conjunto debe tener entre 1 y 120 caracteres.';
    } else {
        try {
            require_once __DIR__ . '/../config/database.php';
            // `clave` es UNIQUE, así que el upsert cubre también el caso de que la
            // fila semilla de la migración v18 no exista todavía.
            $stmt = Database::getConnection()->prepare(
                "INSERT INTO parametros (clave, valor, valor_texto, descripcion)
                 VALUES ('nombre_conjunto', 0, ?, 'Nombre del conjunto visible en la app y en los correos')
                 ON DUPLICATE KEY UPDATE valor_texto = VALUES(valor_texto)"
            );
            $stmt->execute([$nombre]);
            $_SESSION['success'] = 'Nombre del conjunto actualizado.';
        } catch (\Throwable $e) {
            error_log('[Nombre conjunto] ' . $e->getMessage());
            $_SESSION['error'] = 'No se pudo guardar el nombre del conjunto.';
        }
    }
    header('Location: ' . BASE_URL . 'views/administrador/dashboard.php');
    exit;
}

if ($action === 'actualizar_datos_conjunto' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::verificarCsrf();

    // campo del formulario => [clave en parametros, longitud máxima]
    $campos = [
        'nit'        => ['conjunto_nit',        30],
        'direccion'  => ['conjunto_direccion',  200],
        'telefono'   => ['conjunto_telefono',   30],
        'email'      => ['conjunto_email',      120],
        'info_legal' => ['conjunto_info_legal', 3000],
    ];
    $valores = [];
    foreach ($campos as $campo => [$clave, $max]) {
        $valor = trim((string) ($_POST[$campo] ?? ''));
        if (mb_strlen($valor) > $max) {
            $_SESSION['error'] = "El campo «{$campo}» admite máximo {$max} caracteres.";
            header('Location: ' . BASE_URL . 'views/administrador/dashboard.php');
            exit;
        }
        $valores[$clave] = $valor;
    }
    if ($valores['conjunto_email'] !== '' && !filter_var($valores['conjunto_email'], FILTER_VALIDATE_EMAIL)) {
        $_SESSION['error'] = 'El email del conjunto no es válido.';
        header('Location: ' . BASE_URL . 'views/administrador/dashboard.php');
        exit;
    }

    try {
        require_once __DIR__ . '/../config/database.php';
        $stmt = Database::getConnection()->prepare(
            "INSERT INTO parametros (clave, valor, valor_texto) VALUES (?, 0, ?)
             ON DUPLICATE KEY UPDATE valor_texto = VALUES(valor_texto)"
        );
        foreach ($valores as $clave => $valor) {
            $stmt->execute([$clave, $valor === '' ? null : $valor]);
        }
        $_SESSION['success'] = 'Datos de facturación del conjunto actualizados.';
    } catch (\Throwable $e) {
        error_log('[Datos conjunto] ' . $e->getMessage());
        $_SESSION['error'] = 'No se pudieron guardar los datos del conjunto.';
    }
    header('Location: ' . BASE_URL . 'views/administrador/dashboard.php');
    exit;
}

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
