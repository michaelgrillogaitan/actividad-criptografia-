<?php
require_once __DIR__ . '/../models/FacturaModel.php';
require_once __DIR__ . '/../models/AuditoriaModel.php';
require_once __DIR__ . '/../models/ReservaModel.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../services/EmailService.php';

class FacturaController {
    private FacturaModel  $facturas;
    private AuditoriaModel $auditoria;

    public function __construct() {
        $this->facturas  = new FacturaModel();
        $this->auditoria = new AuditoriaModel();
    }

    public function estadoCuenta(): void {
        Auth::requerir('titular');
        $usuarioId = $_SESSION['usuario_id'];
        $facturas  = $this->facturas->getByUsuario($usuarioId);
        $resumen   = $this->calcularResumen($facturas);
        include_once __DIR__ . '/../views/titular/estado_cuenta.php';
    }

    public function resumenAdmin(): array {
        Auth::requerir('administrador');
        return $this->facturas->getResumenGlobal();
    }

    // Aplica mora a una factura y registra en auditoría
    public function aplicarMora(int $facturaId): void {
        // El contador gestiona la cartera igual que el admin (todo menos la configuración financiera)
        Auth::requerir(['administrador', 'contador']);
        $factura = $this->facturas->getById($facturaId);
        if (!$factura) { return; }

        $moraAnterior = (float) $factura['mora_acumulada'];
        $moraNueva    = $this->facturas->calcularYAplicarMora($facturaId);

        $this->auditoria->registrar(
            $_SESSION['usuario_id'],
            'aplicar_mora',
            'facturas',
            $facturaId,
            $moraAnterior,
            $moraNueva
        );
    }

