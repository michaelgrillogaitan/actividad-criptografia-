<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/TransaccionWompiModel.php';
require_once __DIR__ . '/../models/FacturaModel.php';
require_once __DIR__ . '/../models/AuditoriaModel.php';
require_once __DIR__ . '/PagoService.php';

/**
 * Pasarela de pagos Wompi (Web Checkout).
 *
 * El recorrido de un pago:
 *   1. El titular pulsa «Pagar en línea» → WompiController::iniciar() crea el intento
 *      (transacciones_wompi) y lo manda a la página de pago de Wompi con urlPago().
 *   2. Paga en Wompi. Habbit nunca ve ni guarda datos de tarjetas o de bancos.
 *   3. El resultado llega por tres caminos, y los tres terminan en aplicarResultado():
 *        · el titular vuelve a Habbit (routes/wompi_retorno.php),
 *        · Wompi avisa por su cuenta (routes/wompi_eventos.php), aunque él cierre la pestaña,
 *        · si los dos fallan, sincronizar() pregunta a Wompi: al abrir el estado de cuenta
 *          y en cron/diario.php.
 *
 * Nada de lo que llega por el navegador se cree: el estado de un pago solo se toma de la
 * API de Wompi consultada con la llave privada, o de un evento con la firma correcta.
 *
 * Las llaves están en config/config.php (WOMPI_*). Sin las cuatro, activo() es false y el
 * titular no puede pagar desde la app: la pasarela es su única forma de pago, y lo que se
 * pague por fuera lo registra la administración (FacturaController::marcarPagado()).
 */
class WompiService
{
    private const URL_PAGO       = 'https://checkout.wompi.co/p/';
    private const API_PRUEBAS    = 'https://sandbox.wompi.co/v1';
    private const API_PRODUCCION = 'https://production.wompi.co/v1';

    public const MONEDA = 'COP';
    // Wompi no procesa pagos por menos de $1.500.
    public const MONTO_MINIMO = 1500;
    // Minutos que sirve el enlace de pago. Pasado ese tiempo hay que pulsar «Pagar» otra vez,
    // y así nadie paga con el valor de ayer una factura que hoy ya tiene mora o perdió el descuento.
    public const MINUTOS_VIGENCIA = 60;

    // Tarifa de Wompi (Plan Avanzado, la publicada en wompi.com al 07/10/2026): 2,65 % del valor
    // más $700 por cada pago aprobado, más IVA sobre esa comisión. De aquí sale el renglón
    // «Costo de Transacción» de la factura. Si el comercio tiene otra tarifa, se cambia aquí.
    // El pago con código QR le cuesta menos al comercio (1 %), pero el medio no se conoce
    // antes de pagar: a todos se les cobra la tarifa general.
    public const COMISION_PORCENTAJE = 2.65;
    public const COMISION_FIJA       = 700;
    public const COMISION_IVA        = 19;

    // Cuándo se deja de consultar un intento del que Wompi no dice nada (ver darPorVencida()).
    private const HORAS_SIN_RESPUESTA = 24;
    private const DIAS_EN_PROCESO     = 7;

    private TransaccionWompiModel $transacciones;
    private FacturaModel          $facturas;
    private AuditoriaModel        $auditoria;

    public function __construct()
    {
        $this->transacciones = new TransaccionWompiModel();
        $this->facturas      = new FacturaModel();
        $this->auditoria     = new AuditoriaModel();
    }

    // ── Configuración ────────────────────────────────────────────────────────

    /** La pasarela está encendida solo con las cuatro llaves puestas. */
    public static function activo(): bool
    {
        foreach (['WOMPI_PUBLIC_KEY', 'WOMPI_PRIVATE_KEY', 'WOMPI_EVENTS_SECRET', 'WOMPI_INTEGRITY_SECRET'] as $llave) {
            if (!defined($llave) || constant($llave) === '') {
                return false;
            }
        }
        return true;
    }

    /** Llaves de pruebas (sandbox): los pagos son simulados y no mueven dinero. */
    public static function esPruebas(): bool
    {
        return str_starts_with((string) WOMPI_PUBLIC_KEY, 'pub_test_');
    }

