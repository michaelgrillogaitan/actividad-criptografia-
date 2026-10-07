<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../services/WompiService.php';
require_once __DIR__ . '/../models/UsuarioModel.php';

/**
 * Las tres entradas de la pasarela Wompi (la lógica está en services/WompiService.php):
 *   iniciar()  → el titular pulsa «Pagar en línea»      (routes/wompi.php, con sesión)
 *   retorno()  → Wompi lo devuelve a Habbit             (routes/wompi_retorno.php, sin sesión)
 *   evento()   → Wompi avisa un cambio de estado        (routes/wompi_eventos.php, sin sesión)
 */
class WompiController
{
    private const URL_CUENTA = 'views/titular/estado_cuenta.php';

    // Veces que la página de resultado se recarga sola mientras el pago sigue en proceso
    // (una cada 5 segundos: un minuto en total).
    private const MAX_RECARGAS = 12;

    private WompiService          $wompi;
    private TransaccionWompiModel $transacciones;
    private FacturaModel          $facturas;

    public function __construct()
    {
        $this->wompi         = new WompiService();
        $this->transacciones = new TransaccionWompiModel();
        $this->facturas      = new FacturaModel();
    }

    /** Crea el intento de pago y manda al titular a la página de pago de Wompi. */
    public function iniciar(): void
    {
        Auth::requerir('titular');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->volver();
        }
        Auth::verificarCsrf();

        if (!WompiService::activo()) {
            $this->volver('El pago en línea no está disponible en este momento.');
        }

        $usuarioId = (int) $_SESSION['usuario_id'];
        $facturaId = (int) filter_input(INPUT_POST, 'factura_id', FILTER_SANITIZE_NUMBER_INT);
        $factura   = $this->facturas->getById($facturaId);
        // Un titular solo puede pagar sus propias facturas (el id llega por POST).
        if (!$factura || (int) $factura['usuario_id'] !== $usuarioId) {
            $this->volver('Datos de pago inválidos.');
        }

        // Intentos anteriores de esta factura que siguen abiertos: antes de abrir otro se le
        // pregunta a Wompi cómo quedaron, para no cobrarle dos veces la misma factura.
        foreach ($this->transacciones->getAbiertasDeFactura($facturaId) as $tx) {
            if ($this->wompi->sincronizar($tx)['estado'] === 'pendiente') {
                $this->volver('Ya tienes un pago en proceso para esta factura. Se aplicará solo '
                    . 'cuando el banco lo confirme: no hace falta pagarla de nuevo.');
            }
        }
        $factura = $this->facturas->getById($facturaId);
        if (!$factura) {
            $this->volver('Datos de pago inválidos.');
        }
        if ($factura['estado'] === 'pagado') {
            $_SESSION['success'] = 'Esta factura ya está pagada.';
            $this->volver();
        }

        // El valor lo calcula el servidor (total menos el descuento por pago puntual, si aplica).
        $monto = max(0, (float) $factura['total'] - $this->facturas->calcularDescuentoPuntual($factura));
        // Encima va el costo de transacción (lo que cobra Wompi), que paga el titular: es el
        // renglón «Costo de Transacción» que ya vio en la factura.
        $costo = WompiService::costoTransaccion($monto);
        if ($monto + $costo < WompiService::MONTO_MINIMO) {
            $this->volver('El pago en línea admite valores desde $'
                . number_format(WompiService::MONTO_MINIMO, 0, ',', '.')
                . '. Para pagar esta factura comunícate con la administración.');
        }
        $centavos   = (int) round(($monto + $costo) * 100);
        $referencia = WompiService::nuevaReferencia($facturaId);
        $this->transacciones->crear($facturaId, $usuarioId, $referencia, $centavos, $costo * 100);

