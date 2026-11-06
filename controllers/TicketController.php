<?php
require_once __DIR__ . '/../models/TicketModel.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../services/EmailService.php';

class TicketController {
    private TicketModel $tickets;

    public function __construct() {
        $this->tickets = new TicketModel();
    }

    public function crear(): void {
        Auth::requerir(['titular', 'celador']);
        $categorias = $this->tickets->getCategorias($_SESSION['usuario_rol'] ?? '');

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Auth::verificarCsrf();

            $categoriaId = (int) filter_input(INPUT_POST, 'categoria_id', FILTER_SANITIZE_NUMBER_INT);
            $categoria   = $this->tickets->getCategoriaPorId($categoriaId);

            if (!$categoria) {
                $_SESSION['error'] = 'Selecciona una categoría válida.';
                header('Location: ' . BASE_URL . 'views/celador/crear_ticket.php');
                exit;
            }

            $evidenciaUrl = $this->subirEvidencia();

            $aptoPost             = (int) filter_input(INPUT_POST, 'apartamento_id', FILTER_SANITIZE_NUMBER_INT);
            $apartamentoImplicado = ($aptoPost > 0 && $this->tickets->existeApartamento($aptoPost))
                                  ? $aptoPost
                                  : null;

            $data = [
                'creado_por'             => $_SESSION['usuario_id'],
                'categoria_id'           => $categoriaId,
                'titulo'                 => filter_input(INPUT_POST, 'titulo',      FILTER_SANITIZE_SPECIAL_CHARS),
                'descripcion'            => filter_input(INPUT_POST, 'descripcion', FILTER_SANITIZE_SPECIAL_CHARS),
                'prioridad'              => $categoria['criticidad'],
                'destino_rol'            => $categoria['destino_rol'],
                'visible_admin_exencion' => (int) $categoria['exencion_admin'],
                'evidencia_url'          => $evidenciaUrl,
                // «Posible implicado»: apartamento señalado en el reporte. Opcional, y lo
                // ofrecen los formularios del celador y del titular. Se valida contra la BD
                // para que un id manipulado en el POST no entre.
                'apartamento_id'         => $apartamentoImplicado,
            ];

            $ticketId = $this->tickets->crear($data);

            // Las solicitudes de ingreso de trasteo se resuelven con un código que
            // valida el celador en portería: se les crea su autorización pendiente.
            if ($categoriaId === $this->tickets->getIdCategoriaTrasteo()) {
                require_once __DIR__ . '/../models/TrasteoModel.php';
                (new TrasteoModel())->crear($ticketId, (int) $_SESSION['usuario_id']);
            }

            $_SESSION['success'] = 'Solicitud creada exitosamente.';

            // Email al rol responsable (administrador / contador / convivencia)
            try {
                $db = Database::getConnection();

                $rolesDestino = [$data['destino_rol']];
                if ($data['destino_rol'] === 'convivencia' && $data['visible_admin_exencion']) {
                    $rolesDestino[] = 'administrador';
                }

                $placeholders = implode(',', array_fill(0, count($rolesDestino), '?'));
                $destinatarios = $db->prepare(
                    "SELECT u.email, u.nombre FROM usuarios u
                     JOIN roles r ON r.id = u.rol_id AND r.nombre IN ($placeholders)
                     WHERE u.activo = 1 AND u.email IS NOT NULL AND u.email != ''"
                );
                $destinatarios->execute($rolesDestino);
                $destinatarios = $destinatarios->fetchAll(PDO::FETCH_ASSOC);

                $mailer = new EmailService();

                foreach ($destinatarios as $dest) {
                    $html = EmailService::renderPlantilla('ticket_nueva_solicitud', [
                        'admin_nombre'   => $dest['nombre'],
                        'creador_nombre' => $_SESSION['usuario_nombre'],
                        'creador_rol'    => ucfirst($_SESSION['usuario_rol'] ?? ''),
                        'ticket_id'      => $ticketId,
                        'titulo'         => $data['titulo'],
                        'descripcion'    => $data['descripcion'],
                        'categoria'      => $categoria['nombre'],
                        'prioridad'      => $data['prioridad'],
                        'fecha_creacion' => date('Y-m-d H:i:s'),
                        'base_url'       => BASE_URL,
                    ]);
                    $mailer->enviar($dest['email'], 'Nueva solicitud #' . $ticketId . ' – Habbit', $html);
                }

                // Email de confirmación al creador (titular o celador) — sin prioridad, el creador no la ve
                $stmtCreador = $db->prepare("SELECT email FROM usuarios WHERE id = ?");
                $stmtCreador->execute([$data['creado_por']]);
                $emailCreador = $stmtCreador->fetchColumn();
                if ($emailCreador) {
                    $html = EmailService::renderPlantilla('ticket_confirmacion', [
                        'residente_nombre' => $_SESSION['usuario_nombre'],
                        'ticket_id'        => $ticketId,
                        'titulo'           => $data['titulo'],
                        'descripcion'      => $data['descripcion'],
                        'categoria'        => $categoria['nombre'],
                        'fecha_creacion'   => date('Y-m-d H:i:s'),
                        'base_url'         => BASE_URL,
                    ]);
                    $mailer->enviar($emailCreador, 'Solicitud #' . $ticketId . ' radicada – Habbit', $html);
                }
            } catch (\Throwable) {}

            $destino = ($_SESSION['usuario_rol'] === 'titular')
                ? BASE_URL . 'views/titular/mis_tickets.php'
                : BASE_URL . 'views/celador/mis_tickets.php';
            header('Location: ' . $destino);
            exit;
        }

