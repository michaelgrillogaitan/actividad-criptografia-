<?php
require_once __DIR__ . '/../models/FacturaModel.php';
require_once __DIR__ . '/../models/AuditoriaModel.php';
require_once __DIR__ . '/../config/auth.php';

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

    // Admin: resumen global de morosidad
    public function resumenAdmin(): array {
        Auth::requerir('administrador');
        return $this->facturas->getResumenGlobal();
    }

    // Aplica mora a una factura y registra en auditoría
    public function aplicarMora(int $facturaId): void {
        Auth::requerir('administrador');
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
        if (!$factura || (float)$factura['total'] <= 0) {
            $_SESSION['error'] = 'Datos de pago inválidos.';
            header('Location: ' . BASE_URL . 'views/titular/estado_cuenta.php');
            exit;
        }

        $descuento  = $this->facturas->calcularDescuentoPuntual($factura);
        $montoPagar = max(0, (float)$factura['total'] - $descuento);

        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $db->prepare(
                "INSERT INTO pagos (factura_id, usuario_id, monto_pagado, metodo, referencia) VALUES (?,?,?,?,?)"
            )->execute([
                $facturaId,
                $_SESSION['usuario_id'],
                $montoPagar,
                $metodo,
                filter_input(INPUT_POST, 'referencia', FILTER_SANITIZE_SPECIAL_CHARS) ?? '',
            ]);

            $this->facturas->marcarPagado($facturaId);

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
        }

        header('Location: ' . BASE_URL . 'views/titular/estado_cuenta.php');
        exit;
    }

    public function editarFactura(): void {
        Auth::requerir('administrador');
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
        Auth::requerir('administrador');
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

        $cargoGestion = 1000;

        $nuevoId = $this->facturas->crear([
            'usuario_id'     => $usuarioId,
            'apartamento_id' => $apartId,
            'concepto_id'    => $conceptoId,
            'periodo'        => $periodo . '-01',
            'monto_base'     => $montoBase,
            'cargo_gestion'  => $cargoGestion,
            'fecha_limite'   => $fechaLimite,
        ]);

        $this->auditoria->registrar($_SESSION['usuario_id'], 'crear_factura', 'facturas', $nuevoId, null, $montoBase);

        $_SESSION['success'] = 'Factura creada correctamente.';
        header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
        exit;
    }

    public function marcarPagado(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { return; }
        Auth::verificarCsrf();
        $facturaId = (int) filter_input(INPUT_POST, 'factura_id', FILTER_SANITIZE_NUMBER_INT);
        $factura   = $this->facturas->getById($facturaId);
        if ($factura) {
            $this->facturas->marcarPagado($facturaId);
            $this->auditoria->registrar($_SESSION['usuario_id'], 'marcar_pagado', 'facturas', $facturaId, (float)$factura['total'], 0);
            $_SESSION['success'] = 'Factura marcada como pagada.';
        }
        header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
        exit;
    }

    public function agregarConceptoMulta(): void {
        Auth::requerir('administrador');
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
        Auth::requerir('administrador');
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
        $this->auditoria->registrar($_SESSION['usuario_id'], 'actualizar_config_financiera', 'parametros', null);

        $msg = 'Configuración financiera guardada.';
        if ($afectadas > 0) {
            $msg .= " Se recalculó la mora de {$afectadas} factura(s).";
        }
        $_SESSION['success'] = $msg;
        header('Location: ' . BASE_URL . 'views/administrador/facturas.php');
        exit;
    }

    public function eliminarFactura(): void {
        Auth::requerir('administrador');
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
        Auth::requerir('administrador');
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

        $count = 0;
        foreach ($residentes as $res) {
            try {
                $nId = $this->facturas->crear([
                    'usuario_id'     => $res['usuario_id'],
                    'apartamento_id' => $res['apartamento_id'],
                    'concepto_id'    => $conceptoId,
                    'periodo'        => $periodo,
                    'monto_base'     => $monto,
                    'cargo_gestion'  => 1000,
                    'fecha_limite'   => $fechaLimite,
                ]);
                $this->auditoria->registrar($_SESSION['usuario_id'], 'crear_cobro', 'facturas', $nId, null, $monto);
                $count++;
            } catch (PDOException) {}
        }

        $_SESSION['success'] = "Cobro creado para {$count} residente(s) correctamente.";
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
