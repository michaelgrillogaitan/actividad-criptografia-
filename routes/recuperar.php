<?php
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/EmailService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . 'views/auth/recuperar.php');
    exit;
}

Auth::verificarCsrf();

$email = trim(filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL) ?? '');

if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $_SESSION['error'] = 'Ingresa un correo electrónico válido.';
    header('Location: ' . BASE_URL . 'views/auth/recuperar.php');
    exit;
}

$db   = Database::getConnection();
$stmt = $db->prepare(
    "SELECT id, nombre, apellido, email FROM usuarios WHERE email = ? AND activo = 1 LIMIT 1"
);
$stmt->execute([$email]);
$usuario = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$usuario) {
    $_SESSION['error'] = 'No encontramos una cuenta activa con ese correo electrónico.';
    header('Location: ' . BASE_URL . 'views/auth/recuperar.php');
    exit;
}

// Genera contraseña temporal (10 chars, sin caracteres ambiguos)
$chars    = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
$tempPass = '';
for ($i = 0; $i < 10; $i++) {
    $tempPass .= $chars[random_int(0, strlen($chars) - 1)];
}

// Actualiza la contraseña en BD
$db->prepare("UPDATE usuarios SET password_hash = ? WHERE id = ?")
   ->execute([password_hash($tempPass, PASSWORD_DEFAULT), $usuario['id']]);

// Envía el email con la clave temporal
try {
    $mailer = new EmailService();
    $html   = EmailService::renderPlantilla('recuperar_contrasena', [
        'residente_nombre' => $usuario['nombre'] . ' ' . $usuario['apellido'],
        'password_temp'    => $tempPass,
        'base_url'         => BASE_URL,
    ]);
    // Se envía a la dirección guardada en la cuenta, no al texto que llegó del formulario.
    $mailer->enviar($usuario['email'], 'Recuperación de contraseña – Habbit', $html);
} catch (\Throwable) {}

$_SESSION['success'] = 'Te enviamos una contraseña temporal. Revisa tu correo e ingresa con ella; luego cámbiala desde tu perfil.';
header('Location: ' . BASE_URL . 'views/auth/login.php');
exit;
