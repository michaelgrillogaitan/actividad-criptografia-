<?php
require_once __DIR__ . '/../models/UsuarioModel.php';
require_once __DIR__ . '/../models/AuditoriaModel.php';
require_once __DIR__ . '/../config/auth.php';

class UsuarioController {
    private UsuarioModel   $usuarios;
    private AuditoriaModel $auditoria;

    public function __construct() {
        $this->usuarios  = new UsuarioModel();
        $this->auditoria = new AuditoriaModel();
    }

    public function lista(): void {
        Auth::requerir('administrador');
        $usuarios = $this->usuarios->getTodos();
        $roles    = $this->usuarios->getRoles();
        include_once __DIR__ . '/../views/administrador/usuarios.php';
    }

    public function crear(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $data = $this->sanitizarInput();
        if (!$data['email'] || !$data['nombre'] || !$data['password']) {
            $_SESSION['error'] = 'Completa todos los campos obligatorios.';
            header('Location: ' . BASE_URL . 'views/administrador/usuarios.php');
            exit;
        }

        // El rol "ingeniero" es interno y nunca se crea desde la aplicación (solo por BD)
        if ($this->usuarios->esRolIngeniero($data['rol_id'])) {
            $_SESSION['error'] = 'Rol inválido.';
            header('Location: ' . BASE_URL . 'views/administrador/usuarios.php');
            exit;
        }

        $roles     = $this->usuarios->getRoles();
        $rolNombre = '';
        foreach ($roles as $r) {
            if ((int)$r['id'] === $data['rol_id']) {
                $rolNombre = $r['nombre'];
                break;
            }
        }

        $esAdmin = $rolNombre === 'administrador';
        if (!$esAdmin && (!$data['documento_identidad'] || !$data['telefono'])) {
            $_SESSION['error'] = 'El teléfono y el documento de identidad son obligatorios para este rol.';
            header('Location: ' . BASE_URL . 'views/administrador/usuarios.php');
            exit;
        }

        if (in_array($rolNombre, ['titular','residente'], true) && empty($data['apartamento_id'])) {
            $_SESSION['error'] = 'El rol Titular requiere asignar una residencia (torre y apartamento).';
            header('Location: ' . BASE_URL . 'views/administrador/usuarios.php');
            exit;
        }
        if (in_array($rolNombre, ['titular','residente'], true) && (empty($data['dia_cobro']) || (int)$data['dia_cobro'] < 1 || (int)$data['dia_cobro'] > 28)) {
            $_SESSION['error'] = 'El rol Titular requiere definir un día de cobro mensual (1–28).';
            header('Location: ' . BASE_URL . 'views/administrador/usuarios.php');
            exit;
        }

        $nuevoId = $this->usuarios->crear($data);

        if (!empty($data['apartamento_id'])) {
            $this->usuarios->asignarApartamento($nuevoId, $data['apartamento_id'], $_SESSION['usuario_id']);
        }

        $this->auditoria->registrar($_SESSION['usuario_id'], 'crear_usuario', 'usuarios', $nuevoId);

        $_SESSION['success'] = 'Usuario creado correctamente.';
        header('Location: ' . BASE_URL . 'views/administrador/usuarios.php');
        exit;
    }

    public function actualizar(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $id   = (int) filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT);
        $data = $this->sanitizarInput();

        if ($id <= 0) {
            $_SESSION['error'] = 'ID de usuario inválido.';
            header('Location: ' . BASE_URL . 'views/administrador/usuarios.php');
            exit;
        }

        $antes = $this->usuarios->getById($id);

        // El rol "ingeniero" es interno: no se puede asignar ni quitar desde la aplicación
        if (($antes && $antes['rol'] === 'ingeniero') || $this->usuarios->esRolIngeniero($data['rol_id'])) {
            $_SESSION['error'] = 'Rol inválido.';
            header('Location: ' . BASE_URL . 'views/administrador/usuarios.php');
            exit;
        }

        try {
            $this->usuarios->actualizar($id, $data);
        } catch (\Throwable $e) {
            $_SESSION['error'] = 'Error al guardar: ' . $e->getMessage();
            header('Location: ' . BASE_URL . 'views/administrador/usuarios.php');
            exit;
        }