    // WOMPI_API_URL (opcional) redirige las consultas. Sirve solo para probar contra un
    // Wompi falso local, igual que BREVO_API_URL en EmailService.
    private static function urlApi(): string
    {
        if (defined('WOMPI_API_URL')) {
            return rtrim((string) WOMPI_API_URL, '/');
        }
        return self::esPruebas() ? self::API_PRUEBAS : self::API_PRODUCCION;
    }

    /**
     * Comprueba las llaves contra Wompi, para saber si quedaron bien puestas antes de que un
     * titular intente pagar. Devuelve ['comercio' => nombre que Wompi tiene registrado,
     * 'problemas' => lista de lo que falló (vacía si todo está bien)].
     *
     * Hace falta porque una llave privada equivocada no da error al consultar un pago: Wompi
     * responde «no existe» y el pago se quedaría «en proceso» sin que nadie supiera por qué.
     * Los secretos de integridad y de eventos no tienen forma de consultarse: esos solo se
     * confirman haciendo un pago de prueba.
     */
    public function probarConexion(): array
    {
        $ambiente  = self::esPruebas() ? 'test' : 'prod';
        $esperados = [
            'WOMPI_PUBLIC_KEY'       => 'pub_' . $ambiente . '_',
            'WOMPI_PRIVATE_KEY'      => 'prv_' . $ambiente . '_',
            'WOMPI_EVENTS_SECRET'    => $ambiente . '_events_',
            'WOMPI_INTEGRITY_SECRET' => $ambiente . '_integrity_',
        ];
        $problemas = [];
        foreach ($esperados as $llave => $prefijo) {
            if (!str_starts_with((string) constant($llave), $prefijo)) {
                $problemas[] = $llave . ' debería empezar por «' . $prefijo . '» (las cuatro llaves tienen que ser del mismo ambiente)';
            }
        }

        // Esta consulta es pública: va sin la llave privada, para que una privada mala no la dañe.
        [$codigo, $json] = $this->pedir('/merchants/' . rawurlencode((string) WOMPI_PUBLIC_KEY), false);
        $comercio = $codigo === 200 ? (string) ($json['data']['name'] ?? '') : '';
        if ($codigo !== 200) {
            $problemas[] = $codigo === 0
                ? 'No hubo respuesta de Wompi (revisa la conexión del servidor)'
                : 'Wompi no reconoce la llave pública (HTTP ' . $codigo . ')';
        }
        // Una búsqueda cualquiera: con la llave privada correcta responde 200 (lista vacía).
        if ($codigo !== 0 && $this->buscarPorReferencia('HAB-0-PRUEBA-DE-CONEXION') === null) {
            $problemas[] = 'Wompi no acepta la llave privada';
        }
        return ['comercio' => $comercio, 'problemas' => $problemas];
    }

    // ── Ida: mandar al titular a pagar ───────────────────────────────────────

    /**
     * Costo de transacción, en pesos: lo que Wompi cobra por un pago del que a la factura le
     * tienen que entrar $valor pesos limpios. Lo paga el titular, como un renglón aparte.
     *
     * Wompi calcula su comisión sobre TODO lo que se paga, y eso ya incluye este costo: por eso
     * no basta con aplicarle la tarifa a $valor (al conjunto le llegaría menos). Se despeja el
     * total que hay que cobrar:
     *     total = (valor + fija × (1 + IVA)) / (1 − porcentaje × (1 + IVA))
     * y el costo es total − valor, redondeado al peso hacia arriba.
     */
    public static function costoTransaccion(float $valor): int
    {
        if ($valor <= 0) {
            return 0;
        }
        $iva   = 1 + self::COMISION_IVA / 100;
        $total = ($valor + self::COMISION_FIJA * $iva) / (1 - self::COMISION_PORCENTAJE / 100 * $iva);
        return (int) ceil(round($total - $valor, 4));
    }

    /** Referencia del intento. Wompi exige que no se repita: lleva la factura y una parte al azar. */
    public static function nuevaReferencia(int $facturaId): string
    {
        return 'HAB-' . $facturaId . '-' . strtoupper(bin2hex(random_bytes(5)));
    }

    /**
     * Firma de integridad: con ella Wompi comprueba que nadie cambió el valor ni la referencia
     * en el camino. Es el SHA-256 de referencia + centavos + moneda + vencimiento + secreto.
     */
    public static function firmaIntegridad(string $referencia, int $centavos, string $vence): string
    {
        return hash('sha256', $referencia . $centavos . self::MONEDA . $vence . WOMPI_INTEGRITY_SECRET);
    }

