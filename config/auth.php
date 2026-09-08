<?php
class Auth {
    // Verifica sesión activa y rol permitido; redirige si no cumple
    public static function requerir(string|array $rolesPermitidos): void {
        if (empty($_SESSION['usuario_id'])) {
            header('Location: ' . BASE_URL . 'views/auth/login.php');
            exit;
        }
        $rolesPermitidos = (array) $rolesPermitidos;
        $rolActual       = $_SESSION['usuario_rol'] ?? '';
        // "ingeniero" tiene todos los poderes de "administrador" (rol interno, no expuesto en la UI)
        if ($rolActual === 'ingeniero' && in_array('administrador', $rolesPermitidos, true)) {
            return;
        }
        if (!in_array($rolActual, $rolesPermitidos, true)) {
            http_response_code(403);
            include_once __DIR__ . '/../views/errors/403.php';
            exit;
        }
    }

    public static function esAdmin(): bool {
        return in_array($_SESSION['usuario_rol'] ?? '', ['administrador', 'ingeniero'], true);
    }

    public static function rolActual(): string {
        return $_SESSION['usuario_rol'] ?? '';
    }

    public static function generarCsrf(): string {
        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf_token'];
    }

    public static function campoCsrf(): string {
        return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(self::generarCsrf(), ENT_QUOTES, 'UTF-8') . '">';
    }

    public static function verificarCsrf(): void {
        $token = $_POST['_csrf'] ?? '';
        if (!hash_equals((string)($_SESSION['_csrf_token'] ?? ''), $token)) {
            http_response_code(403);
            exit('Acción no permitida: token de seguridad inválido.');
        }
    }
}