        $this->auditoria->registrar($_SESSION['usuario_id'], 'actualizar_usuario', 'usuarios', $id, null, null, $antes ?: []);

        $_SESSION['success'] = 'Usuario actualizado.';
        header('Location: ' . BASE_URL . 'views/administrador/usuarios.php');
        exit;
    }

    public function toggleNotifNoticias(): void {
        Auth::requerir('titular');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $id  = $_SESSION['usuario_id'];
        $usr = $this->usuarios->getById($id);
        if (!$usr) {
            header('Location: ' . BASE_URL . 'views/titular/noticias.php');
            exit;
        }

        $nuevo = ((int)($usr['notif_noticias'] ?? 1) === 1) ? 0 : 1;
        Database::getConnection()
            ->prepare("UPDATE usuarios SET notif_noticias = ? WHERE id = ?")
            ->execute([$nuevo, $id]);

        $_SESSION['success'] = $nuevo
            ? 'Notificaciones de noticias activadas.'
            : 'Notificaciones de noticias desactivadas.';
        header('Location: ' . BASE_URL . 'views/titular/noticias.php');
        exit;
    }

    public function desactivar(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();
        $id = (int) filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT);
        if ($id === $_SESSION['usuario_id']) {
            $_SESSION['error'] = 'No puedes desactivar tu propia cuenta.';
        } else {
            $this->usuarios->eliminar($id);
            $this->auditoria->registrar($_SESSION['usuario_id'], 'desactivar_usuario', 'usuarios', $id);
            $_SESSION['success'] = 'Usuario desactivado.';
        }
        header('Location: ' . BASE_URL . 'views/administrador/usuarios.php');
        exit;
    }

    public function eliminarDefinitivo(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();
        $id = (int) filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT);
        if ($id === $_SESSION['usuario_id']) {
            $_SESSION['error'] = 'No puedes eliminar tu propia cuenta.';
        } elseif ($this->usuarios->eliminarDefinitivo($id)) {
            $this->auditoria->registrar($_SESSION['usuario_id'], 'eliminar_usuario', 'usuarios', $id);
            $_SESSION['success'] = 'Usuario eliminado permanentemente.';
        } else {
            $_SESSION['error'] = 'No se puede eliminar: el usuario tiene facturas, tickets o historial asociado. Puedes desactivarlo en su lugar.';
        }
        header('Location: ' . BASE_URL . 'views/administrador/usuarios.php');
        exit;
    }

    private function sanitizarInput(): array {
        return [
            'nombre'              => filter_input(INPUT_POST, 'nombre',              FILTER_SANITIZE_SPECIAL_CHARS),
            'apellido'            => filter_input(INPUT_POST, 'apellido',            FILTER_SANITIZE_SPECIAL_CHARS),
            'email'               => filter_input(INPUT_POST, 'email',               FILTER_SANITIZE_EMAIL),
            'telefono'            => filter_input(INPUT_POST, 'telefono',            FILTER_SANITIZE_SPECIAL_CHARS),
            'documento_identidad' => filter_input(INPUT_POST, 'documento_identidad', FILTER_SANITIZE_SPECIAL_CHARS) ?? '',
            'rol_id'              => (int) filter_input(INPUT_POST, 'rol_id',        FILTER_SANITIZE_NUMBER_INT),
            'activo'              => (int) filter_input(INPUT_POST, 'activo',        FILTER_SANITIZE_NUMBER_INT),
            'password'            => filter_input(INPUT_POST, 'password',            FILTER_UNSAFE_RAW) ?? '',
            'apartamento_id'      => (int) filter_input(INPUT_POST, 'apartamento_id', FILTER_SANITIZE_NUMBER_INT),
            'tipo_vehiculo'       => filter_input(INPUT_POST, 'tipo_vehiculo',        FILTER_SANITIZE_SPECIAL_CHARS) ?? 'ninguno',
            'dia_cobro'           => filter_input(INPUT_POST, 'dia_cobro',            FILTER_SANITIZE_NUMBER_INT) ?: null,
            'placa_vehiculo'      => strtoupper(trim(filter_input(INPUT_POST, 'placa_vehiculo', FILTER_SANITIZE_SPECIAL_CHARS) ?? '')),
        ];
    }
}