    /**
     * Dirección de la página de pago de Wompi para un intento.
     * $cliente (opcional): 'email' y 'nombre', para que el formulario de Wompi salga ya lleno.
     */
    public static function urlPago(string $referencia, int $centavos, array $cliente = []): string
    {
        // Wompi pide la fecha en UTC y con milisegundos: 2026-10-07T20:28:50.000Z
        $vence  = gmdate('Y-m-d\TH:i:s', time() + self::MINUTOS_VIGENCIA * 60) . '.000Z';
        $params = [
            'public-key'          => WOMPI_PUBLIC_KEY,
            'currency'            => self::MONEDA,
            'amount-in-cents'     => $centavos,
            'reference'           => $referencia,
            'signature:integrity' => self::firmaIntegridad($referencia, $centavos, $vence),
            'expiration-time'     => $vence,
        ];
        $retorno = self::urlRetorno();
        if ($retorno !== null) {
            $params['redirect-url'] = $retorno;
        }
        if (!empty($cliente['email'])) {
            $params['customer-data:email'] = $cliente['email'];
        }
        if (!empty($cliente['nombre'])) {
            $params['customer-data:full-name'] = $cliente['nombre'];
        }
        return self::URL_PAGO . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Dirección a la que Wompi devuelve al titular después de pagar, o null si Habbit corre en
     * una dirección local (localhost o una IP, como en XAMPP).
     *
     * Wompi bloquea con un «403 – Request blocked» de CloudFront todo enlace de pago cuyo
     * retorno apunte a localhost o a una IP (comprobado el 07/10/2026): ni siquiera abre la
     * página de pago. En ese caso el retorno no se manda: el titular termina en la página de
     * resultado de Wompi y vuelve a Habbit por su cuenta, y el pago se aplica igual al abrir
     * el estado de cuenta (consulta propia). Con un dominio de verdad esto no pasa.
     */
    public static function urlRetorno(): ?string
    {
        $host = trim(strtolower((string) parse_url(BASE_URL, PHP_URL_HOST)), '[]');
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')
            || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }
        return BASE_URL . 'routes/wompi_retorno.php';
    }

    // ── Vuelta: saber cómo quedó un pago ─────────────────────────────────────

    /** Una transacción por su id de Wompi, o null si no existe o no se pudo consultar. */
    public function consultar(string $wompiId): ?array
    {
        [$codigo, $json] = $this->pedir('/transactions/' . rawurlencode($wompiId));
        if ($codigo === 200 && is_array($json['data'] ?? null)) {
            return $json['data'];
        }
        if ($codigo !== 404) {
            error_log('[Wompi] Consulta de transacción sin resultado (HTTP ' . $codigo . ')');
        }
        return null;
    }

    /**
     * Transacciones que Wompi tiene con esa referencia: [] si ninguna (el titular no llegó
     * a pagar), o null si no se pudo consultar. Hace falta cuando el titular no volvió a
     * Habbit y por eso no se conoce el id que Wompi le dio a su pago.
     */
    public function buscarPorReferencia(string $referencia): ?array
    {
        [$codigo, $json] = $this->pedir('/transactions?reference=' . rawurlencode($referencia));
        $datos = $json['data'] ?? null;
        if ($codigo !== 200 || !is_array($datos)) {
            error_log('[Wompi] Búsqueda por referencia sin resultado (HTTP ' . $codigo . ')');
            return null;
        }
        if (isset($datos['id'])) {
            $datos = [$datos];
        }
        return array_values(array_filter(
            $datos,
            fn ($t) => is_array($t) && ($t['reference'] ?? null) === $referencia
        ));
    }