        $usuario = (new UsuarioModel())->getById($usuarioId) ?: [];
        header('Location: ' . WompiService::urlPago($referencia, $centavos, [
            'email'  => (string) ($usuario['email'] ?? ''),
            'nombre' => trim(($usuario['nombre'] ?? '') . ' ' . ($usuario['apellido'] ?? '')),
        ]));
        exit;
    }

    /**
     * Botón «Probar conexión» de Cartera y Finanzas (solo administrador): comprueba contra
     * Wompi que las llaves de config.php son válidas y le muestra el resultado.
     */
    public function probar(): void
    {
        Auth::requerir('administrador');
        $destino = 'Location: ' . BASE_URL . 'views/administrador/facturas.php';
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header($destino);
            exit;
        }
        Auth::verificarCsrf();

        if (!WompiService::activo()) {
            $_SESSION['error'] = 'La pasarela está apagada: faltan llaves de Wompi en la configuración.';
            header($destino);
            exit;
        }
        $prueba   = $this->wompi->probarConexion();
        $ambiente = WompiService::esPruebas() ? 'pruebas' : 'producción';
        if ($prueba['problemas']) {
            $_SESSION['error'] = 'Wompi (' . $ambiente . ') no quedó bien configurado: ' . implode('; ', $prueba['problemas']) . '.';
        } else {
            $_SESSION['success'] = 'Conexión con Wompi correcta. Comercio: ' . ($prueba['comercio'] ?: 'sin nombre')
                . ' · Ambiente: ' . $ambiente . '. Los secretos de integridad y de eventos se confirman '
                . 'haciendo un pago de prueba.';
        }
        header($destino);
        exit;
    }

    /**
     * El titular vuelve de Wompi con ?id=<id de la transacción>. Ese id solo sirve para
     * preguntarle a Wompi: lo que se aplica es lo que responde su API con la llave privada.
     * No usa la sesión (en esta petición la cookie no viaja), así que la página de
     * resultado es independiente y no muestra nada que no pueda ver quien tenga el enlace.
     */
    public function retorno(): void
    {
        $id = (string) ($_GET['id'] ?? '');
        $tx = null;
        if (WompiService::activo() && preg_match('/^[A-Za-z0-9_-]{4,60}$/', $id)) {
            $tx = $this->transacciones->getPorWompiId($id);
            // Un pago ya resuelto no se vuelve a consultar; uno desconocido o en proceso, sí.
            if (!$tx || $tx['estado'] === 'pendiente') {
                $datos = $this->wompi->consultar($id);
                $tx    = $datos ? $this->transacciones->getPorReferencia((string) ($datos['reference'] ?? '')) : $tx;
                if ($tx && $datos) {
                    $tx = $this->wompi->sincronizar($tx, $datos);
                }
            }
        } else {
            $id = '';
        }

        $pago = $tx ? $this->transacciones->getDetalle((int) $tx['id']) : null;

        // Mientras siga en proceso (o Wompi no haya respondido), la página se recarga sola.
        $vuelta    = max(0, (int) ($_GET['n'] ?? 0));
        $enEspera  = $id !== '' && (!$pago || $pago['estado'] === 'pendiente');
        $refrescar = ($enEspera && $vuelta < self::MAX_RECARGAS)
            ? BASE_URL . 'routes/wompi_retorno.php?id=' . rawurlencode($id) . '&n=' . ($vuelta + 1)
            : null;

        include_once __DIR__ . '/../views/layouts/pago_resultado.php';
    }

    /**
     * Wompi avisa que una transacción cambió de estado. Se responde 200 a todo evento
     * auténtico, también a los que no interesan: con cualquier otra respuesta Wompi lo
     * reintenta (30 minutos, 3 horas y 24 horas después).
     */
    public function evento(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !WompiService::activo()) {
            $this->responder(404, 'no disponible');
        }

        $evento = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($evento) || !WompiService::eventoValido($evento)) {
            $this->responder(401, 'firma inválida');
        }

        $datos = $evento['data']['transaction'] ?? null;
        if (($evento['event'] ?? '') !== 'transaction.updated' || !is_array($datos)) {
            $this->responder(200, 'ignorado');
        }
        // Una transacción que no nació en Habbit (por ejemplo, un link de pago creado en el
        // panel de Wompi): no es un error, simplemente no es nuestra.
        $tx = $this->transacciones->getPorReferencia((string) ($datos['reference'] ?? ''));
        if (!$tx) {
            $this->responder(200, 'referencia desconocida');
        }

        try {
            $this->wompi->aplicarResultado($tx, $datos);
        } catch (\Throwable $e) {
            // No se pudo guardar: se responde error para que Wompi lo vuelva a mandar.
            error_log('[Wompi] Evento sin procesar (' . $tx['referencia'] . '): ' . $e->getMessage());
            $this->responder(500, 'reintentar');
        }
        $this->responder(200, 'ok');
    }

    // Vuelve al estado de cuenta, con un mensaje de error si lo hay.
    private function volver(?string $error = null): never
    {
        if ($error !== null) {
            $_SESSION['error'] = $error;
        }
        header('Location: ' . BASE_URL . self::URL_CUENTA);
        exit;
    }

    private function responder(int $codigo, string $mensaje): never
    {
        http_response_code($codigo);
        echo json_encode(['resultado' => $mensaje], JSON_UNESCAPED_UNICODE);
        $this->cerrarSesionTemporal();
        exit;
    }

    /**
     * retorno() y evento() llegan sin cookie de sesión (ver routes/wompi_retorno.php): la
     * sesión que abrió config.php solo sirvió para las migraciones. Se destruye para no
     * dejar un archivo de sesión por cada visita.
     */
    public function cerrarSesionTemporal(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}
