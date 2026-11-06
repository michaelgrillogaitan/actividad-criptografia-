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

    // Eliminar una zona con sus puestos (solo administrador). El modelo se niega si hay
    // puestos asignados; cada eliminación queda en la auditoría.
    public function eliminarZona(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { $this->mostrar(); return; }
        Auth::verificarCsrf();

        $id  = (int) filter_input(INPUT_POST, 'zona_id', FILTER_SANITIZE_NUMBER_INT);
        $res = $this->pm->eliminarZona($id);
        if ($res['error']) {
            $_SESSION['error'] = $res['error'];
        } else {
            require_once __DIR__ . '/../models/AuditoriaModel.php';
            (new AuditoriaModel())->registrar((int) $_SESSION['usuario_id'], 'eliminar_zona_parqueadero', 'zonas_parqueadero', $id, null, null,
                ['zona' => $res['nombre'], 'puestos' => $res['puestos'], 'historial_conservado' => $res['conservada']]);
            $_SESSION['success'] = "Se eliminó la zona «{$res['nombre']}» con sus {$res['puestos']} puesto(s).";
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

        Auth::verificarCsrf();

        $tipo = filter_input(INPUT_POST, 'tipo', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
        if (!in_array($tipo, ['carro', 'moto'], true)) {
            header('Location: ' . BASE_URL . 'views/administrador/parqueaderos.php');
            exit;
        }
        // Mismo criterio con que la vista habilita el botón, por si el POST llega directo.
        if (empty($this->pm->getEstadisticas()[$tipo]['necesita_sorteo'])) {
            $_SESSION['error'] = 'El sorteo de ' . ($tipo === 'carro' ? 'carros' : 'motos')
                               . ' no está disponible: no hay zonas de ese tipo creadas o hay suficientes parqueaderos.';
            header('Location: ' . BASE_URL . 'views/administrador/parqueaderos.php');
            exit;
        }
        $res = $this->pm->ejecutarSorteo($tipo, $_SESSION['usuario_id']);
        $_SESSION['sorteo_resultado'] = $res;
        $n = count($res['asignados']);
        $_SESSION['success'] = "Sorteo de " . ($tipo === 'carro' ? 'carros' : 'motos') . ": {$n} parqueadero(s) asignado(s).";

        if ($n > 0) {
            $this->publicarNoticiaSorteo([$res]);
        }

        header('Location: ' . BASE_URL . 'views/administrador/parqueaderos.php');
        exit;
    }

    /**
     * Sorteo total: carros y motos de una sola vez. Publica **una** noticia y manda
     * **una** circular con los dos resultados juntos, en vez de las dos que saldrían
     * al ejecutar los sorteos por separado.
     */
    public function sortearTotal(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        // La vista ya deshabilita el botón; esto cubre un POST directo o una pantalla vieja.
        if (!$this->pm->sorteoTotalHabilitado()) {
            $_SESSION['error'] = 'El sorteo total solo está disponible cuando hacen falta los dos sorteos (carros y motos). '
                               . 'Hoy en al menos uno de los dos no hay zonas creadas o hay suficientes parqueaderos.';
            header('Location: ' . BASE_URL . 'views/administrador/parqueaderos.php');
            exit;
        }

        $resultados = [];
        $asignados  = [];
        $sinEspacio = [];
        foreach (['carro', 'moto'] as $tipo) {
            $res          = $this->pm->ejecutarSorteo($tipo, $_SESSION['usuario_id']);
            $resultados[] = $res;
            $asignados    = array_merge($asignados,  $res['asignados']);
            $sinEspacio   = array_merge($sinEspacio, $res['sin_espacio']);
        }

        // El panel de resultados de la vista espera un solo bloque.
        $_SESSION['sorteo_resultado'] = [
            'tipo'        => 'total',
            'asignados'   => $asignados,
            'sin_espacio' => $sinEspacio,
        ];
        $n = count($asignados);
        $_SESSION['success'] = "Sorteo total (carros y motos): {$n} parqueadero(s) asignado(s).";

        if ($n > 0) {
            $this->publicarNoticiaSorteo($resultados);
        }

        header('Location: ' . BASE_URL . 'views/administrador/parqueaderos.php');
        exit;
    }

    // Reporte imprimible: a qué apartamento pertenece cada puesto y con qué vehículo.
    public function reporte(): void {
        Auth::requerir('administrador');
        $filas = $this->pm->getReporteParqueaderos();

        // Mismo reporte en Excel real (.xlsx). El PDF se obtiene imprimiendo la vista.
        $formato = filter_input(INPUT_GET, 'format', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
        if ($formato === 'excel') {
            $this->descargarReporteExcel($filas);
            return;
        }

        include_once __DIR__ . '/../views/administrador/reporte_parqueaderos.php';
    }

    /** Descarga el inventario de parqueaderos en .xlsx (una fila por puesto). */
    private function descargarReporteExcel(array $filas): void {
        require_once __DIR__ . '/../services/XlsxWriter.php';

        $etiquetaVehiculo = fn(?string $t) => match ($t) {
            'carro' => 'Carro',
            'moto'  => 'Moto',
            'ambos' => 'Carro y moto',
            default => '—',
        };

        $xlsx = new XlsxWriter();
        $xlsx->addSheet('Parqueaderos');
        $xlsx->setColumnTypes([
            'string','string','string','string','string','string','string',
            'string','string','string','string','string','string',
        ]);
        $xlsx->addRow([
            'Zona', 'Tipo', 'Puesto', 'Estado', 'Torre', 'Apto', 'Titular',
            'Documento', 'Teléfono', 'Vehículo', 'Placa', 'Desde', 'Asignación',
        ], true);

        foreach ($filas as $f) {
            $ocupado = !empty($f['titular_nombre']);
            $xlsx->addRow([
                (string) $f['zona'],
                ucfirst((string) $f['tipo_zona']),
                (string) $f['puesto'],
                $ocupado ? 'Asignado' : 'Libre',
                $ocupado ? (string) ($f['torre'] ?? '') : '',
                $ocupado ? (string) ($f['apartamento'] ?? '') : '',
                $ocupado ? trim($f['titular_nombre'] . ' ' . $f['titular_apellido']) : '',
                $ocupado ? (string) ($f['documento_identidad'] ?? '') : '',
                $ocupado ? (string) ($f['telefono'] ?? '') : '',
                $ocupado ? $etiquetaVehiculo($f['tipo_vehiculo'] ?? null) : '',
                $ocupado ? (string) ($f['placa_vehiculo'] ?? '') : '',
                $ocupado && !empty($f['fecha_inicio']) ? date('d/m/Y', strtotime($f['fecha_inicio'])) : '',
                $ocupado ? ucfirst((string) ($f['tipo_asignacion'] ?? '')) : '',
            ]);
        }

        $xlsx->download('parqueaderos_' . date('Y-m-d') . '.xlsx');
    }

    /**
     * Publica el resultado del sorteo. Recibe una **lista** de resultados (uno por
     * tipo) y genera siempre UNA sola noticia y UNA sola circular: así el sorteo
     * total no avisa dos veces a los titulares.
     */
    private function publicarNoticiaSorteo(array $resultados): void {
        require_once __DIR__ . '/../models/NoticiaModel.php';
        $nm        = new NoticiaModel();
        $etiquetas = ['carro' => 'Carros', 'moto' => 'Motos'];

        $bloques = [];
        $tipos   = [];
        foreach ($resultados as $res) {
            if (empty($res['asignados'])) continue;   // un tipo sin asignaciones no se anuncia
            $etiqTipo = $etiquetas[$res['tipo']] ?? $res['tipo'];
            $tipos[]  = $etiqTipo;

            $lineas = [];
            foreach ($res['asignados'] as $a) {
                $torre    = $a['torre']       ?? '—';
                $apto     = $a['apartamento'] ?? '—';
                $lineas[] = "• Torre {$torre} – Apto {$apto} → {$a['puesto']}";
            }
            $bloques[] = $etiqTipo . ":\n" . implode("\n", $lineas);
        }
        if (!$bloques) return;

        $etiq      = implode(' y ', $tipos);
        $titulo    = "Resultado Sorteo de Parqueaderos — {$etiq}";
        $contenido = "Se realizó el sorteo de parqueaderos para {$etiq}. "
                   . "A continuación las asignaciones:\n\n"
                   . implode("\n\n", $bloques);

        $nm->crear($_SESSION['usuario_id'], $titulo, $contenido);

        // Notificar a titulares con notificaciones activas
        try {
            require_once __DIR__ . '/../services/EmailService.php';
            $titulares = $nm->getEmailsTitulares();
            if (!empty($titulares)) {
                ignore_user_abort(true);
                // Mismo HTML para todos: se arma una vez y sale en lote
                $html = EmailService::renderPlantilla('noticia_circular', [
                    'titulo'            => $titulo,
                    'contenido_noticia' => $contenido,
                    'fecha_publicacion' => date('Y-m-d'),
                    'autor_nombre'      => $_SESSION['usuario_nombre'],
                    'etiqueta'          => 'Parqueaderos',
                    'base_url'          => BASE_URL,
                ]);
                $correos = [];
                foreach ($titulares as $t) {
                    $correos[] = ['email' => $t['email'], 'asunto' => $titulo . ' – Habbit', 'html' => $html];
                }
                (new EmailService())->enviarLote($correos);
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