    // Registra un pago y actualiza estado
    public function registrarPago(): void {
        Auth::requerir(['administrador', 'titular']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $facturaId = (int) filter_input(INPUT_POST, 'factura_id', FILTER_SANITIZE_NUMBER_INT);
        $metodo    = filter_input(INPUT_POST, 'metodo', FILTER_SANITIZE_SPECIAL_CHARS);

        $factura = $this->facturas->getById($facturaId);
        // Un titular solo puede pagar sus propias facturas (el id llega por POST).
        $ajena = $factura && Auth::rolActual() === 'titular'
              && (int) $factura['usuario_id'] !== (int) $_SESSION['usuario_id'];
        if (!$factura || $ajena || (float)$factura['total'] <= 0) {
            $_SESSION['error'] = 'Datos de pago inválidos.';
            header('Location: ' . BASE_URL . 'views/titular/estado_cuenta.php');
            exit;
        }

        $descuento  = $this->facturas->calcularDescuentoPuntual($factura);
        $montoPagar = max(0, (float)$factura['total'] - $descuento);

        $referencia = filter_input(INPUT_POST, 'referencia', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
        $db         = Database::getConnection();
        $db->beginTransaction();
        try {
            $db->prepare(
                "INSERT INTO pagos (factura_id, usuario_id, monto_pagado, metodo, referencia) VALUES (?,?,?,?,?)"
            )->execute([
                $facturaId,
                $_SESSION['usuario_id'],
                $montoPagar,
                $metodo,
                $referencia,
            ]);

            $this->facturas->marcarPagado($facturaId);

            // Si la factura corresponde a una reserva, el pago es lo que la confirma
            $reservas = new ReservaModel();
            $reservas->confirmarPorFactura($facturaId);

            $this->auditoria->registrar(
                $_SESSION['usuario_id'],
                'pago_registrado',
                'facturas',
                $facturaId,
                (float) $factura['total'],
                $montoPagar
            );
            $db->commit();
        } catch (Exception) {
            $db->rollBack();
            $_SESSION['error'] = 'Error al registrar el pago.';
            header('Location: ' . BASE_URL . 'views/titular/estado_cuenta.php');
            exit;
        }

        // Si la factura era de una reserva, el correo que corresponde es el de reserva confirmada
        $reserva = (new ReservaModel())->getPorFactura($facturaId);

        try {
            if ($reserva) {
                if (!empty($reserva['residente_email'])) {
                    $mailer = new EmailService();
                    $html   = EmailService::renderPlantilla('reserva_confirmacion', [
                        'residente_nombre' => $reserva['residente_nombre'],
                        'espacio'          => $reserva['espacio'],
                        'fecha'            => $reserva['fecha_reserva'],
                        'hora_inicio'      => $reserva['hora_inicio'],
                        'hora_fin'         => $reserva['hora_fin'],
                        'codigo'           => $reserva['codigo_confirmacion'],
                        'base_url'         => BASE_URL,
                    ]);
                    $mailer->enviar($reserva['residente_email'], 'Reserva confirmada – Habbit', $html);
                }
            } else {
                $row = $db->prepare(
                    "SELECT u.email, u.nombre, cc.nombre AS concepto_nombre, f.periodo, f.fecha_limite
                     FROM facturas f
                     JOIN conceptos_cobro cc ON cc.id = f.concepto_id
                     JOIN usuarios u ON u.id = f.usuario_id
                     WHERE f.id = ?"
                );
                $row->execute([$facturaId]);
                $datos = $row->fetch(PDO::FETCH_ASSOC);
                if ($datos && !empty($datos['email'])) {
                    $mailer = new EmailService();
                    $html   = EmailService::renderPlantilla('pago_confirmacion', [
                        'residente_nombre' => $datos['nombre'],
                        'concepto'         => $datos['concepto_nombre'],
                        'periodo'          => $datos['periodo'],
                        'monto_pagado'     => $montoPagar,
                        'metodo'           => $metodo,
                        'referencia'       => $referencia,
                        'fecha_pago'       => date('Y-m-d'),
                        'base_url'         => BASE_URL,
                    ]);
                    $mailer->enviar($datos['email'], 'Confirmación de pago – Habbit', $html);
                }
            }
        } catch (\Throwable) {}

        if ($reserva) {
            $_SESSION['success'] = 'Pago registrado. Tu reserva quedó confirmada. Código: ' . $reserva['codigo_confirmacion'];
            header('Location: ' . BASE_URL . 'views/titular/reservas.php');
            exit;
        }

        header('Location: ' . BASE_URL . 'views/titular/estado_cuenta.php');
        exit;
    }

    public function editarFactura(): void {
        // El contador gestiona la cartera igual que el admin (todo menos la configuración financiera)
        Auth::requerir(['administrador', 'contador']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $id         = (int)   filter_input(INPUT_POST, 'id',          FILTER_SANITIZE_NUMBER_INT);
        $conceptoId = (int)   filter_input(INPUT_POST, 'concepto_id', FILTER_SANITIZE_NUMBER_INT);
        $montoBase  = (float) filter_input(INPUT_POST, 'monto_base',  FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        $periodo    = filter_input(INPUT_POST, 'periodo',      FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
        $fechaLimite = filter_input(INPUT_POST, 'fecha_limite', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
        $estado     = filter_input(INPUT_POST, 'estado',       FILTER_SANITIZE_SPECIAL_CHARS) ?? 'pendiente';

        if (!$id || !$conceptoId || $montoBase <= 0 || !$periodo || !$fechaLimite) {
            $_SESSION['error'] = 'Completa todos los campos obligatorios.';
            header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
            exit;
        }

        if (!in_array($estado, ['pagado', 'pendiente', 'mora'])) {
            $estado = 'pendiente';
        }

        $antes = $this->facturas->getById($id);
        $this->facturas->actualizar($id, [
            'concepto_id' => $conceptoId,
            'monto_base'  => $montoBase,
            'periodo'     => $periodo . '-01',
            'fecha_limite' => $fechaLimite,
            'estado'      => $estado,
        ]);

        $this->auditoria->registrar(
            $_SESSION['usuario_id'],
            'editar_factura',
            'facturas',
            $id,
            $antes ? (float)$antes['total'] : null,
            $montoBase
        );

        $_SESSION['success'] = 'Factura actualizada correctamente.';
        header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
        exit;
    }

    public function crearFactura(): void {
        // El contador gestiona la cartera igual que el admin (todo menos la configuración financiera)
        Auth::requerir(['administrador', 'contador']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $usuarioId  = (int)   filter_input(INPUT_POST, 'usuario_id',     FILTER_SANITIZE_NUMBER_INT);
        $apartId    = (int)   filter_input(INPUT_POST, 'apartamento_id', FILTER_SANITIZE_NUMBER_INT);
        $conceptoId = (int)   filter_input(INPUT_POST, 'concepto_id',    FILTER_SANITIZE_NUMBER_INT);
        $montoBase  = (float) filter_input(INPUT_POST, 'monto_base',     FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        $periodo    = filter_input(INPUT_POST, 'periodo',      FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
        $fechaLimite = filter_input(INPUT_POST, 'fecha_limite', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';

        if (!$usuarioId || !$apartId || !$conceptoId || $montoBase <= 0 || !$periodo || !$fechaLimite) {
            $_SESSION['error'] = 'Completa todos los campos obligatorios de la factura.';
            header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
            exit;
        }

        $cargoGestion = $this->facturas->getParametro('cargo_gestion_sistema');

        $nuevoId = $this->facturas->crear([
            'usuario_id'     => $usuarioId,
            'apartamento_id' => $apartId,
            'concepto_id'    => $conceptoId,
            'periodo'        => $periodo . '-01',
            'monto_base'     => $montoBase,
            'cargo_gestion'  => $cargoGestion,
            'fecha_limite'   => $fechaLimite,
        ]);

        $conceptoNombre = $this->facturas->getConceptoNombreById($conceptoId);
        $this->auditoria->registrar(
            $_SESSION['usuario_id'],
            'crear_factura',
            $conceptoNombre ?: 'facturas',
            $nuevoId,
            null,
            $montoBase,
            ['periodo' => $periodo, 'usuario_id' => $usuarioId]
        );

        $_SESSION['success'] = 'Factura creada correctamente.';
        header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
        exit;
    }

    public function marcarPagado(): void {
        // El contador gestiona la cartera igual que el admin (todo menos la configuración financiera)
        Auth::requerir(['administrador', 'contador']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();
        $facturaId = (int) filter_input(INPUT_POST, 'factura_id', FILTER_SANITIZE_NUMBER_INT);
        $factura   = $this->facturas->getById($facturaId);
        if ($factura) {
            $this->facturas->marcarPagado($facturaId);

            // Si la factura era de una reserva, el pago es lo que la confirma. Sin esto la
            // reserva se quedaba en 'pendiente_pago' y el titular seguía viendo «Pendiente de
            // pago» aunque el admin ya la hubiera marcado como pagada desde su panel.
            $reservas = new ReservaModel();
            $reservas->confirmarPorFactura($facturaId);
            $reserva = $reservas->getPorFactura($facturaId);

            $this->auditoria->registrar($_SESSION['usuario_id'], 'marcar_pagado', 'facturas', $facturaId, (float)$factura['total'], 0);

            if ($reserva && !empty($reserva['residente_email'])) {
                try {
                    $mailer = new EmailService();
                    $html   = EmailService::renderPlantilla('reserva_confirmacion', [
                        'residente_nombre' => $reserva['residente_nombre'],
                        'espacio'          => $reserva['espacio'],
                        'fecha'            => $reserva['fecha_reserva'],
                        'hora_inicio'      => $reserva['hora_inicio'],
                        'hora_fin'         => $reserva['hora_fin'],
                        'codigo'           => $reserva['codigo_confirmacion'],
                        'base_url'         => BASE_URL,
                    ]);
                    $mailer->enviar($reserva['residente_email'], 'Reserva confirmada – Habbit', $html);
                } catch (\Throwable) {}
            }

            $_SESSION['success'] = $reserva
                ? 'Factura marcada como pagada. La reserva quedó confirmada (código ' . $reserva['codigo_confirmacion'] . ').'
                : 'Factura marcada como pagada.';
        }
        header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
        exit;
    }

    public function agregarConceptoMulta(): void {
        // El contador gestiona la cartera igual que el admin (todo menos la configuración financiera)
        Auth::requerir(['administrador', 'contador']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $nombre = trim(filter_input(INPUT_POST, 'nombre_multa', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        if (!$nombre) {
            $_SESSION['error'] = 'El nombre del tipo de multa no puede estar vacío.';
            header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
            exit;
        }

        $rawValor     = filter_input(INPUT_POST, 'valor_multa', FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        $valorDefecto = ($rawValor !== null && $rawValor !== false && (float)$rawValor > 0)
                        ? (float) $rawValor
                        : null;

        $nuevoId = $this->facturas->agregarConceptoMulta($nombre, $valorDefecto);
        $this->auditoria->registrar($_SESSION['usuario_id'], 'crear_concepto_multa', 'conceptos_cobro', $nuevoId);

        $_SESSION['success'] = 'Tipo de multa "' . htmlspecialchars($nombre) . '" creado.';
        header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
        exit;
    }

    public function editarConceptoMulta(): void {
        // El contador gestiona la cartera igual que el admin (todo menos la configuración financiera)
        Auth::requerir(['administrador', 'contador']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $id     = (int) filter_input(INPUT_POST, 'concepto_id', FILTER_SANITIZE_NUMBER_INT);
        $nombre = trim(filter_input(INPUT_POST, 'nombre_multa', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        if (!$id || !$nombre) {
            $_SESSION['error'] = 'Datos inválidos para editar el tipo de multa.';
            header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
            exit;
        }

        $rawValor     = filter_input(INPUT_POST, 'valor_multa', FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        $valorDefecto = ($rawValor !== null && $rawValor !== false && (float)$rawValor > 0)
                        ? (float) $rawValor
                        : null;

        $this->facturas->editarConceptoMulta($id, $nombre, $valorDefecto);
        $this->auditoria->registrar($_SESSION['usuario_id'], 'editar_concepto_multa', 'conceptos_cobro', $id);

        $_SESSION['success'] = 'Tipo de multa actualizado correctamente.';
        header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
        exit;
    }

    public function actualizarParametro(): void {
        // Configuración financiera: solo administrador (el contador NO, aunque vea Cartera y Finanzas)
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $clave = filter_input(INPUT_POST, 'clave', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
        $valor = filter_input(INPUT_POST, 'valor', FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);

        $clavesPermitidas = ['cargo_administracion', 'tasa_interes_mora', 'tope_legal_mora', 'cargo_parqueadero_carro', 'cargo_parqueadero_moto', 'cargo_parqueadero_ambos', 'dias_pago', 'dias_descuento_puntual', 'descuento_puntual'];
        if (!in_array($clave, $clavesPermitidas) || $valor === null || $valor === false || (float)$valor < 0) {
            $_SESSION['error'] = 'Parámetro inválido.';
            header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
            exit;
        }

        $this->facturas->actualizarParametro($clave, (float)$valor);
        $afectadas = $this->facturas->actualizarMora();
        // Los correos de mora los despacha cron/diario.php, no este POST:
        // recalcular la tasa puede meter en mora a cientos de facturas de golpe.
        $this->auditoria->registrar($_SESSION['usuario_id'], 'actualizar_parametro_' . $clave, 'parametros', null);

        $msg = 'Parámetro actualizado.';
        if ($afectadas > 0) {
            $msg .= " Se recalculó el interés de {$afectadas} factura(s) en mora con la nueva tasa.";
        }
        $_SESSION['success'] = $msg;
        header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
        exit;
    }

    public function actualizarConfigFinanciera(): void {
        // Configuración financiera: solo administrador (el contador NO, aunque vea Cartera y Finanzas)
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $clavesPermitidas = ['cargo_administracion', 'tasa_interes_mora', 'tope_legal_mora',
                             'cargo_parqueadero_carro', 'cargo_parqueadero_moto', 'cargo_parqueadero_ambos',
                             'dias_pago', 'dias_descuento_puntual', 'descuento_puntual'];

        $parametros = $_POST['parametros'] ?? [];
        foreach ($parametros as $clave => $valor) {
            $clave = htmlspecialchars(strip_tags((string)$clave));
            if (!in_array($clave, $clavesPermitidas)) { continue; }
            $valor = filter_var($valor, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
            if ($valor === false || (float)$valor < 0) { continue; }
            $this->facturas->actualizarParametro($clave, (float)$valor);
        }

        $afectadas = $this->facturas->actualizarMora();
        // Los correos de mora los despacha cron/diario.php, no este POST:
        // recalcular la tasa puede meter en mora a cientos de facturas de golpe.
        $this->auditoria->registrar($_SESSION['usuario_id'], 'actualizar_config_financiera', 'parametros', null);

        $msg = 'Configuración financiera guardada.';
        if ($afectadas > 0) {
            $msg .= " Se recalculó la mora de {$afectadas} factura(s).";
        }
        $_SESSION['success'] = $msg;
        header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
        exit;
    }

    // Exclusivo del rol interno "ingeniero": único que puede editar el cargo de gestión del sistema
    public function actualizarCargoGestionSistema(): void {
        Auth::requerir('ingeniero');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $valor = filter_input(INPUT_POST, 'valor', FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        if ($valor === false || $valor === null || (float)$valor < 0) {
            $_SESSION['error'] = 'Valor inválido.';
            header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
            exit;
        }

        $this->facturas->actualizarParametro('cargo_gestion_sistema', (float)$valor);
        $this->auditoria->registrar($_SESSION['usuario_id'], 'actualizar_cargo_gestion_sistema', 'parametros', null);

        $_SESSION['success'] = 'Cargo de gestión del sistema actualizado.';
        header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
        exit;
    }

    public function eliminarFactura(): void {
        // El contador gestiona la cartera igual que el admin (todo menos la configuración financiera)
        Auth::requerir(['administrador', 'contador']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();
        $id      = (int) filter_input(INPUT_POST, 'factura_id', FILTER_SANITIZE_NUMBER_INT);
        $factura = $this->facturas->getById($id);

        if (!$factura) {
            $_SESSION['error'] = 'Factura no encontrada.';
            header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
            exit;
        }

        if ($this->facturas->eliminar($id)) {
            $this->auditoria->registrar($_SESSION['usuario_id'], 'eliminar_factura', 'facturas', $id, (float)$factura['total'], null);
            $_SESSION['success'] = 'Factura eliminada correctamente.';
        } else {
            $_SESSION['error'] = 'No se puede eliminar una factura que ya tiene pagos registrados.';
        }

        header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
        exit;
    }


    public function crearCobro(): void {
        // El contador gestiona la cartera igual que el admin (todo menos la configuración financiera)
        Auth::requerir(['administrador', 'contador']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();

        $conceptoId  = (int)(filter_input(INPUT_POST, 'concepto_id',    FILTER_SANITIZE_NUMBER_INT) ?? 0);
        $alcance     = filter_input(INPUT_POST, 'alcance',              FILTER_SANITIZE_SPECIAL_CHARS) ?? 'apto';
        $torreId     = (int)(filter_input(INPUT_POST, 'torre_id',       FILTER_SANITIZE_NUMBER_INT) ?? 0);
        $aptoId      = (int)(filter_input(INPUT_POST, 'apartamento_id', FILTER_SANITIZE_NUMBER_INT) ?? 0);
        $usuarioId   = (int)(filter_input(INPUT_POST, 'usuario_id',     FILTER_SANITIZE_NUMBER_INT) ?? 0);
        $monto       = (float)(filter_input(INPUT_POST, 'monto_base',   FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION) ?? 0);
        $fechaLimite = filter_input(INPUT_POST, 'fecha_limite',         FILTER_SANITIZE_SPECIAL_CHARS) ?? date('Y-m-t');
        $periodo     = date('Y-m-01');

        if (!$conceptoId || $monto <= 0 || !$fechaLimite) {
            $_SESSION['error'] = 'Completa los campos obligatorios del cobro.';
            header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
            exit;
        }

        if (!in_array($alcance, ['todos','torre','apto'], true)) { $alcance = 'apto'; }

        if ($alcance === 'apto') {
            if (!$usuarioId || !$aptoId) {
                $_SESSION['error'] = 'Selecciona un residente y apartamento.';
                header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
                exit;
            }
            $residentes = [['usuario_id' => $usuarioId, 'apartamento_id' => $aptoId]];
        } else {
            $residentes = $this->facturas->getResidentesPorAlcance($alcance, $torreId, $aptoId);
        }

        if (empty($residentes)) {
            $_SESSION['error'] = 'No se encontraron residentes para el alcance seleccionado.';
            header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
            exit;
        }

        // Nombre y tipo del concepto para email y auditoría
        $conceptoStmt = Database::getConnection()->prepare("SELECT nombre, tipo FROM conceptos_cobro WHERE id = ?");
        $conceptoStmt->execute([$conceptoId]);
        $conceptoRow    = $conceptoStmt->fetch(PDO::FETCH_ASSOC);
        $conceptoNombre = $conceptoRow['nombre'] ?? 'Concepto';
        $conceptoTipo   = $conceptoRow['tipo']   ?? '';
        $cargoGestion   = $this->facturas->getParametro('cargo_gestion_sistema');

        $count   = 0;
        $correos = [];   // salen todos juntos al terminar el bucle (ver enviarLote)
        foreach ($residentes as $res) {
            try {
                $nId = $this->facturas->crear([
                    'usuario_id'     => $res['usuario_id'],
                    'apartamento_id' => $res['apartamento_id'],
                    'concepto_id'    => $conceptoId,
                    'periodo'        => $periodo,
                    'monto_base'     => $monto,
                    'cargo_gestion'  => $cargoGestion,
                    'fecha_limite'   => $fechaLimite,
                ]);
                $this->auditoria->registrar($_SESSION['usuario_id'], 'crear_cobro', 'facturas', $nId, null, $monto);
                $count++;

                try {
                    $db   = Database::getConnection();
                    $stmt = $db->prepare(
                        "SELECT u.email, u.nombre,
                                a.numero AS apto_num, t.nombre AS torre_nombre
                         FROM usuarios u
                         JOIN apartamentos a ON a.id = ?
                         JOIN torres t ON t.id = a.torre_id
                         WHERE u.id = ?"
                    );
                    $stmt->execute([$res['apartamento_id'], $res['usuario_id']]);
                    $info = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($info && !empty($info['email'])) {
                        // Descuento por pago puntual, si está activo: se lee de la factura recién
                        // creada para que monto y fecha coincidan con lo que se aplicará al pagar.
                        $facturaNueva = $this->facturas->getById($nId);
                        $descuento    = $facturaNueva ? $this->facturas->getDescuentoPuntual($facturaNueva) : null;
                        $datosDesc    = [
                            'descuento_monto' => $descuento['monto'] ?? 0,
                            'descuento_hasta' => $descuento ? date('Y-m-d H:i', $descuento['hasta']) : '',
                        ];
                        if ($conceptoTipo === 'multa') {
                            $html   = EmailService::renderPlantilla('factura_multa', [
                                'residente_nombre'    => $info['nombre'],
                                'apartamento_torre'   => $info['torre_nombre'],
                                'apartamento_numero'  => $info['apto_num'],
                                'descripcion_multa'   => $conceptoNombre,
                                'articulo_reglamento' => '',
                                'fecha_infraccion'    => date('Y-m-d'),
                                'monto'               => $monto,
                                'total'               => $monto + $cargoGestion,
                                'fecha_limite'        => $fechaLimite,
                                'base_url'            => BASE_URL,
                                'tiene_adjunto'       => false,
                            ] + $datosDesc);
                            $asunto = 'Notificación de multa – Habbit';
                        } else {
                            $html   = EmailService::renderPlantilla('factura_administracion', [
                                'residente_nombre'   => $info['nombre'],
                                'concepto_nombre'    => $conceptoNombre,
                                'apartamento_torre'  => $info['torre_nombre'],
                                'apartamento_numero' => $info['apto_num'],
                                'periodo'            => $periodo,
                                'monto_base'         => $monto,
                                'cargo_gestion'      => $cargoGestion,
                                'cargo_mora'         => 0,
                                'total'              => $monto + $cargoGestion,
                                'fecha_limite'       => $fechaLimite,
                                'base_url'           => BASE_URL,
                            ] + $datosDesc);
                            $asunto = 'Nueva factura: ' . $conceptoNombre . ' – Habbit';
                        }
                        $correos[] = ['email' => $info['email'], 'asunto' => $asunto, 'html' => $html];
                    }
                } catch (\Throwable) {}
            } catch (PDOException) {}
        }

        // Antes se creaba un EmailService (y una conexión SMTP) por residente dentro del
        // bucle. Ahora todos los correos salen al final en un solo lote: con Brevo son
        // unas pocas peticiones HTTP para todo el conjunto, no una por apartamento.
        if ($correos) {
            try {
                $enviados = (new EmailService())->enviarLote($correos);
                if ($enviados < count($correos)) {
                    error_log('[Cobro masivo] Se enviaron ' . $enviados . ' de ' . count($correos) . ' correos');
                }
            } catch (\Throwable $e) {
                error_log('[Cobro masivo] ' . $e->getMessage());
            }
        }

        if ($count > 0) {
            $this->auditoria->registrar(
                $_SESSION['usuario_id'],
                'cobro_masivo',
                $conceptoNombre,
                null,
                (float) $count,
                $monto,
                ['alcance' => $alcance, 'periodo' => $periodo, 'total_usuarios' => $count]
            );
        }

        $_SESSION['success'] = "Cobro creado para {$count} residente(s) correctamente.";
        header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
        exit;
    }

    public function notificarMora(): void {
        // El contador gestiona la cartera igual que el admin (todo menos la configuración financiera)
        Auth::requerir(['administrador', 'contador']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
            exit;
        }
        Auth::verificarCsrf();

        $usuarios  = $this->facturas->getUsuariosConFacturasMora();
        $enviados  = 0;
        $total     = count($usuarios);

        if ($total > 0) {
            try {
                $correos = [];
                foreach ($usuarios as $u) {
                    if (empty($u['email'])) continue;
                    $html = EmailService::renderPlantilla('mora_notificacion', [
                        'residente_nombre' => $u['nombre'],
                        'cantidad_mora'    => (int) $u['cantidad_mora'],
                        'total_mora'       => (float) $u['total_mora'],
                        'base_url'         => BASE_URL,
                    ]);
                    $correos[] = ['email' => $u['email'], 'asunto' => 'Aviso de cartera en mora – Habbit', 'html' => $html];
                }
                // Un solo lote en vez de un envío por moroso dentro del POST del admin
                $enviados = (new EmailService())->enviarLote($correos);
                if ($enviados < count($correos)) {
                    error_log('[Mora] Se enviaron ' . $enviados . ' de ' . count($correos) . ' avisos');
                }
            } catch (\Throwable $e) {
                error_log('[Mora] Error inesperado: ' . $e->getMessage());
                $_SESSION['error'] = 'Error al procesar las notificaciones: ' . $e->getMessage();
                header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
                exit;
            }
        }

        $this->auditoria->registrar(
            $_SESSION['usuario_id'],
            'notificar_mora',
            'facturas',
            null,
            (float) $total,
            (float) $enviados
        );

        if ($total === 0) {
            $_SESSION['success'] = 'No hay residentes con mora activa y correo registrado para notificar.';
        } elseif ($enviados === $total) {
            $_SESSION['success'] = "Aviso de mora enviado a {$enviados} residente(s).";
        } else {
            $_SESSION['success'] = "Aviso enviado a {$enviados} de {$total} residente(s). Revisa el log de PHP para ver los fallos.";
        }

        header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
        exit;
    }

    // Reporte para el contador
    public function reporte(): void {
        Auth::requerir('contador');
        $desde = filter_input(INPUT_GET, 'desde', FILTER_SANITIZE_SPECIAL_CHARS) ?? date('Y-m-01');
        $hasta = filter_input(INPUT_GET, 'hasta', FILTER_SANITIZE_SPECIAL_CHARS) ?? date('Y-m-d');
        $datos = $this->facturas->getReporteFinanciero($desde, $hasta);
        include_once __DIR__ . '/../views/contador/reporte.php';
    }

    private function calcularResumen(array $facturas): array {
        $res = ['pagado' => 0, 'pendiente' => 0, 'mora' => 0, 'total_deuda' => 0];
        foreach ($facturas as $f) {
            $res[$f['estado']]++;
            if ($f['estado'] !== 'pagado') {
                $res['total_deuda'] += $f['total'];
            }
        }
        return $res;
    }
}
