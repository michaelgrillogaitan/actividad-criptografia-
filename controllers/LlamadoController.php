<?php
require_once __DIR__ . '/../models/LlamadoAtencionModel.php';
require_once __DIR__ . '/../models/AuditoriaModel.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../services/EmailService.php';

class LlamadoController {
    private LlamadoAtencionModel $llamados;
    private AuditoriaModel       $auditoria;

    private const DESTINO = 'views/administrador/llamados.php';

    public function __construct() {
        $this->llamados  = new LlamadoAtencionModel();
        $this->auditoria = new AuditoriaModel();
    }

    // El celador NO puede emitir llamados: solo administrador y convivencia.
    // Sí conserva poder retirarlos (ver retirar()).
    public function crear(): void {
        Auth::requerir(['administrador', 'convivencia']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $usuarioId   = (int) filter_input(INPUT_POST, 'usuario_id', FILTER_SANITIZE_NUMBER_INT);
        $motivo      = trim(filter_input(INPUT_POST, 'motivo',      FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $descripcion = trim(filter_input(INPUT_POST, 'descripcion', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');

        if (!$usuarioId || $motivo === '' || $descripcion === '') {
            $_SESSION['error'] = 'Completa el titular, el motivo y la descripción del llamado.';
            $this->volver();
        }

        if (!$this->llamados->esTitular($usuarioId)) {
            $_SESSION['error'] = 'Solo se pueden emitir llamados de atención a titulares activos.';
            $this->volver();
        }

        $llamadoId = $this->llamados->crear([
            'usuario_id'  => $usuarioId,
            'creado_por'  => $_SESSION['usuario_id'],
            'motivo'      => $motivo,
            'descripcion' => $descripcion,
        ]);

        $this->auditoria->registrar(
            $_SESSION['usuario_id'],
            'crear_llamado_atencion',
            'llamados_atencion',
            $llamadoId,
            null,
            null,
            ['usuario_id' => $usuarioId, 'motivo' => $motivo]
        );

        try {
            $llamado = $this->llamados->getById($llamadoId);
            if ($llamado && !empty($llamado['titular_email'])) {
                $mailer = new EmailService();
                $html   = EmailService::renderPlantilla('llamado_atencion', [
                    'residente_nombre' => $llamado['titular_nombre'] . ' ' . $llamado['titular_apellido'],
                    'motivo'           => $motivo,
                    'descripcion'      => $descripcion,
                    'emisor_nombre'    => $_SESSION['usuario_nombre'],
                    'emisor_rol'       => ucfirst($_SESSION['usuario_rol'] ?? ''),
                    'fecha'            => date('Y-m-d'),
                    'base_url'         => BASE_URL,
                ]);
                $mailer->enviar($llamado['titular_email'], 'Llamado de atención – Habbit', $html);
            }
        } catch (\Throwable $e) {
            error_log('[Llamado atención] ' . $e->getMessage());
        }

        $_SESSION['success'] = 'Llamado de atención emitido y notificado al titular.';
        $this->volver();
    }

    // Al celador se le quitó el acceso completo al módulo: ni emite ni retira.
    public function retirar(): void {
        Auth::requerir(['administrador', 'convivencia']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $id      = (int) filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT);
        $llamado = $id ? $this->llamados->getById($id) : null;

        if (!$llamado || (int) $llamado['activo'] !== 1) {
            $_SESSION['error'] = 'Ese llamado de atención ya no está vigente.';
            $this->volver();
        }

        // Cualquiera de los roles autorizados puede retirarlo, no solo quien lo emitió
        $this->llamados->retirar($id, (int) $_SESSION['usuario_id']);

        $this->auditoria->registrar(
            $_SESSION['usuario_id'],
            'retirar_llamado_atencion',
            'llamados_atencion',
            $id,
            null,
            null,
            ['usuario_id' => (int) $llamado['usuario_id'], 'motivo' => $llamado['motivo']]
        );

        $_SESSION['success'] = 'Llamado de atención retirado.';
        $this->volver();
    }

    private function volver(): never {
        header('Location: ' . BASE_URL . self::DESTINO);
        exit;
    }
}
