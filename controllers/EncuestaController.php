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
        $fechaInicio = filter_input(INPUT_POST, 'fecha_inicio',FILTER_SANITIZE_SPECIAL_CHARS) ?? '';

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

        // Una programada necesita su fecha de publicación: el cron diario la activa ese día.
        $hoy = date('Y-m-d');
        if ($estado === 'programada') {
            $error = self::errorFechaPublicacion($fechaInicio, $fechaCierre);
            if ($error) {
                $_SESSION['error'] = $error;
                header('Location: ' . BASE_URL . 'views/administrador/encuestas.php');
                exit;
            }
        } else {
            $fechaInicio = $hoy;
        }

        try {
            $id = $this->em->crear([
                'titulo'       => $titulo,
                'pregunta'     => $pregunta,
                'tipo'         => $tipo,
                'estado'       => $estado,
                'destinatario' => $destinatario,
                'torre_id'     => $destinatario === 'torre' ? $torreId : null,
                'fecha_inicio' => $fechaInicio,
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

        // Una programada no se anuncia ahora: la publica y la avisa cron/diario.php en su fecha.
        $notificar = $estado === 'activa';
        $_SESSION['success'] = $notificar
            ? 'Encuesta creada exitosamente. Se está notificando por correo a los titulares.'
            : 'Encuesta programada: se publicará y se avisará a los titulares el '
              . date('d/m/Y', strtotime($fechaInicio)) . '.';

        if (!$notificar) {
            header('Location: ' . BASE_URL . 'views/administrador/encuestas.php?ver=' . $id);
            exit;
        }

        // Igual que la circular de noticias: se manda el redirect al navegador ANTES de los
        // correos, para que el admin no se quede esperando el envío.
        habbit_responder_y_continuar(BASE_URL . 'views/administrador/encuestas.php?ver=' . $id);
        habbit_notif_encuesta_nueva($this->em, $id);
        exit;
    }

    // Valida la fecha de publicación de una encuesta programada. Devuelve el mensaje de
    // error o null si sirve: tiene que ser una fecha real, posterior a hoy (para publicar
    // hoy se crea «Activa») y no posterior al cierre.
    private static function errorFechaPublicacion(string $fechaInicio, string $fechaCierre): ?string {
        $f = DateTime::createFromFormat('Y-m-d', $fechaInicio);
        if (!$f || $f->format('Y-m-d') !== $fechaInicio) {
            return 'Una encuesta programada necesita su fecha de publicación.';
        }
        if ($fechaInicio <= date('Y-m-d')) {
            return 'La fecha de publicación debe ser posterior a hoy. Para publicarla hoy, créala como «Activa».';
        }
        if ($fechaInicio > $fechaCierre) {
            return 'La fecha de publicación no puede ser posterior a la fecha de cierre.';
        }
        return null;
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
        $fechaInicio = filter_input(INPUT_POST, 'fecha_inicio',  FILTER_SANITIZE_SPECIAL_CHARS) ?? '';

        if (!$id || !$titulo || !$pregunta || !$fechaCierre) {
            $_SESSION['error'] = 'Datos incompletos.';
            header('Location: ' . BASE_URL . 'views/administrador/encuestas.php?ver=' . $id);
            exit;
        }

        $encuesta = $this->em->getById($id);
        $nuevoEstado = $estadoActiva ? 'activa' : 'cerrada';
        // Sigue programada: se puede mover su fecha de publicación (el formulario solo
        // manda el campo en ese caso).
        $nuevaFechaInicio = null;
        if ($encuesta && $encuesta['estado'] === 'programada' && $estadoActiva) {
            $nuevoEstado = 'programada';
            if ($fechaInicio !== '') {
                $error = self::errorFechaPublicacion($fechaInicio, $fechaCierre);
                if ($error) {
                    $_SESSION['error'] = $error;
                    header('Location: ' . BASE_URL . 'views/administrador/encuestas.php?ver=' . $id);
                    exit;
                }
                $nuevaFechaInicio = $fechaInicio;
            }
        }

        $this->em->actualizar($id, [
            'titulo'       => $titulo,
            'pregunta'     => $pregunta,
            'tipo'         => $tipo,
            'estado'       => $nuevoEstado,
            'destinatario' => $destinatario,
            'torre_id'     => $destinatario === 'torre' ? $torreId : null,
            'fecha_cierre' => $fechaCierre,
            'fecha_inicio' => $nuevaFechaInicio,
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
