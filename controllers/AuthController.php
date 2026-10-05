<?php
require_once __DIR__ . '/../models/UsuarioModel.php';
require_once __DIR__ . '/../models/IntentoModel.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/EmailService.php';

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

        // Administrador (e Ingeniero, rol interno con los mismos poderes) → 2FA
        if (in_array($usuario['rol'], ['administrador', 'ingeniero'], true)) {
            $this->iniciar2fa($usuario);
            return;
        }

        // Otros roles → acceso directo
        $this->completarLogin($usuario['id'], $usuario['rol'], $usuario['nombre']);

        $destinos = [
            'titular'     => 'titular/dashboard.php',
            'contador'    => 'contador/dashboard.php',
            'celador'     => 'celador/dashboard.php',
            'convivencia' => 'convivencia/tickets.php',
        ];
        header('Location: ' . BASE_URL . 'views/' . $destinos[$usuario['rol']]);
        exit;
    }

    public function verificar2fa(): void {
        if (empty($_SESSION['_2fa_usuario_id'])) {
            header('Location: ' . BASE_URL . 'views/auth/login.php');
            exit;
        }

        Auth::verificarCsrf();

        $codigo   = trim(filter_input(INPUT_POST, 'codigo', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $stored   = $_SESSION['_2fa_codigo']    ?? null;
        $expira   = (int)($_SESSION['_2fa_expira']   ?? 0);
        $intentos = (int)($_SESSION['_2fa_intentos'] ?? 0);

        if ($intentos >= 5) {
            $this->limpiar2fa();
            $this->renderLogin('Demasiados intentos fallidos. Inicia sesión de nuevo.');
            return;
        }

        if (time() > $expira) {
            $this->limpiar2fa();
            $this->renderLogin('El código expiró. Inicia sesión de nuevo.');
            return;
        }

        if (!$stored || !hash_equals($stored, $codigo)) {
            $_SESSION['_2fa_intentos']++;
            $restantes = 5 - $_SESSION['_2fa_intentos'];
            $msg = 'Código incorrecto.';
            if ($restantes > 0) $msg .= " Te quedan {$restantes} intento(s).";
            $this->render2fa($msg);
            return;
        }

        // Código correcto → completar login
        $id     = (int)$_SESSION['_2fa_usuario_id'];
        $rol    = $_SESSION['_2fa_usuario_rol'];
        $nombre = $_SESSION['_2fa_usuario_nombre'];
        $this->limpiar2fa();

        $this->completarLogin($id, $rol, $nombre);
        header('Location: ' . BASE_URL . 'views/administrador/dashboard.php');
        exit;
    }

    public function reenviar2fa(): void {
        if (empty($_SESSION['_2fa_usuario_id'])) {
            header('Location: ' . BASE_URL . 'views/auth/login.php');
            exit;
        }

        Auth::verificarCsrf();

        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $_SESSION['_2fa_codigo']   = $codigo;
        $_SESSION['_2fa_expira']   = time() + 600;
        $_SESSION['_2fa_intentos'] = 0;

        try {
            $mailer = new EmailService();
            $html   = EmailService::renderPlantilla('codigo_2fa', [
                'residente_nombre' => $_SESSION['_2fa_usuario_nombre'],
                'codigo'           => $codigo,
                'base_url'         => BASE_URL,
            ]);
            $mailer->enviar($_SESSION['_2fa_email'], 'Código de acceso – Habbit', $html);
            $_SESSION['_2fa_success'] = 'Código reenviado a ' . $_SESSION['_2fa_email'] . '.';
        } catch (\Throwable) {
            $_SESSION['_2fa_error'] = 'No se pudo reenviar el código. Intenta de nuevo.';
        }

        header('Location: ' . BASE_URL . 'views/auth/verificar_2fa.php');
        exit;
    }

    public function cancelar2fa(): void {
        $this->limpiar2fa();
        header('Location: ' . BASE_URL . 'views/auth/login.php');
        exit;
    }

    public function logout(): void {
        session_destroy();
        header('Location: ' . BASE_URL . 'views/auth/login.php');
        exit;
    }

    // ── Privados ──────────────────────────────────────────────────────────────

    private function iniciar2fa(array $usuario): void {
        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $_SESSION['_2fa_usuario_id']     = $usuario['id'];
        $_SESSION['_2fa_usuario_rol']    = $usuario['rol'];
        $_SESSION['_2fa_usuario_nombre'] = $usuario['nombre'];
        $_SESSION['_2fa_codigo']         = $codigo;
        $_SESSION['_2fa_expira']         = time() + 600; // 10 minutos
        $_SESSION['_2fa_email']          = $usuario['email'];
        $_SESSION['_2fa_intentos']       = 0;

        try {
            $mailer = new EmailService();
            $html   = EmailService::renderPlantilla('codigo_2fa', [
                'residente_nombre' => $usuario['nombre'],
                'codigo'           => $codigo,
                'base_url'         => BASE_URL,
            ]);
            $mailer->enviar($usuario['email'], 'Código de acceso – Habbit', $html);
        } catch (\Throwable $e) {
            error_log('[2FA] Error enviando código: ' . $e->getMessage());
        }

        header('Location: ' . BASE_URL . 'views/auth/verificar_2fa.php');
        exit;
    }

    private function completarLogin(int $id, string $rol, string $nombre): void {
        session_regenerate_id(true);
        $_SESSION['usuario_id']     = $id;
        $_SESSION['usuario_rol']    = $rol;
        $_SESSION['usuario_nombre'] = $nombre;
    }

    private function limpiar2fa(): void {
        unset(
            $_SESSION['_2fa_usuario_id'],
            $_SESSION['_2fa_usuario_rol'],
            $_SESSION['_2fa_usuario_nombre'],
            $_SESSION['_2fa_codigo'],
            $_SESSION['_2fa_expira'],
            $_SESSION['_2fa_email'],
            $_SESSION['_2fa_intentos'],
            $_SESSION['_2fa_success'],
            $_SESSION['_2fa_error']
        );
    }

    private function renderLogin(string $error = ''): void {
        include_once __DIR__ . '/../views/auth/login.php';
    }

    private function render2fa(string $error = ''): void {
        include_once __DIR__ . '/../views/auth/verificar_2fa.php';
    }
}
