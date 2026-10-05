<?php
/**
 * Recuperación de contraseña en dos pasos:
 *   1. solicitar  → llega un código de 6 dígitos al correo de la cuenta (vale 15 minutos).
 *   2. confirmar  → con ese código, el usuario elige su contraseña nueva.
 *
 * La contraseña NO cambia hasta el paso 2. Antes bastaba escribir el correo de otra persona
 * para que su contraseña se reemplazara al instante por una temporal: cualquiera podía dejar
 * a un vecino sin acceso una y otra vez.
 *
 * Otras protecciones:
 *   · Límite de solicitudes por correo y por IP (IntentoModel): no se puede inundar el
 *     buzón de alguien ni probar correos en masa.
 *   · La respuesta es la misma exista o no el correo: no revela quién está registrado.
 *   · El código se guarda como hash en la sesión y se anula a los 5 intentos fallidos.
 */
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/IntentoModel.php';
require_once __DIR__ . '/../services/EmailService.php';

const REC_MINUTOS_CODIGO = 15;
const REC_MAX_INTENTOS   = 5;

$volver = function (?string $error = null, ?string $ok = null, string $a = 'views/auth/recuperar.php'): never {
    if ($error !== null) { $_SESSION['error'] = $error; }
    if ($ok !== null)    { $_SESSION['success'] = $ok; }
    header('Location: ' . BASE_URL . $a);
    exit;
};

$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? filter_input(INPUT_GET, 'action', FILTER_SANITIZE_SPECIAL_CHARS)
       ?? 'solicitar';

// Volver a empezar: descarta el código pendiente.
if ($action === 'cancelar') {
    unset($_SESSION['_rec']);
    $volver();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $volver();
}
Auth::verificarCsrf();

$db = Database::getConnection();

// ── Paso 2: confirmar el código y guardar la contraseña nueva ────────────────
if ($action === 'confirmar') {
    $rec = $_SESSION['_rec'] ?? null;
    if (!$rec || time() > (int) $rec['expira']) {
        unset($_SESSION['_rec']);
        $volver('El código venció. Solicita uno nuevo.');
    }

    $codigo  = preg_replace('/\D/', '', (string) ($_POST['codigo'] ?? ''));
    $nueva   = (string) ($_POST['password_nueva'] ?? '');
    $repetir = (string) ($_POST['password_confirmar'] ?? '');

    if (strlen($nueva) < 8) {
        $volver('La contraseña debe tener al menos 8 caracteres.');
    }
    if ($nueva !== $repetir) {
        $volver('Las contraseñas no coinciden.');
    }

    // Sin cuenta detrás (correo no registrado) no hay hash: el código nunca coincide.
    $valido = !empty($rec['uid']) && !empty($rec['hash']) && password_verify($codigo, (string) $rec['hash']);
    if (!$valido) {
        $_SESSION['_rec']['intentos'] = (int) ($rec['intentos'] ?? 0) + 1;
        if ($_SESSION['_rec']['intentos'] >= REC_MAX_INTENTOS) {
            unset($_SESSION['_rec']);
            $volver('Demasiados intentos con un código incorrecto. Solicita uno nuevo.');
        }
        $restan = REC_MAX_INTENTOS - $_SESSION['_rec']['intentos'];
        $volver("Código incorrecto. Te quedan {$restan} intento(s).");
    }

    $db->prepare("UPDATE usuarios SET password_hash = ? WHERE id = ? AND activo = 1")
       ->execute([password_hash($nueva, PASSWORD_DEFAULT), (int) $rec['uid']]);
    unset($_SESSION['_rec']);
    // La cuenta vuelve a quedar sin fallos de inicio de sesión pendientes.
    if (!empty($rec['correo_clave'])) {
        (new IntentoModel())->limpiar('login', (string) $rec['correo_clave']);
    }
    $volver(null, 'Tu contraseña se cambió. Ya puedes iniciar sesión con la nueva.', 'views/auth/login.php');
}

// ── Paso 1: solicitar el código ──────────────────────────────────────────────
$email = trim(filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL) ?? '');
if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $volver('Ingresa un correo electrónico válido.');
}

$intentos    = new IntentoModel();
$claveCorreo = IntentoModel::claveCorreo($email);
$claveIp     = IntentoModel::claveIp();

if ($intentos->contar('recuperar', $claveIp, IntentoModel::RECUPERAR_VENTANA_MIN) >= IntentoModel::RECUPERAR_MAX_POR_IP) {
    $volver('Demasiadas solicitudes desde esta conexión. Intenta de nuevo más tarde.');
}
// Para un mismo correo, pasado el límite ya no se envía nada más (no se le llena el buzón),
// pero la respuesta sigue siendo la de siempre.
$enviar = $intentos->contar('recuperar', $claveCorreo, IntentoModel::RECUPERAR_VENTANA_MIN) < IntentoModel::RECUPERAR_MAX_POR_CORREO;
$intentos->registrar('recuperar', $claveCorreo);
$intentos->registrar('recuperar', $claveIp);

$stmt = $db->prepare("SELECT id, nombre, apellido, email FROM usuarios WHERE email = ? AND activo = 1 LIMIT 1");
$stmt->execute([$email]);
$usuario = $stmt->fetch(PDO::FETCH_ASSOC);

$codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
$_SESSION['_rec'] = [
    'uid'          => ($usuario && $enviar) ? (int) $usuario['id'] : null,
    'hash'         => ($usuario && $enviar) ? password_hash($codigo, PASSWORD_DEFAULT) : null,
    'expira'       => time() + REC_MINUTOS_CODIGO * 60,
    'intentos'     => 0,
    'correo'       => $email,
    'correo_clave' => $claveCorreo,
];

if ($usuario && $enviar) {
    try {
        $html = EmailService::renderPlantilla('codigo_verificacion', [
            'residente_nombre' => $usuario['nombre'] . ' ' . $usuario['apellido'],
            'codigo'           => $codigo,
            'base_url'         => BASE_URL,
        ]);
        // Se envía a la dirección guardada en la cuenta, no al texto que llegó del formulario.
        (new EmailService())->enviar($usuario['email'], 'Código para recuperar tu contraseña – Habbit', $html);
    } catch (\Throwable) {}
}

$volver(null, 'Si ese correo está registrado, te enviamos un código de 6 dígitos. Revisa tu bandeja de entrada.');
