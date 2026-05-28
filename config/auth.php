<?php
class Auth {
    // Verifica sesión activa y rol permitido; redirige si no cumple
    public static function requerir(string|array $rolesPermitidos): void {
        if (empty($_SESSION['usuario_id'])) {
            header('Location: ' . BASE_URL . 'views/auth/login.php');
            exit;
        }
        $rolesPermitidos = (array) $rolesPermitidos;
        if (!in_array($_SESSION['usuario_rol'], $rolesPermitidos, true)) {
            http_response_code(403);
            include __DIR__ . '/../views/errors/403.php';
            exit;
        }
    }

    public static function esAdmin(): bool {
        return ($_SESSION['usuario_rol'] ?? '') === 'administrador';
    }

    public static function rolActual(): string {
        return $_SESSION['usuario_rol'] ?? '';
    }
}