        include_once __DIR__ . '/../views/celador/crear_ticket.php';
    }

    public function lista(): void {
        Auth::requerir('administrador');
        $filtros = [
            'estado'      => filter_input(INPUT_GET, 'estado',      FILTER_SANITIZE_SPECIAL_CHARS),
            'prioridad'   => filter_input(INPUT_GET, 'prioridad',   FILTER_SANITIZE_SPECIAL_CHARS),
            'rol_creador' => filter_input(INPUT_GET, 'rol_creador', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'titular',
        ];
        $tickets = $this->tickets->getParaAdministrador($filtros);
        include_once __DIR__ . '/../views/administrador/tickets.php';
    }

    public function listaContador(): void {
        Auth::requerir('contador');
        $filtros = [
            'estado'    => filter_input(INPUT_GET, 'estado',    FILTER_SANITIZE_SPECIAL_CHARS),
            'prioridad' => filter_input(INPUT_GET, 'prioridad', FILTER_SANITIZE_SPECIAL_CHARS),
        ];
        $tickets = $this->tickets->getParaContador($filtros);
        include_once __DIR__ . '/../views/contador/tickets.php';
    }

    public function listaConvivencia(): void {
        Auth::requerir('convivencia');
        $filtros = [
            'estado'   => filter_input(INPUT_GET, 'estado',   FILTER_SANITIZE_SPECIAL_CHARS),
            'prioridad'=> filter_input(INPUT_GET, 'prioridad', FILTER_SANITIZE_SPECIAL_CHARS),
        ];
        $tickets = $this->tickets->getParaConvivencia($filtros);
        include_once __DIR__ . '/../views/convivencia/tickets.php';
    }

    /**
     * Determina si un rol de staff puede cambiar el estado / gestionar un ticket dado su enrutamiento actual.
     */
    private function puedeGestionar(array $ticket, string $rol): bool {
        return match ($rol) {
            'administrador' => $ticket['destino_rol'] === 'administrador' || (int) $ticket['escalado_admin'] === 1,
            'contador'      => $ticket['destino_rol'] === 'contador',
            'convivencia'   => $ticket['destino_rol'] === 'convivencia' && (int) $ticket['escalado_admin'] === 0,
            default         => false,
        };
    }

    /**
     * Qué rol de staff alcanza a ver los documentos de un ticket, según su enrutamiento:
     * el mismo criterio con el que ese ticket aparece en su listado.
     */
    private function puedeVerDocumentos(array $ticket, string $rol): bool {
        return match ($rol) {
            'administrador' => $ticket['destino_rol'] === 'administrador'
                               || (int) $ticket['escalado_admin'] === 1
                               || (int) $ticket['visible_admin_exencion'] === 1,
            'convivencia'   => $ticket['destino_rol'] === 'convivencia',
            'contador'      => $ticket['destino_rol'] === 'contador',
            default         => false,
        };
    }

    /**
     * Acceso a UN documento concreto, que depende de a quién va dirigido:
     *  - 'interno' (administrador / convivencia) → comprobante del proceso, nunca sale del staff.
     *  - 'titular' (contador)                    → dirigido a quien radicó la solicitud, que sí lo descarga.
     */
    private function puedeVerDocumento(array $ticket, array $doc, string $rol): bool {
        $paraTitular = ($doc['visibilidad'] ?? 'interno') === 'titular';

        // El autor de la solicitud solo alcanza los documentos marcados para él
        if (in_array($rol, ['titular', 'celador'], true)) {
            return $paraTitular && (int) $ticket['creado_por'] === (int) ($_SESSION['usuario_id'] ?? 0);
        }
        return $this->puedeVerDocumentos($ticket, $rol);
    }

    /**
     * A quién va dirigido lo que sube cada rol: el contador le entrega documentos al
     * propietario; administrador y convivencia dejan comprobantes internos del proceso.
     */
    private function visibilidadSegunRol(string $rol): string {
        return $rol === 'contador' ? 'titular' : 'interno';
    }

    /**
     * Quién puede ADJUNTAR/eliminar documentos y cambiar el implicado: **solo quien
     * gestiona el caso** (el mismo criterio de puedeGestionar()). El admin ve en
     * solo lectura lo de Convivencia en curso y las exenciones de Contaduría: ahí
     * no toca nada hasta que Convivencia reenvíe el caso (escalado_admin = 1).
     */
    private function puedeAdjuntarDocumento(array $ticket, string $rol): bool {
        if (!in_array($rol, ['administrador', 'convivencia', 'contador'], true)) return false;
        return $this->puedeGestionar($ticket, $rol);
    }

    // El rol interno ingeniero opera como administrador en todo el módulo de tickets
    private function rolStaff(): string {
        $rol = $_SESSION['usuario_rol'] ?? '';
        return $rol === 'ingeniero' ? 'administrador' : $rol;
    }

    private function destinoStaff(string $rol): string {
        return match ($rol) {
            'convivencia' => BASE_URL . 'views/convivencia/tickets.php',
            'contador'    => BASE_URL . 'views/contador/tickets.php',
            default       => BASE_URL . 'views/administrador/tickets.php',
        };
    }

    public function actualizarEstado(): void {
        Auth::requerir(['administrador', 'convivencia', 'contador']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $ticketId = (int) filter_input(INPUT_POST, 'ticket_id', FILTER_SANITIZE_NUMBER_INT);
        $estado   = filter_input(INPUT_POST, 'estado', FILTER_SANITIZE_SPECIAL_CHARS);
        // El rol interno «ingeniero» opera como administrador en todo el módulo: si la
        // sesión es de ingeniero, con el rol crudo puedeGestionar() no lo reconocía y
        // rechazaba el cambio de estado («No tienes permiso…») aunque la vista se lo
        // permitiera. Todos los gates de staff van con rolStaff().
        $rol      = $this->rolStaff();

        $ticket = $this->tickets->getConPropietario($ticketId);

        // Las solicitudes de ingreso de trasteo NO usan el ciclo de estados: se
        // resuelven únicamente con Autorizar / No autorizar en routes/trasteos.php.
        if ($ticket && (int) $ticket['categoria_id'] === $this->tickets->getIdCategoriaTrasteo()) {
            $_SESSION['error'] = 'Las solicitudes de ingreso de trasteo se resuelven con «Autorizar» o «No autorizar».';
            header('Location: ' . $this->destinoStaff($rol));
            exit;
        }

        // Un caso de Convivencia ya escalado lo gestiona el Admin, pero con SU propio
        // ciclo (En Revisión / En Trámite / Tramitado) y sobre la columna `estado_admin`.
        // El `estado` de Convivencia queda congelado como historial del caso.
        $esEscalado = $ticket
                   && $ticket['destino_rol'] === 'convivencia'
                   && (int) $ticket['escalado_admin'] === 1;
        $pistaAdmin = $esEscalado && $this->rolStaff() === 'administrador';

        $estados = match (true) {
            $pistaAdmin                                          => habbit_estados_administrador(),
            ($ticket && $ticket['destino_rol'] === 'convivencia') => habbit_estados_convivencia(),
            ($ticket && $ticket['destino_rol'] === 'administrador') => habbit_estados_administrador(),
            default                                              => ['abierto', 'en_proceso', 'cerrado'],
        };

        if ($ticket && in_array($estado, $estados, true) && $this->puedeGestionar($ticket, $rol)) {
            if ($pistaAdmin) {
                $this->tickets->cambiarEstadoAdmin($ticketId, $estado, $_SESSION['usuario_id']);
            } else {
                $this->tickets->cambiarEstado($ticketId, $estado, $_SESSION['usuario_id']);
            }
        } else {
            $_SESSION['error'] = 'No tienes permiso para cambiar el estado de esta solicitud.';
        }

        $destino = match ($rol) {
            'convivencia' => BASE_URL . 'views/convivencia/tickets.php',
            'contador'    => BASE_URL . 'views/contador/tickets.php',
            default       => BASE_URL . 'views/administrador/tickets.php',
        };
        header('Location: ' . $destino);
        exit;
    }

    public function agregarCategoriaTicket(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $nombre = trim(filter_input(INPUT_POST, 'nombre_categoria', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $rol    = filter_input(INPUT_POST, 'rol_categoria', FILTER_SANITIZE_SPECIAL_CHARS);

        if (!$nombre || !in_array($rol, ['titular', 'celador'], true)) {
            $_SESSION['error'] = 'Datos inválidos para la nueva categoría.';
            header('Location: ' . BASE_URL . 'views/administrador/tickets.php');
            exit;
        }

        $this->tickets->agregarCategoria($nombre, $rol);
        $_SESSION['success'] = 'Categoría "' . htmlspecialchars($nombre) . '" agregada.';
        header('Location: ' . BASE_URL . 'views/administrador/tickets.php?rol_creador=' . $rol);
        exit;
    }

    public function escalarAdmin(): void {
        Auth::requerir('convivencia');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $ticketId = (int) filter_input(INPUT_POST, 'ticket_id', FILTER_SANITIZE_NUMBER_INT);
        if ($ticketId) {
            $this->tickets->escalarAAdmin($ticketId);
            $_SESSION['success'] = 'La solicitud fue reenviada al Administrador.';

            try {
                $ticket = $this->tickets->getConPropietario($ticketId);
                if ($ticket) {
                    $db     = Database::getConnection();
                    $admins = $db->query(
                        "SELECT u.email, u.nombre FROM usuarios u
                         JOIN roles r ON r.id = u.rol_id AND r.nombre = 'administrador'
                         WHERE u.activo = 1 AND u.email IS NOT NULL AND u.email != ''"
                    )->fetchAll(PDO::FETCH_ASSOC);

                    $mailer = new EmailService();
                    foreach ($admins as $admin) {
                        $html = EmailService::renderPlantilla('ticket_nueva_solicitud', [
                            'admin_nombre'   => $admin['nombre'],
                            'creador_nombre' => $ticket['owner_nombre'] . ' ' . $ticket['owner_apellido'],
                            'creador_rol'    => 'Convivencia (reenviado)',
                            'ticket_id'      => $ticket['id'],
                            'titulo'         => $ticket['titulo'],
                            'descripcion'    => $ticket['descripcion'],
                            'categoria'      => $ticket['categoria_nombre'],
                            'prioridad'      => $ticket['prioridad'],
                            'fecha_creacion' => date('Y-m-d H:i:s'),
                            'base_url'       => BASE_URL,
                        ]);
                        $mailer->enviar($admin['email'], 'Caso escalado #' . $ticket['id'] . ' – Habbit', $html);
                    }
                }
            } catch (\Throwable) {}
        }
        header('Location: ' . BASE_URL . 'views/convivencia/tickets.php');
        exit;
    }

    /**
     * «Posible implicado»: el staff lo corrige, lo pone si no lo señalaron o lo quita
     * (apartamento_id vacío).
     *
     * En los reportes del celador lo cambia cualquiera de los tres roles que gestionan
     * casos; en las solicitudes del titular, solo Administración y Convivencia. Siempre
     * con la misma regla de responder() y de adjuntar documentos. Convivencia lo pierde
     * al escalar el caso.
     */
    public function actualizarImplicado(): void {
        Auth::requerir(['administrador', 'convivencia', 'contador']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $rol      = $this->rolStaff();
        $ticketId = (int) filter_input(INPUT_POST, 'ticket_id',      FILTER_SANITIZE_NUMBER_INT);
        $aptoPost = (int) filter_input(INPUT_POST, 'apartamento_id', FILTER_SANITIZE_NUMBER_INT);
        $nuevo    = $aptoPost > 0 ? $aptoPost : null;

        $caso       = $ticketId ? $this->tickets->getCaso($ticketId) : false;
        $actual     = ($caso && !empty($caso['apartamento_id'])) ? (int) $caso['apartamento_id'] : null;
        $creadorRol = $caso['creador_rol'] ?? '';

        // Los reportes del celador viven en la pestaña «Celadores» del administrador; las
        // solicitudes del titular, en la pestaña por defecto («Residentes»).
        $destino = $this->destinoStaff($rol);
        if ($rol === 'administrador') {
            $destino .= '?rol_creador=' . ($creadorRol === 'celador' ? 'celador' : 'titular');
        }

        // El celador y el titular pueden señalar el implicado al radicar. El staff lo puede
        // corregir: en los reportes del celador, los tres roles que gestionan casos; en las
        // solicitudes del titular, solo Administración y Convivencia.
        $puedeRol = $creadorRol === 'celador'
                 || ($creadorRol === 'titular' && in_array($rol, ['administrador', 'convivencia'], true));

        if (!$caso || !$puedeRol || !$this->puedeAdjuntarDocumento($caso, $rol)) {
            $_SESSION['error'] = 'No puedes cambiar el posible implicado de esta solicitud.';
        } elseif ($nuevo === $actual) {
            $_SESSION['success'] = 'El posible implicado no cambió.';
        } elseif ($nuevo !== null && !$this->tickets->existeApartamento($nuevo)) {
            // Se valida contra la BD, igual que al crear: un id manipulado en el POST no entra.
            $_SESSION['error'] = 'El apartamento seleccionado no existe.';
        } else {
            $this->tickets->actualizarImplicado($ticketId, $nuevo);

            // Señalar una unidad en un reporte es delicado: queda quién lo cambió, de cuál a cuál.
            $rotulo  = fn($c) => !empty($c['implicado_apto'])
                ? trim(($c['implicado_torre'] ?? '') . ' - Apto ' . $c['implicado_apto'])
                : null;
            $despues = $this->tickets->getCaso($ticketId);
            require_once __DIR__ . '/../models/AuditoriaModel.php';
            (new AuditoriaModel())->registrar(
                (int) $_SESSION['usuario_id'], 'editar_implicado_ticket', 'tickets', $ticketId, null, null,
                ['antes' => $rotulo($caso), 'despues' => $despues ? $rotulo($despues) : null]
            );

            $_SESSION['success'] = $nuevo === null
                ? 'Se quitó el posible implicado de la solicitud.'
                : 'Posible implicado actualizado.';
        }

        header('Location: ' . $destino);
        exit;
    }

    /**
     * Medidas aplicadas a una solicitud (checklist). **Solo el Administrador.**
     * Llega la lista completa de lo marcado; lo que no venga se desmarca.
     */
    public function actualizarMedidas(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $ticketId = (int) filter_input(INPUT_POST, 'ticket_id', FILTER_SANITIZE_NUMBER_INT);

        // medidas[] es un arreglo: filter_input no lo maneja bien, se toma de $_POST
        // y se filtra contra el catálogo, así que un valor inventado no entra.
        $validas   = array_keys(habbit_medidas_solicitud());
        $recibidas = is_array($_POST['medidas'] ?? null) ? $_POST['medidas'] : [];
        $medidas   = array_values(array_intersect(array_map('strval', $recibidas), $validas));

        $ticket = $this->tickets->getConPropietario($ticketId);
        // Solo quien gestiona el caso marca medidas. El admin ve en solo lectura lo que
        // está en ruedo de Convivencia (o exenciiones de Contaduría): ahí no puede tocar nada.
        if (!$ticket || !$this->puedeGestionar($ticket, $this->rolStaff())) {
            $_SESSION['error'] = 'No tienes permiso para modificar las medidas de esta solicitud.';
        } else {
            $this->tickets->guardarMedidas($ticketId, $medidas, $_SESSION['usuario_id']);
            $_SESSION['success'] = 'Medidas actualizadas.';
        }

        header('Location: ' . BASE_URL . 'views/administrador/tickets.php');
        exit;
    }

    /**
     * Nota interna sobre una solicitud. Solo administrador y convivencia
     * (más ingeniero, que opera como administrador) pueden escribirlas y leerlas.
     *
     * A diferencia de responder(), NO envía correo a quien radicó la solicitud:
     * es una conversación privada del staff sobre el caso.
     */
    public function comentarioInterno(): void {
        Auth::requerir(['administrador', 'convivencia']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $ticketId = (int) filter_input(INPUT_POST, 'ticket_id', FILTER_SANITIZE_NUMBER_INT);
        $nota     = trim(filter_input(INPUT_POST, 'comentario', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $rol      = $this->rolStaff();

        $destino = $rol === 'convivencia'
            ? BASE_URL . 'views/convivencia/tickets.php'
            : BASE_URL . 'views/administrador/tickets.php';

        $ticket = $this->tickets->getConPropietario($ticketId);

        // Escribir una nota ya es modificar el caso: solo quien lo gestiona (el mismo
        // criterio de puedeGestionar()). Si el admin lo tiene abierto como «solo
        // lectura» (solicitud de Convivencia en curso o exención de Contaduría), no
        // puede anotarlo. VER las notas sigue regido por puedeVerDocumentos().
        if (!$ticket || !$this->puedeGestionar($ticket, $rol)) {
            $_SESSION['error'] = 'No tienes permiso para anotar esta solicitud.';
        } elseif ($nota === '') {
            $_SESSION['error'] = 'La nota interna no puede estar vacía.';
        } else {
            $this->tickets->agregarComentario($ticketId, $_SESSION['usuario_id'], $nota, true);
            $_SESSION['success'] = 'Nota interna guardada.';
        }

        header('Location: ' . $destino);
        exit;
    }

    public function responder(): void {
        Auth::requerir(['administrador', 'convivencia', 'contador', 'titular', 'celador']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $ticketId   = (int) filter_input(INPUT_POST, 'ticket_id',  FILTER_SANITIZE_NUMBER_INT);
        $comentario = trim(filter_input(INPUT_POST, 'comentario',  FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $rol        = $_SESSION['usuario_rol'];
        // El ingeniero pasa por la puerta de administrador (Auth::requerir), pero en la
        // validación de la solicitud debe ser tratado como administrador; con el rol
        // crudo se saltaba / fallaba el gate del staff.
        $rolStaff   = $this->rolStaff();

        if (in_array($rol, ['titular', 'celador'], true)
            && !$this->tickets->perteneceAUsuario($ticketId, $_SESSION['usuario_id'])) {
            $destinoCreador = $rol === 'titular'
                ? BASE_URL . 'views/titular/mis_tickets.php'
                : BASE_URL . 'views/celador/mis_tickets.php';
            header('Location: ' . $destinoCreador);
            exit;
        }

        if (in_array($rolStaff, ['administrador', 'contador', 'convivencia'], true)) {
            $ticket = $this->tickets->getConPropietario($ticketId);
            // Solo quien gestiona el caso responde: el admin responde sus solicitudes y
            // las reenviadas por Convivencia; lo demás lo ve solo en lectura.
            if (!$ticket || !$this->puedeGestionar($ticket, $rolStaff)) {
                $_SESSION['error'] = 'No tienes permiso para responder esta solicitud.';
                $destinoSinPermiso = match ($rol) {
                    'convivencia' => BASE_URL . 'views/convivencia/tickets.php',
                    'contador'    => BASE_URL . 'views/contador/tickets.php',
                    default       => BASE_URL . 'views/administrador/tickets.php',
                };
                header('Location: ' . $destinoSinPermiso);
                exit;
            }
        }

        if ($ticketId && $comentario !== '') {
            $this->tickets->agregarComentario($ticketId, $_SESSION['usuario_id'], $comentario);
            $_SESSION['success'] = 'Respuesta enviada.';

            // Email al creador solo cuando responde un rol de staff, no cuando comenta el propio creador
            if (!in_array($rol, ['titular', 'celador'], true)) {
                try {
                    $ticket = $this->tickets->getConPropietario($ticketId);
                    if ($ticket && !empty($ticket['owner_email'])) {
                        $mailer = new EmailService();
                        $html   = EmailService::renderPlantilla('ticket_respuesta', [
                            'residente_nombre' => $ticket['owner_nombre'],
                            'ticket_id'        => $ticket['id'],
                            'titulo_ticket'    => $ticket['titulo'],
                            'respuesta_admin'  => $comentario,
                            'estado_nuevo'     => $ticket['estado'],
                            'admin_nombre'     => $_SESSION['usuario_nombre'],
                            'fecha_respuesta'  => date('Y-m-d H:i:s'),
                            'base_url'         => BASE_URL,
                        ]);
                        $mailer->enviar(
                            $ticket['owner_email'],
                            'Respuesta a tu solicitud #' . $ticket['id'] . ' – Habbit',
                            $html
                        );
                    }
                } catch (\Throwable) {}
            }
        }

        $destino = match ($rol) {
            'titular'     => BASE_URL . 'views/titular/mis_tickets.php',
            'celador'     => BASE_URL . 'views/celador/mis_tickets.php',
            'convivencia' => BASE_URL . 'views/convivencia/tickets.php',
            'contador'    => BASE_URL . 'views/contador/tickets.php',
            default       => BASE_URL . 'views/administrador/tickets.php',
        };
        header('Location: ' . $destino);
        exit;
    }

    /* ═══ Documentos de proceso (comprobantes) ═══════════════════════════ */

    // Extensiones aceptadas y los MIME que libmagic suele devolver para cada una.
    // Los ZIP/OLE genéricos aparecen porque .docx es un zip y .doc un contenedor OLE.
    private const DOC_MIMES = [
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword', 'application/vnd.ms-office',
                   'application/x-ole-storage', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                   'application/zip', 'application/octet-stream'],
    ];

    private string $mensajeDocumento = '';

    private function dirDocumentos(): string {
        return UPLOAD_DIR . 'documentos/';
    }

    public function subirDocumento(): void {
        Auth::requerir(['administrador', 'convivencia', 'contador']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $rol      = $this->rolStaff();
        $ticketId = (int) filter_input(INPUT_POST, 'ticket_id', FILTER_SANITIZE_NUMBER_INT);
        $ticket   = $ticketId ? $this->tickets->getConPropietario($ticketId) : false;

        if (!$ticket || !$this->puedeAdjuntarDocumento($ticket, $rol)) {
            $_SESSION['error'] = 'No tienes permiso para adjuntar documentos a esta solicitud.';
            header('Location: ' . $this->destinoStaff($rol));
            exit;
        }

        $ok = $this->guardarDocumento($ticketId, $this->visibilidadSegunRol($rol));
        $_SESSION[$ok ? 'success' : 'error'] = $this->mensajeDocumento;

        header('Location: ' . $this->destinoStaff($rol));
        exit;
    }

    private function guardarDocumento(int $ticketId, string $visibilidad): bool {
        if (!isset($_FILES['documento']) || $_FILES['documento']['error'] !== UPLOAD_ERR_OK) {
            $this->mensajeDocumento = 'No se recibió ningún archivo (revisa que pese menos de 10 MB).';
            return false;
        }
        $file = $_FILES['documento'];

        if ($file['size'] > 10 * 1024 * 1024) {
            $this->mensajeDocumento = 'El documento supera el límite de 10 MB.';
            return false;
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!isset(self::DOC_MIMES[$ext])) {
            $this->mensajeDocumento = 'Solo se aceptan documentos PDF o Word (.pdf, .doc, .docx).';
            return false;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($file['tmp_name']);
        if (!in_array($mime, self::DOC_MIMES[$ext], true)) {
            $this->mensajeDocumento = 'El contenido del archivo no corresponde a un PDF o Word válido.';
            return false;
        }

        $dir = $this->dirDocumentos();
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            $this->mensajeDocumento = 'No se pudo preparar la carpeta de documentos.';
            return false;
        }
        habbit_proteger_directorio($dir);

        $nombreArchivo = uniqid('doc_', true) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $dir . $nombreArchivo)) {
            $this->mensajeDocumento = 'No se pudo guardar el documento en el servidor.';
            return false;
        }

        $this->tickets->agregarDocumento([
            'ticket_id'       => $ticketId,
            'subido_por'      => $_SESSION['usuario_id'],
            'nombre_original' => mb_substr(basename($file['name']), 0, 255),
            'archivo'         => $nombreArchivo,
            'extension'       => $ext,
            'visibilidad'     => $visibilidad,
            'tamano'          => (int) $file['size'],
        ]);

        $this->mensajeDocumento = $visibilidad === 'titular'
            ? 'Documento adjuntado y disponible para el propietario.'
            : 'Documento adjuntado a la solicitud.';
        return true;
    }

    public function descargarDocumento(): void {
        Auth::requerir(['administrador', 'convivencia', 'contador', 'titular', 'celador']);

        $rol = $this->rolStaff();
        $id  = (int) filter_input(INPUT_GET, 'id', FILTER_SANITIZE_NUMBER_INT);
        $doc = $id ? $this->tickets->getDocumento($id) : false;

        $ticket = $doc ? $this->tickets->getConPropietario((int) $doc['ticket_id']) : false;
        if (!$doc || !$ticket || !$this->puedeVerDocumento($ticket, $doc, $rol)) {
            header('HTTP/1.1 403 Forbidden');
            exit('No tienes acceso a este documento.');
        }

        $ruta = $this->dirDocumentos() . basename($doc['archivo']);
        if (!is_file($ruta)) {
            header('HTTP/1.1 404 Not Found');
            exit('El documento ya no está disponible.');
        }

        $tipos = [
            'pdf'  => 'application/pdf',
            'doc'  => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ];

        while (ob_get_level() > 0) { ob_end_clean(); }
        header('Content-Type: ' . ($tipos[$doc['extension']] ?? 'application/octet-stream'));
        header('Content-Length: ' . filesize($ruta));
        header('Content-Disposition: inline; filename="' . str_replace('"', '', $doc['nombre_original']) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($ruta);
        exit;
    }

    /**
     * Caso imprimible: la solicitud completa en una hoja para imprimir o guardar como PDF
     * (botón «Descargar caso» del detalle). Solo el staff, y solo sobre una solicitud que le
     * aparece en su listado: mismo criterio que puedeVerDocumentos(). Cada rol ve en la hoja
     * lo mismo que ve en pantalla: las notas internas y los comprobantes internos solo
     * administrador y convivencia; las medidas, el administrador (las registra) y
     * convivencia en solo lectura cuando el caso ya se le reenvió.
     */
    public function descargarCaso(): void {
        Auth::requerir(['administrador', 'convivencia', 'contador']);

        $rol  = $this->rolStaff();
        $id   = (int) filter_input(INPUT_GET, 'id', FILTER_SANITIZE_NUMBER_INT);
        $caso = $id ? $this->tickets->getCaso($id) : false;
        if (!$caso || !$this->puedeVerDocumentos($caso, $rol)) {
            header('HTTP/1.1 403 Forbidden');
            exit('No tienes acceso a esta solicitud.');
        }

        $verInternos  = in_array($rol, ['administrador', 'convivencia'], true);
        $comentarios  = $this->tickets->getComentariosPorTickets([$id], $verInternos)[$id] ?? [];
        $documentos   = $this->tickets->getDocumentosPorTickets([$id])[$id] ?? [];
        $medidas      = null;
        if (in_array($rol, ['administrador', 'convivencia'], true)) {
            $medidas = $this->tickets->getMedidasPorTickets([$id])[$id] ?? [];
            // Convivencia las consulta solo en los casos que ya reenvió al Admin,
            // igual que en el panel de la solicitud.
            if ($rol === 'convivencia' && (int) ($caso['escalado_admin'] ?? 0) !== 1 && !$medidas) {
                $medidas = null;
            }
        }
        $antecedentes = habbit_sol_antecedentes((int) $caso['creado_por']);
        $rolCaso      = $rol;

        // Queda en la auditoría quién descargó qué caso: la hoja lleva datos personales.
        require_once __DIR__ . '/../models/AuditoriaModel.php';
        (new AuditoriaModel())->registrar((int) $_SESSION['usuario_id'], 'descargar_caso', 'tickets', $id);

        while (ob_get_level() > 0) { ob_end_clean(); }
        header('Cache-Control: private, no-store');
        include_once __DIR__ . '/../views/layouts/caso_imprimible.php';
        exit;
    }

    public function eliminarDocumento(): void {
        Auth::requerir(['administrador', 'convivencia', 'contador']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $rol = $this->rolStaff();
        $id  = (int) filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT);
        $doc = $id ? $this->tickets->getDocumento($id) : false;

        $ticket = $doc ? $this->tickets->getConPropietario((int) $doc['ticket_id']) : false;

        // Lo retira quien lo subió; el administrador puede retirar cualquiera de sus casos
        $esPropio = $doc && (int) $doc['subido_por'] === (int) $_SESSION['usuario_id'];
        if (!$doc || !$ticket || !$this->puedeAdjuntarDocumento($ticket, $rol)
            || (!$esPropio && $rol !== 'administrador')) {
            $_SESSION['error'] = 'No puedes eliminar este documento.';
            header('Location: ' . $this->destinoStaff($rol));
            exit;
        }

        @unlink($this->dirDocumentos() . basename($doc['archivo']));
        $this->tickets->eliminarDocumento($id);
        $_SESSION['success'] = 'Documento eliminado.';

        header('Location: ' . $this->destinoStaff($rol));
        exit;
    }

    private function subirEvidencia(): ?string {
        if (!isset($_FILES['evidencia']) || $_FILES['evidencia']['error'] !== UPLOAD_ERR_OK) {
            return null;
        }
        $file = $_FILES['evidencia'];

        if ($file['size'] > 5 * 1024 * 1024) {
            return null;
        }

        $mimePermitidos = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
        $extPermitidos  = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        $ext            = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, $extPermitidos, true)) {
            return null;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($file['tmp_name']);

        if (!in_array($mime, $mimePermitidos, true)) {
            return null;
        }

        $nombre = uniqid('ev_', true) . '.' . $ext;
        $dest   = UPLOAD_DIR . $nombre;
        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            return null;
        }
        return 'uploads/' . $nombre;
    }
}
