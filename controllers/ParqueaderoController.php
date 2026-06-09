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
        include __DIR__ . '/../views/administrador/parqueaderos.php';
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
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;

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
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;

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
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;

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
        $nm    = new NoticiaModel();
        $etiq  = $tipo === 'carro' ? 'Carros' : 'Motos';
        $vNomb = ['carro' => 'Carro', 'moto' => 'Moto', 'ambos' => 'Carro y Moto'];

        $lineas = [];
        foreach ($res['asignados'] as $a) {
            $ubicacion = trim(($a['torre'] ?? '') . ' – Apto ' . ($a['apartamento'] ?? '—'), ' –');
            $vehiculo  = $vNomb[$a['tipo_vehiculo'] ?? ''] ?? ucfirst((string)$a['tipo_vehiculo']);
            $placa     = $a['placa'] ? " ({$a['placa']})" : '';
            $lineas[]  = "• {$ubicacion} | {$a['titular']} | {$vehiculo}{$placa} → {$a['puesto']}";
        }

        $titulo    = "🎉 Resultado Sorteo de Parqueaderos — {$etiq}";
        $contenido = "Se realizó el sorteo de parqueaderos para {$etiq}. "
                   . "A continuación los titulares asignados:\n\n"
                   . implode("\n", $lineas);

        $nm->crear($_SESSION['usuario_id'], $titulo, $contenido);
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
