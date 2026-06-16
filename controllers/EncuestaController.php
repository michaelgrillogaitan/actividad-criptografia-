<?php
require_once __DIR__ . '/../models/EncuestaModel.php';
require_once __DIR__ . '/../config/auth.php';

class EncuestaController {
    private EncuestaModel $em;

    public function __construct() {
        $this->em = new EncuestaModel();
    }

    public function crear(): void {
        Auth::requerir('administrador');
        Auth::verificarCsrf();

        $titulo      = trim(filter_input(INPUT_POST, 'titulo',      FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $pregunta    = trim(filter_input(INPUT_POST, 'pregunta',    FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $tipo        = filter_input(INPUT_POST, 'tipo',        FILTER_SANITIZE_SPECIAL_CHARS) ?? 'opcion_multiple';
        $estado      = filter_input(INPUT_POST, 'estado',      FILTER_SANITIZE_SPECIAL_CHARS) ?? 'activa';
        $destinatario= filter_input(INPUT_POST, 'destinatario',FILTER_SANITIZE_SPECIAL_CHARS) ?? 'todo';
        $torreId     = filter_input(INPUT_POST, 'torre_id',    FILTER_SANITIZE_NUMBER_INT)    ?: null;
        $fechaCierre = filter_input(INPUT_POST, 'fecha_cierre',FILTER_SANITIZE_SPECIAL_CHARS) ?? '';

        $tiposValidos = ['opcion_multiple', 'si_no', 'calificacion'];
        $estadosValidos = ['activa', 'programada'];
        if (!in_array($tipo,   $tiposValidos,   true)) { $tipo   = 'opcion_multiple'; }
        if (!in_array($estado, $estadosValidos, true)) { $estado = 'activa'; }
        if (!in_array($destinatario, ['todo','torre'], true)) { $destinatario = 'todo'; }

        if (!$titulo || !$pregunta || !$fechaCierre) {
            $_SESSION['error'] = 'Completa todos los campos obligatorios.';
            header('Location: ' . BASE_URL . 'views/administrador/encuestas.php');
            exit;
        }

        try {
            $id = $this->em->crear([
                'titulo'       => $titulo,
                'pregunta'     => $pregunta,
                'tipo'         => $tipo,
                'estado'       => $estado,
                'destinatario' => $destinatario,
                'torre_id'     => $destinatario === 'torre' ? $torreId : null,
                'fecha_inicio' => date('Y-m-d'),
                'fecha_cierre' => $fechaCierre,
            ]);

            $opciones = $_POST['opciones'] ?? [];
            foreach ($opciones as $op) {
                $op = trim((string)$op);
                if ($op !== '') { $this->em->agregarOpcion($id, $op); }
            }

            // Opciones por defecto si el admin no agregó ninguna
            if (empty(array_filter(array_map('trim', $opciones)))) {
                if ($tipo === 'si_no') {
                    $this->em->agregarOpcion($id, 'Sí');
                    $this->em->agregarOpcion($id, 'No');
                } elseif ($tipo === 'calificacion') {
                    foreach (['1', '2', '3', '4', '5'] as $v) {
                        $this->em->agregarOpcion($id, $v);
                    }
                }
            }
        } catch (PDOException $e) {
            $_SESSION['error'] = 'Error al guardar la encuesta: ' . $e->getMessage();
            header('Location: ' . BASE_URL . 'views/administrador/encuestas.php');
            exit;
        }

        $_SESSION['success'] = 'Encuesta creada exitosamente.';
        header('Location: ' . BASE_URL . 'views/administrador/encuestas.php?ver=' . $id);
        exit;
    }

    public function guardar(): void {
        Auth::requerir('administrador');
        Auth::verificarCsrf();

        $id          = (int)(filter_input(INPUT_POST, 'encuesta_id',  FILTER_SANITIZE_NUMBER_INT) ?? 0);
        $titulo      = trim(filter_input(INPUT_POST, 'titulo',        FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $pregunta    = trim(filter_input(INPUT_POST, 'pregunta',      FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $tipo        = filter_input(INPUT_POST, 'tipo',          FILTER_SANITIZE_SPECIAL_CHARS) ?? 'opcion_multiple';
        $destinatario= filter_input(INPUT_POST, 'destinatario',  FILTER_SANITIZE_SPECIAL_CHARS) ?? 'todo';
        $torreId     = filter_input(INPUT_POST, 'torre_id',      FILTER_SANITIZE_NUMBER_INT)    ?: null;
        $fechaCierre = filter_input(INPUT_POST, 'fecha_cierre',  FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
        $estadoActiva= ($_POST['estado_activa'] ?? '0') === '1';

        if (!$id || !$titulo || !$pregunta || !$fechaCierre) {
            $_SESSION['error'] = 'Datos incompletos.';
            header('Location: ' . BASE_URL . 'views/administrador/encuestas.php?ver=' . $id);
            exit;
        }

        $encuesta = $this->em->getById($id);
        $nuevoEstado = $estadoActiva ? 'activa' : 'cerrada';
        if ($encuesta && $encuesta['estado'] === 'programada' && $estadoActiva) {
            $nuevoEstado = 'programada';
        }

        $this->em->actualizar($id, [
            'titulo'       => $titulo,
            'pregunta'     => $pregunta,
            'tipo'         => $tipo,
            'estado'       => $nuevoEstado,
            'destinatario' => $destinatario,
            'torre_id'     => $destinatario === 'torre' ? $torreId : null,
            'fecha_cierre' => $fechaCierre,
        ]);

        $_SESSION['success'] = 'Encuesta actualizada correctamente.';
        header('Location: ' . BASE_URL . 'views/administrador/encuestas.php?ver=' . $id);
        exit;
    }

    public function cerrar(): void {
        Auth::requerir('administrador');
        Auth::verificarCsrf();

        $id = (int)(filter_input(INPUT_POST, 'encuesta_id', FILTER_SANITIZE_NUMBER_INT) ?? 0);
        if ($id) { $this->em->cerrar($id); }

        $_SESSION['success'] = 'Encuesta cerrada.';
        header('Location: ' . BASE_URL . 'views/administrador/encuestas.php');
        exit;
    }

    public function agregarOpcion(): void {
        Auth::requerir('administrador');
        Auth::verificarCsrf();

        $encuestaId = (int)(filter_input(INPUT_POST, 'encuesta_id', FILTER_SANITIZE_NUMBER_INT) ?? 0);
        $texto      = trim(filter_input(INPUT_POST, 'texto', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');

        if ($encuestaId && $texto !== '') {
            $this->em->agregarOpcion($encuestaId, $texto);
            $_SESSION['success'] = 'Opción agregada.';
        }

        header('Location: ' . BASE_URL . 'views/administrador/encuestas.php?ver=' . $encuestaId);
        exit;
    }

    public function eliminarOpcion(): void {
        Auth::requerir('administrador');
        Auth::verificarCsrf();

        $opcionId   = (int)(filter_input(INPUT_POST, 'opcion_id',   FILTER_SANITIZE_NUMBER_INT) ?? 0);
        $encuestaId = (int)(filter_input(INPUT_POST, 'encuesta_id', FILTER_SANITIZE_NUMBER_INT) ?? 0);

        if ($opcionId) { $this->em->eliminarOpcion($opcionId); }

        header('Location: ' . BASE_URL . 'views/administrador/encuestas.php?ver=' . $encuestaId);
        exit;
    }

    public function votar(): void {
        Auth::requerir('titular');
        Auth::verificarCsrf();

        $encuestaId = (int)(filter_input(INPUT_POST, 'encuesta_id', FILTER_SANITIZE_NUMBER_INT) ?? 0);
        $opcionId   = (int)(filter_input(INPUT_POST, 'opcion_id',   FILTER_SANITIZE_NUMBER_INT) ?? 0);
        $usuarioId  = (int) $_SESSION['usuario_id'];
        $anchor     = $encuestaId ? '#encuesta-' . $encuestaId : '';
        $base       = BASE_URL . 'views/titular/noticias.php';

        if (!$encuestaId || !$opcionId) {
            $_SESSION['error'] = 'Selecciona una opción antes de votar.';
            header('Location: ' . $base . $anchor);
            exit;
        }

        $encuesta = $this->em->getById($encuestaId);
        if (!$encuesta || $encuesta['estado'] !== 'activa') {
            $_SESSION['error'] = 'La encuesta no está disponible.';
            header('Location: ' . $base . $anchor);
            exit;
        }

        if ($this->em->yaVoto($encuestaId, $usuarioId)) {
            $_SESSION['error'] = 'Ya respondiste esta encuesta.';
            header('Location: ' . $base . $anchor);
            exit;
        }

        $this->em->votar($encuestaId, $opcionId, $usuarioId);
        $_SESSION['success_encuesta_' . $encuestaId] = true;
        header('Location: ' . $base . $anchor);
        exit;
    }
}
