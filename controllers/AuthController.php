<?php
require_once __DIR__ . '/../models/UsuarioModel.php';

class AuthController {
    private UsuarioModel $usuarios;

    public function __construct() {
        $this->usuarios = new UsuarioModel();
    }

    public function login(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Auth::verificarCsrf();
            $email    = filter_input(INPUT_POST, 'email',    FILTER_SANITIZE_EMAIL);
            $password = filter_input(INPUT_POST, 'password', FILTER_UNSAFE_RAW);

            if (!$email || !$password) {
                $this->renderLogin('Completa todos los campos.');
                return;
            }

            $usuario = $this->usuarios->getByEmail($email);

            if ($usuario && password_verify($password, $usuario['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['usuario_id']  = $usuario['id'];
                $_SESSION['usuario_rol'] = $usuario['rol'];
                $_SESSION['usuario_nombre'] = $usuario['nombre'];

                $destinos = [
                    'titular'       => 'titular/dashboard.php',
                    'administrador' => 'administrador/dashboard.php',
                    'contador'      => 'contador/dashboard.php',
                    'celador'       => 'celador/dashboard.php',
                    'convivencia'   => 'convivencia/tickets.php',
                ];
                header('Location: ' . BASE_URL . 'views/' . $destinos[$usuario['rol']]);
                exit;
            }

            $this->renderLogin('Email o contraseña incorrectos.');
            return;
        }

        $this->renderLogin();
    }

    public function logout(): void {
        session_destroy();
        header('Location: ' . BASE_URL . 'views/auth/login.php');
        exit;
    }

    private function renderLogin(string $error = ''): void {
        include_once __DIR__ . '/../views/auth/login.php';
    }
}
