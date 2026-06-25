<?php
require_once __DIR__ . '/../models/ParqueaderoModel.php';
require_once __DIR__ . '/../config/auth.php';

class ParqueaderoController {
    private ParqueaderoModel $pm;

    public function __construct() {
        $this->pm = new ParqueaderoModel();
    }

    public function mostrar(): void {
        Auth::requerir('administrador');
        $zonas     = $this->pm->getZonasConParqueaderos();
        $stats     = $this->pm->getEstadisticas();
        $titularesCarro = $this->pm->getTitularesParaAsignar('carro');
        $titularesMoto  = $this->pm->getTitularesParaAsignar('moto');
        $resultado = $_SESSION['sorteo_resultado'] ?? null;
        unset($_SESSION['sorteo_resultado']);
        include_once __DIR__ . '/../views/administrador/parqueaderos.php';
    }

    public function editarZona(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { $this->mostrar(); return; }
        Auth::verificarCsrf();

        $id     = (int) filter_input(INPUT_POST, 'zona_id', FILTER_SANITIZE_NUMBER_INT);
        $nombre = trim(filter_input(INPUT_POST, 'nombre',  FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $tipo   = filter_input(INPUT_POST, 'tipo',   FILTER_SANITIZE_SPECIAL_CHARS) ?? '';

        $nuevoTotal = filter_input(INPUT_POST, 'nuevo_total', FILTER_SANITIZE_NUMBER_INT);
        $nuevoTotal = ($nuevoTotal !== null && $nuevoTotal !== '') ? (int)$nuevoTotal : null;

        if (!$id || !$nombre || !in_array($tipo, ['carro', 'moto'], true)) {
            $_SESSION['error'] = 'Datos inválidos. Nombre y tipo son obligatorios.';
        } else {
            $this->pm->editarZona($id, $nombre, $tipo, $nuevoTotal);
            $_SESSION['success'] = "Zona «{$nombre}» actualizada correctamente.";
        }
        header('Location: ' . BASE_URL . 'views/administrador/parqueaderos.php');
        exit;
    }

    public function crearZona(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { $this->mostrar(); return; }

        $nombre   = trim(filter_input(INPUT_POST, 'nombre',   FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $tipo     = filter_input(INPUT_POST, 'tipo',     FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
        $cantidad = (int) filter_input(INPUT_POST, 'cantidad', FILTER_SANITIZE_NUMBER_INT);

        if (!$nombre || !in_array($tipo, ['carro', 'moto'], true)) {
            $_SESSION['error'] = 'Nombre y tipo son obligatorios.';
        } else {
            $this->pm->crearZona($nombre, $tipo, max(0, $cantidad));
            $msg = "Zona «{$nombre}» creada";
            $_SESSION['success'] = $cantidad > 0 ? $msg . " con {$cantidad} parqueadero(s)." : $msg . '.';
        }
        header('Location: ' . BASE_URL . 'views/administrador/parqueaderos.php');
        exit;
    }

    public function crearParqueadero(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { $this->mostrar(); return; }

        $zonaId = (int) filter_input(INPUT_POST, 'zona_id', FILTER_SANITIZE_NUMBER_INT);
        $numero = trim(filter_input(INPUT_POST, 'numero',  FILTER_SANITIZE_SPECIAL_CHARS) ?? '');

        if (!$zonaId || $numero === '') {
            $_SESSION['error'] = 'Zona y número son obligatorios.';
        } else {
            $this->pm->crearParqueadero($zonaId, $numero);
            $_SESSION['success'] = "Parqueadero #{$numero} agregado.";
        }
        header('Location: ' . BASE_URL . 'views/administrador/parqueaderos.php');
        exit;
    }

    public function asignar(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }

        $parqueaderoId = (int) filter_input(INPUT_POST, 'parqueadero_id', FILTER_SANITIZE_NUMBER_INT);
        $usuarioId     = (int) filter_input(INPUT_POST, 'usuario_id',     FILTER_SANITIZE_NUMBER_INT);

        if ($parqueaderoId && $usuarioId) {
            $this->pm->asignar($parqueaderoId, $usuarioId, $_SESSION['usuario_id']);
            $_SESSION['success'] = 'Parqueadero asignado correctamente.';
        }
        header('Location: ' . BASE_URL . 'views/administrador/parqueaderos.php');
        exit;
    }

    public function desasignar(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }

        $parqueaderoId = (int) filter_input(INPUT_POST, 'parqueadero_id', FILTER_SANITIZE_NUMBER_INT);
        if ($parqueaderoId) {
            $this->pm->desasignar($parqueaderoId);
            $_SESSION['success'] = 'Asignación liberada.';
        }
        header('Location: ' . BASE_URL . 'views/administrador/parqueaderos.php');
        exit;
    }

    public function sortear(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }

        $tipo = filter_input(INPUT_POST, 'tipo', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
        if (!in_array($tipo, ['carro', 'moto'], true)) {
            header('Location: ' . BASE_URL . 'views/administrador/parqueaderos.php');
            exit;
        }
        $res = $this->pm->ejecutarSorteo($tipo, $_SESSION['usuario_id']);
        $_SESSION['sorteo_resultado'] = $res;
        $n = count($res['asignados']);
        $_SESSION['success'] = "Sorteo de " . ($tipo === 'carro' ? 'carros' : 'motos') . ": {$n} parqueadero(s) asignado(s).";

        if ($n > 0) {
            $this->publicarNoticiaSorteo($res, $tipo);
        }

        header('Location: ' . BASE_URL . 'views/administrador/parqueaderos.php');
        exit;
    }

    private function publicarNoticiaSorteo(array $res, string $tipo): void {
        require_once __DIR__ . '/../models/NoticiaModel.php';
        $nm   = new NoticiaModel();
        $etiq = $tipo === 'carro' ? 'Carros' : 'Motos';

        $lineas = [];
        foreach ($res['asignados'] as $a) {
            $torre    = $a['torre']       ?? '—';
            $apto     = $a['apartamento'] ?? '—';
            $lineas[] = "• Torre {$torre} – Apto {$apto} → {$a['puesto']}";
        }

        $titulo    = "Resultado Sorteo de Parqueaderos — {$etiq}";
        $contenido = "Se realizó el sorteo de parqueaderos para {$etiq}. "
                   . "A continuación las asignaciones:\n\n"
                   . implode("\n", $lineas);

        $nm->crear($_SESSION['usuario_id'], $titulo, $contenido);

        // Notificar a titulares con notificaciones activas
        try {
            require_once __DIR__ . '/../services/EmailService.php';
            $titulares = $nm->getEmailsTitulares();
            if (!empty($titulares)) {
                ignore_user_abort(true);
                $mailer = new EmailService();
                foreach ($titulares as $t) {
                    $html = EmailService::renderPlantilla('noticia_circular', [
                        'titulo'            => $titulo,
                        'contenido_noticia' => $contenido,
                        'fecha_publicacion' => date('Y-m-d'),
                        'autor_nombre'      => $_SESSION['usuario_nombre'],
                        'etiqueta'          => 'Parqueaderos',
                        'base_url'          => BASE_URL,
                    ]);
                    $mailer->enviar($t['email'], $titulo . ' – Habbit', $html);
                }
            }
        } catch (\Throwable $e) {
            error_log('[Sorteo email] ' . $e->getMessage());
        }
    }

    public function actualizarVehiculo(): void {
        Auth::requerir('titular');
        $tipo = filter_input(INPUT_POST, 'tipo_vehiculo', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'ninguno';
        $this->pm->actualizarTipoVehiculo((int) $_SESSION['usuario_id'], $tipo);
        $_SESSION['success'] = 'Información de vehículo actualizada.';
        header('Location: ' . BASE_URL . 'views/perfil.php');
        exit;
    }
}
