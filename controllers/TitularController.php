<?php
require_once __DIR__ . '/../models/UsuarioModel.php';
require_once __DIR__ . '/../config/auth.php';

class TitularController {
    private UsuarioModel $usuarios;

    public function __construct() {
        $this->usuarios = new UsuarioModel();
    }

    public function agregarResidente(): void {
        Auth::requerir('titular');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . 'views/titular/mis_residentes.php');
            exit;
        }
        Auth::verificarCsrf();

        $titular_id  = (int) $_SESSION['usuario_id'];
        $apartamento = $this->usuarios->getApartamentoTitular($titular_id);

        if (!$apartamento) {
            $_SESSION['error'] = 'No tienes un apartamento asignado. Contacta al administrador.';
            header('Location: ' . BASE_URL . 'views/titular/mis_residentes.php');
            exit;
        }

        $nombre   = trim(filter_input(INPUT_POST, 'nombre',              FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $apellido = trim(filter_input(INPUT_POST, 'apellido',            FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $doc      = trim(filter_input(INPUT_POST, 'documento_identidad', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $telefono = trim(filter_input(INPUT_POST, 'telefono',            FILTER_SANITIZE_SPECIAL_CHARS) ?? '');

        if (!$nombre || !$apellido || !$doc) {
            $_SESSION['error'] = 'Nombre, apellido y documento son obligatorios.';
            header('Location: ' . BASE_URL . 'views/titular/mis_residentes.php');
            exit;
        }

        $this->usuarios->registrarResidenteHogar([
            'titular_id'          => $titular_id,
            'apartamento_id'      => $apartamento['id'],
            'nombre'              => $nombre,
            'apellido'            => $apellido,
            'documento_identidad' => $doc,
            'telefono'            => $telefono ?: null,
        ]);

        $_SESSION['success'] = 'Residente registrado correctamente.';
        header('Location: ' . BASE_URL . 'views/titular/mis_residentes.php');
        exit;
    }

    public function eliminarResidente(): void {
        Auth::requerir('titular');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();
        $id         = (int) filter_input(INPUT_POST, 'id',     FILTER_SANITIZE_NUMBER_INT);
        $titular_id = (int) $_SESSION['usuario_id'];

        $this->usuarios->eliminarResidenteHogar($id, $titular_id);
        $_SESSION['success'] = 'Residente eliminado del registro.';
        header('Location: ' . BASE_URL . 'views/titular/mis_residentes.php');
        exit;
    }
}