    /**
     * Comprueba que un evento lo mandó Wompi: él firma con el secreto de eventos los campos
     * que nombra en signature.properties, más el timestamp. Si la firma no coincide, el
     * evento se descarta (cualquiera puede escribirle a la dirección de eventos).
     */
    public static function eventoValido(array $evento): bool
    {
        $firma       = $evento['signature'] ?? null;
        $propiedades = is_array($firma) ? ($firma['properties'] ?? null) : null;
        $recibida    = is_array($firma) ? ($firma['checksum'] ?? null) : null;
        $momento     = $evento['timestamp'] ?? null;
        if (!is_array($propiedades) || !is_string($recibida) || !is_scalar($momento)) {
            return false;
        }
        // Lo que se le va a creer a un cambio de estado tiene que estar cubierto por la firma.
        $necesarias = ['transaction.id', 'transaction.status', 'transaction.amount_in_cents'];
        if (($evento['event'] ?? '') === 'transaction.updated' && array_diff($necesarias, $propiedades)) {
            return false;
        }

        $texto = '';
        foreach ($propiedades as $ruta) {
            $valor = $evento['data'] ?? null;
            foreach (explode('.', (string) $ruta) as $clave) {
                $valor = is_array($valor) ? ($valor[$clave] ?? null) : null;
            }
            if (is_array($valor)) {
                return false;
            }
            $texto .= is_bool($valor) ? ($valor ? 'true' : 'false') : (string) $valor;
        }
        $calculada = hash('sha256', $texto . $momento . WOMPI_EVENTS_SECRET);
        return hash_equals($calculada, strtolower($recibida));
    }

    /** Estado de Wompi → estado de transacciones_wompi. Lo que no es final cuenta como pendiente. */
    public static function estadoDe(string $status): string
    {
        return match (strtoupper($status)) {
            'APPROVED' => 'aprobada',
            'DECLINED' => 'rechazada',
            'VOIDED'   => 'anulada',
            'ERROR'    => 'error',
            default    => 'pendiente',
        };
    }

    /** Nombre legible del medio de pago que informa Wompi (payment_method_type). */
    public static function etiquetaMetodo(?string $tipo): string
    {
        $nombres = [
            'PSE'                  => 'PSE',
            'CARD'                 => 'Tarjeta',
            'NEQUI'                => 'Nequi',
            'DAVIPLATA'            => 'Daviplata',
            'BANCOLOMBIA_TRANSFER' => 'Botón Bancolombia',
            'BANCOLOMBIA_QR'       => 'QR Bancolombia',
            'BANCOLOMBIA_COLLECT'  => 'Corresponsal Bancolombia',
            'PCOL'                 => 'Puntos Colombia',
        ];
        $tipo = strtoupper(trim((string) $tipo));
        return $nombres[$tipo] ?? ($tipo !== '' ? ucwords(strtolower(str_replace('_', ' ', $tipo))) : 'Pago en línea');
    }

    /**
     * Pone al día un intento. Con $datos (lo que ya respondió Wompi) los aplica; sin ellos
     * le pregunta a Wompi. Devuelve la fila como quedó. Nunca lanza excepción: si algo
     * falla lo deja en el log y devuelve el intento como estaba, para reintentar después.
     */
    public function sincronizar(array $tx, ?array $datos = null): array
    {
        if ($tx['estado'] === 'aprobada') {
            return $tx;
        }
        try {
            if ($datos === null) {
                $this->transacciones->marcarRevisada((int) $tx['id']);
                $respondio = true;
                if (!empty($tx['wompi_id'])) {
                    $datos = $this->consultar($tx['wompi_id']);
                } else {
                    $lista     = $this->buscarPorReferencia($tx['referencia']);
                    $respondio = $lista !== null;
                    $datos     = $lista ? self::laMasAvanzada($lista) : null;
                }
                if ($datos === null) {
                    return $this->darPorVencida($tx, $respondio);
                }
            }
            return $this->aplicarResultado($tx, $datos);
        } catch (\Throwable $e) {
            error_log('[Wompi] No se pudo sincronizar ' . $tx['referencia'] . ': ' . self::paraLog($e->getMessage()));
            return $tx;
        }
    }

    /**
     * Consulta los intentos que siguen abiertos: los de un usuario (al abrir su estado de
     * cuenta) o los de todos (cron). Devuelve cuántos pagos se aplicaron en esta pasada.
     */
    public function revisarAbiertas(?int $usuarioId = null, int $limite = 50): int
    {
        $aplicados = 0;
        foreach ($this->transacciones->getParaRevisar($usuarioId, $limite) as $tx) {
            $despues = $this->sincronizar($tx);
            if ($tx['estado'] !== 'aprobada' && $despues['estado'] === 'aprobada' && !empty($despues['aplicada'])) {
                $aplicados++;
            }
        }
        return $aplicados;
    }

