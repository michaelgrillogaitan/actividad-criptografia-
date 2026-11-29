<?php
require_once __DIR__ . '/../models/UsuarioModel.php';
require_once __DIR__ . '/../models/IntentoModel.php';
require_once __DIR__ . '/../config/database.php';

class AuthController {
    private UsuarioModel $usuarios;

    public function __construct() {
        $this->usuarios = new UsuarioModel();
    }

    public function login(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->renderLogin();
            return;
        }

        Auth::verificarCsrf();
        $email    = filter_input(INPUT_POST, 'email',    FILTER_SANITIZE_EMAIL);
        $password = filter_input(INPUT_POST, 'password', FILTER_UNSAFE_RAW);

        if (!$email || !$password) {
            $this->renderLogin('Completa todos los campos.');
            return;
        }

        // Freno contra la prueba de contraseñas: tras varios fallos seguidos para un correo
        // (o desde una misma IP) no se comprueba nada más hasta que pase la ventana.
        $intentos  = new IntentoModel();
        $bloqueado = $intentos->loginBloqueado($email);
        if ($bloqueado > 0) {
            $this->renderLogin("Demasiados intentos fallidos. Intenta de nuevo en {$bloqueado} minuto(s).");
            return;
        }

        $usuario = $this->usuarios->getByEmail($email);

        if (!$usuario || !password_verify($password, $usuario['password_hash'])) {
            // Se anota aunque el correo no exista: así el mensaje y el bloqueo son iguales
            // en los dos casos y no revelan qué correos están registrados.
            $intentos->loginFallido($email);
            $this->renderLogin('Email o contraseña incorrectos.');
            return;
        }
        $intentos->limpiar('login', IntentoModel::claveCorreo($email));

        // Esta versión solo conserva los roles titular, administrador e ingeniero.
        // El acceso es directo: ya no se envía código de verificación por correo.
        $destinos = [
            'titular'       => 'titular/dashboard.php',
            'administrador' => 'administrador/dashboard.php',
            'ingeniero'     => 'administrador/dashboard.php',
        ];
        if (!isset($destinos[$usuario['rol']])) {
            $this->renderLogin('Tu rol ya no está habilitado en esta versión del sistema.');
            return;
        }

        $this->completarLogin($usuario['id'], $usuario['rol'], $usuario['nombre']);
        header('Location: ' . BASE_URL . 'views/' . $destinos[$usuario['rol']]);
        exit;
    }

    public function logout(): void {
        session_destroy();
        header('Location: ' . BASE_URL . 'views/auth/login.php');
        exit;
    }

    // ── Privados ──────────────────────────────────────────────────────────────

    private function completarLogin(int $id, string $rol, string $nombre): void {
        session_regenerate_id(true);
        $_SESSION['usuario_id']     = $id;
        $_SESSION['usuario_rol']    = $rol;
        $_SESSION['usuario_nombre'] = $nombre;
    }

    private function renderLogin(string $error = ''): void {
        include_once __DIR__ . '/../views/auth/login.php';
    }
}