    /**
     * Guarda lo que Wompi dice de un intento y, si el pago quedó aprobado, lo aplica a la
     * factura. Todo en una transacción y con la fila del intento bloqueada: el evento de
     * Wompi y el regreso del titular suelen llegar a la vez, y el pago se aplica una sola vez.
     * Lanza excepción si la base de datos falla (el evento responde error y Wompi reintenta).
     */
    public function aplicarResultado(array $tx, array $datos): array
    {
        // No es de este intento: no se toca nada.
        if ((string) ($datos['reference'] ?? '') !== (string) $tx['referencia']) {
            return $tx;
        }

        $estado = self::estadoDe((string) ($datos['status'] ?? ''));
        $campos = ['estado' => $estado];
        if (!empty($datos['id'])) {
            $campos['wompi_id'] = substr((string) $datos['id'], 0, 60);
        }
        if (!empty($datos['payment_method_type'])) {
            $campos['metodo'] = substr((string) $datos['payment_method_type'], 0, 40);
        }
        if (isset($datos['status_message']) && is_string($datos['status_message'])) {
            $campos['detalle'] = mb_substr($datos['status_message'], 0, 255);
        }

        $aviso = null;   // el correo sale después del commit, nunca dentro de la transacción
        $db    = Database::getConnection();
        $db->beginTransaction();
        try {
            $actual = $this->transacciones->bloquear((int) $tx['id']);
            if (!$actual) {
                $db->rollBack();
                return $tx;
            }
            if ($actual['estado'] === 'aprobada') {
                // Ya estaba aplicada (llegó antes por el otro camino). Lo único que cambia algo
                // es que el comercio anule el pago desde Wompi: la factura no se toca sola,
                // queda el registro para que la administración decida.
                if ($estado === 'anulada') {
                    $this->registrarSinAplicar($actual, 'pago_wompi_anulado', 'El pago se anuló en Wompi después de aprobado.');
                }
                $db->commit();
                return $actual;
            }
            if ($estado === 'aprobada') {
                [$campos, $aviso] = $this->aplicarPago($campos + $actual, (int) ($datos['amount_in_cents'] ?? 0), (string) ($datos['currency'] ?? ''));
            }
            $this->transacciones->actualizar((int) $actual['id'], $campos);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        if ($aviso) {
            (new PagoService())->notificar($aviso['factura_id'], $aviso['monto'], $aviso['metodo'], $aviso['referencia'], $aviso['costo']);
        }
        return $campos + $actual;
    }

    // ── Internos ─────────────────────────────────────────────────────────────

    /**
     * Pago aprobado: lo registra en la factura, o deja constancia de por qué no se pudo.
     * Corre dentro de la transacción de aplicarResultado(). $tx ya trae los campos nuevos.
     * Devuelve [campos a guardar en el intento, datos del correo o null].
     */
    private function aplicarPago(array $tx, int $centavosPagados, string $moneda): array
    {
        $campos  = array_intersect_key($tx, array_flip(['estado', 'wompi_id', 'metodo', 'detalle']));
        $factura = $tx['factura_id'] ? $this->facturas->getByIdBloqueando((int) $tx['factura_id']) : false;

        $motivo = match (true) {
            $centavosPagados !== (int) $tx['monto_centavos'] || $moneda !== self::MONEDA
                => 'El valor o la moneda del pago no coinciden con lo que se cobró.',
            !$factura
                => 'La factura ya no existe (se eliminó, o su reserva se canceló).',
            $factura['estado'] === 'pagado'
                => 'La factura ya estaba pagada cuando llegó este pago.',
            default => null,
        };
        if ($motivo !== null) {
            // Dinero recibido que no se aplicó a nada: queda en Auditoría para que la
            // administración lo devuelva o lo abone a otra factura.
            $campos['aplicada'] = 0;
            $campos['detalle']  = $motivo;
            $this->registrarSinAplicar($tx, 'pago_wompi_sin_aplicar', $motivo, $centavosPagados / 100);
            return [$campos, null];
        }

        // De lo que pagó el titular, a la factura entra todo menos el costo de transacción, que
        // se lo queda Wompi: así `pagos` y el recaudo muestran lo que de verdad recibe el conjunto.
        $costo     = (int) ($tx['costo_centavos'] ?? 0);
        $monto     = ($centavosPagados - $costo) / 100;
        $wompiId   = (string) ($tx['wompi_id'] ?? '');
        $usuarioId = (int) ($tx['usuario_id'] ?: $factura['usuario_id']);
        (new PagoService())->registrar($factura, $monto, 'pasarela', $wompiId, $usuarioId, [
            'via'               => 'wompi',
            'referencia'        => $tx['referencia'],
            'wompi_id'          => $wompiId,
            'metodo'            => $tx['metodo'] ?? null,
            'costo_transaccion' => $costo / 100,
        ]);
        $campos['aplicada'] = 1;

        return [$campos, [
            'factura_id' => (int) $factura['id'],
            'monto'      => $centavosPagados / 100,   // el correo muestra todo lo que pagó
            'costo'      => $costo / 100,
            'metodo'     => 'Wompi · ' . self::etiquetaMetodo($tx['metodo'] ?? null),
            'referencia' => $wompiId,
        ]];
    }

    private function registrarSinAplicar(array $tx, string $accion, string $motivo, ?float $monto = null): void
    {
        $this->auditoria->registrar(
            $tx['usuario_id'] ? (int) $tx['usuario_id'] : null,
            $accion,
            'facturas',
            $tx['factura_id'] ? (int) $tx['factura_id'] : null,
            null,
            $monto ?? ((int) $tx['monto_centavos']) / 100,
            ['referencia' => $tx['referencia'], 'wompi_id' => $tx['wompi_id'] ?? null, 'motivo' => $motivo]
        );
        error_log('[Wompi] ' . $accion . ' · ' . $tx['referencia'] . ' · ' . $motivo);
    }

    /**
     * Wompi no tiene nada de este intento (o no respondió). Se deja de consultar cuando ya
     * no puede llegar un pago: si Wompi respondió que no hay transacción y el enlace ya
     * venció, nadie puede pagar con esa referencia; si no respondió, se espera un día.
     * «Vencida» no cierra la puerta: si aun así llega un pago aprobado, se aplica igual.
     */
    private function darPorVencida(array $tx, bool $wompiRespondio): array
    {
        $limite = match (true) {
            $tx['estado'] === 'pendiente' => self::DIAS_EN_PROCESO * 86400,
            $wompiRespondio               => (self::MINUTOS_VIGENCIA + 30) * 60,
            default                       => self::HORAS_SIN_RESPUESTA * 3600,
        };
        if (time() - strtotime((string) $tx['creado_en']) > $limite) {
            $this->transacciones->actualizar((int) $tx['id'], ['estado' => 'vencida']);
            $tx['estado'] = 'vencida';
        }
        return $tx;
    }

    /** De varias transacciones con la misma referencia, la que manda: aprobada > en proceso > el resto. */
    private static function laMasAvanzada(array $lista): ?array
    {
        $peso  = ['APPROVED' => 3, 'PENDING' => 2];
        $mejor = null;
        foreach ($lista as $t) {
            $p = $peso[strtoupper((string) ($t['status'] ?? ''))] ?? 1;
            if ($mejor === null || $p > $mejor[0]) {
                $mejor = [$p, $t];
            }
        }
        return $mejor[1] ?? null;
    }

    /**
     * GET a la API de Wompi, con la llave privada salvo que $conLlave sea false.
     * Devuelve [código HTTP (0 = sin respuesta), JSON o null].
     */
    private function pedir(string $ruta, bool $conLlave = true): array
    {
        if (!function_exists('curl_init')) {
            error_log('[Wompi] Falta la extensión curl de PHP.');
            return [0, null];
        }
        $ch = curl_init(self::urlApi() . $ruta);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $conLlave
                ? ['accept: application/json', 'authorization: Bearer ' . WOMPI_PRIVATE_KEY]
                : ['accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $cuerpo = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($cuerpo === false) {
            error_log('[Wompi] Sin respuesta: ' . self::paraLog(curl_error($ch)));
            return [0, null];
        }
        $json = json_decode((string) $cuerpo, true);
        return [$codigo, is_array($json) ? $json : null];
    }

    // Lo que viene de fuera no entra crudo al log: sin saltos de línea ni caracteres de control.
    private static function paraLog(string $texto): string
    {
        return substr((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $texto), 0, 500);
    }
}
