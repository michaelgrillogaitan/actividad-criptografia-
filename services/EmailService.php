<?php
/**
 * EmailService – Servicio centralizado de correo para Habbit.
 *
 * ── Transporte ───────────────────────────────────────────────────────────────
 *   Se elige solo, según la configuración:
 *     · Brevo (API HTTP) → si BREVO_API_KEY tiene valor. Es el de producción.
 *     · SMTP (PHPMailer) → si está vacía. Queda para el desarrollo local.
 *   Quien llama no se entera: enviar() y enviarLote() funcionan igual con los dos.
 *
 * ── Instalación de PHPMailer ──────────────────────────────────────────────────
 *   composer require phpmailer/phpmailer
 *
 * ── Constantes requeridas (config/config.php) ────────────────────────────────
 *   SMTP_HOST, SMTP_PORT, SMTP_SECURE, SMTP_USER, SMTP_PASS, SMTP_FROM,
 *   SMTP_FROM_NAME, ROOT_DIR
 *   BREVO_API_KEY (vacía = SMTP). Con Brevo, SMTP_FROM / SMTP_FROM_NAME siguen
 *   siendo el remitente, y ese remitente tiene que estar verificado en Brevo.
 *
 * ── Uso básico ───────────────────────────────────────────────────────────────
 *   $email   = new EmailService();
 *   $html    = EmailService::renderPlantilla('ticket_confirmacion', $datos);
 *   $enviado = $email->enviar($destinatario, $asunto, $html);
 *
 * ── Envío masivo ─────────────────────────────────────────────────────────────
 *   $mensajes = [['email' => ..., 'asunto' => ..., 'html' => ...], ...];
 *   $enviados = $email->enviarLote($mensajes, fn($i) => marcarEnviado($i));
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

class EmailService
{
    // Endpoint de correo transaccional de Brevo (API v3). Se puede redirigir definiendo
    // BREVO_API_URL, que solo sirve para probar contra un servidor falso local.
    private const BREVO_URL = 'https://api.brevo.com/v3/smtp/email';

    // Topes de cada petición de enviarLote() con Brevo. La API admite hasta 1000
    // versiones por llamada; el tope en bytes es propio y conservador, para que un
    // lote con un HTML distinto por destinatario (facturas) no arme un cuerpo enorme.
    private const BREVO_MAX_VERSIONES = 1000;
    private const BREVO_MAX_BYTES     = 2000000;

    // Solo existe en modo SMTP: con Brevo no se abre ninguna conexión SMTP
    private ?PHPMailer $mailer = null;
    private bool $usarBrevo;

    public function __construct()
    {
        $this->usarBrevo = defined('BREVO_API_KEY') && BREVO_API_KEY !== '';

        if ($this->usarBrevo) {
            if (!function_exists('curl_init')) {
                throw new \RuntimeException('Brevo necesita la extensión curl de PHP.');
            }
            return;
        }

        $autoload = ROOT_DIR . '/vendor/autoload.php';
        if (!file_exists($autoload)) {
            throw new \RuntimeException(
                'PHPMailer no está instalado. Ejecuta: composer require phpmailer/phpmailer'
            );
        }
        require_once $autoload;

        $this->mailer = new PHPMailer(true);
        $this->configurarSMTP();
    }

    private function configurarSMTP(): void
    {
        ini_set('default_socket_timeout', '10');
        $this->mailer->isSMTP();
        $this->mailer->Host       = SMTP_HOST;
        $this->mailer->SMTPAuth   = true;
        $this->mailer->Username   = SMTP_USER;
        $this->mailer->Password   = SMTP_PASS;
        $this->mailer->SMTPSecure = SMTP_SECURE;
        $this->mailer->Port       = SMTP_PORT;
        $this->mailer->CharSet    = 'UTF-8';
        $this->mailer->Timeout    = 10;

        // Mantiene abierta la conexión SMTP entre envíos. Sin esto PHPMailer
        // rehace TCP + TLS + AUTH en cada correo, lo que vuelve inviables los
        // lotes grandes (facturación masiva, circulares, mora). La cierra __destruct().
        $this->mailer->SMTPKeepAlive = true;

        $this->mailer->setFrom(SMTP_FROM, SMTP_FROM_NAME);
    }

    /**
     * Envía un correo electrónico.
     *
     * Los errores de red o SMTP se registran en el log de PHP sin lanzar
     * excepción, para que un fallo de correo nunca bloquee la operación de BD.
     *
     * @param string  $destinatario  Email del receptor
     * @param string  $asunto        Línea de asunto visible en el cliente de correo
     * @param string  $htmlBody      Cuerpo en HTML (generado con renderPlantilla)
     * @param array[] $adjuntos      [['ruta' => '/ruta/abs.pdf', 'nombre' => 'Factura.pdf']]
     * @return bool   true si el correo se despachó correctamente
     */
    public function enviar(
        string $destinatario,
        string $asunto,
        string $htmlBody,
        array  $adjuntos = []
    ): bool {
        if ($this->usarBrevo) {
            $payload = [
                'to'          => [['email' => $destinatario]],
                'subject'     => $asunto,
                'htmlContent' => $htmlBody,
            ];
            $adjBrevo = $this->adjuntosBrevo($adjuntos);
            if ($adjBrevo) {
                $payload['attachment'] = $adjBrevo;
            }
            return self::esExito($this->enviarBrevo($payload, $destinatario));
        }

        try {
            set_time_limit(30);
            $this->mailer->clearAllRecipients();
            $this->mailer->clearAttachments();

            $this->mailer->addAddress($destinatario);
            $this->mailer->isHTML(true);
            $this->mailer->Subject = $asunto;
            $this->mailer->Body    = $htmlBody;
            $this->mailer->AltBody = strip_tags(
                str_replace(['<br>', '<br/>', '<br />'], "\n", $htmlBody)
            );

            foreach ($adjuntos as $adj) {
                if (!empty($adj['ruta']) && is_readable($adj['ruta'])) {
                    $this->mailer->addAttachment(
                        $adj['ruta'],
                        $adj['nombre'] ?? basename($adj['ruta'])
                    );
                }
            }

            $this->mailer->send();
            return true;

        } catch (PHPMailerException $e) {
            error_log('[EmailService] Error SMTP → ' . self::paraLog($destinatario) . ': ' . self::paraLog($e->getMessage()));
            return false;
        } catch (\Throwable $e) {
            error_log('[EmailService] Error inesperado → ' . self::paraLog($destinatario) . ': ' . self::paraLog($e->getMessage()));
            return false;
        }
    }

    /**
     * Envía muchos correos de una vez (cobro masivo, mora, recordatorios, circulares).
     *
     * Con Brevo los agrupa en `messageVersions`: una sola petición HTTP por tanda de
     * hasta BREVO_MAX_VERSIONES correos, en vez de una conexión por correo. Con SMTP
     * recorre la lista sobre la misma conexión (SMTPKeepAlive).
     *
     * $alEnviar se llama con el índice (la clave en $mensajes) de cada correo en cuanto
     * su tanda sale, para marcarlo como enviado registro por registro y no al final:
     * si el proceso se corta a mitad, lo ya despachado queda registrado.
     *
     * Nunca lanza excepción: igual que enviar(), un fallo se registra en el log.
     *
     * @param array[]       $mensajes  [['email' => ..., 'asunto' => ..., 'html' => ...], ...]
     * @param callable|null $alEnviar  fn(int|string $indice): void
     * @return int          Cantidad de correos despachados
     */
    public function enviarLote(array $mensajes, ?callable $alEnviar = null): int
    {
        // Se conservan las claves: son las que recibe $alEnviar
        $mensajes = array_filter($mensajes, fn($m) => !empty($m['email']));
        if (!$mensajes) {
            return 0;
        }

        $enviados = 0;
        try {
            if (!$this->usarBrevo) {
                foreach ($mensajes as $i => $m) {
                    if ($this->enviar($m['email'], $m['asunto'], $m['html'])) {
                        $enviados++;
                        if ($alEnviar) $alEnviar($i);
                    }
                }
                return $enviados;
            }

            foreach ($this->tandasBrevo($mensajes) as $tanda) {
                $enviados += $this->enviarTandaBrevo($tanda, $alEnviar);
            }
        } catch (\Throwable $e) {
            error_log('[EmailService] Error en el envío por lote: ' . self::paraLog($e->getMessage()));
        }
        return $enviados;
    }

    /**
     * Parte la lista en tandas que respetan los dos topes de Brevo.
     * El HTML solo suma bytes cuando difiere del primero de la tanda, porque es lo
     * único que de verdad viaja repetido (ver enviarTandaBrevo).
     */
    private function tandasBrevo(array $mensajes): array
    {
        $tandas = [];
        $actual = [];
        $bytes  = 0;
        $base   = null;

        foreach ($mensajes as $i => $m) {
            $fijo = strlen($m['email']) + strlen($m['asunto']) + 64;
            $peso = $fijo + ($base !== null && $m['html'] !== $base ? strlen($m['html']) : 0);

            if ($actual && (count($actual) >= self::BREVO_MAX_VERSIONES
                            || $bytes + $peso > self::BREVO_MAX_BYTES)) {
                $tandas[] = $actual;
                $actual   = [];
                $bytes    = 0;
                $base     = null;
            }

            // El primero de cada tanda lleva el HTML global: siempre cuenta entero
            if ($base === null) {
                $base = $m['html'];
                $peso = $fijo + strlen($m['html']);
            }
            $actual[$i] = $m;
            $bytes     += $peso;
        }
        if ($actual) {
            $tandas[] = $actual;
        }
        return $tandas;
    }

    /**
     * Despacha una tanda como una sola petición con messageVersions.
     *
     * El asunto y el HTML globales son los del primer correo; cada versión solo los
     * repite si difieren. En una circular todos llevan el mismo, así que la petición
     * viaja con un HTML y una lista de destinatarios, no con N copias del HTML.
     */
    private function enviarTandaBrevo(array $tanda, ?callable $alEnviar): int
    {
        $primero   = reset($tanda);
        $versiones = [];
        foreach ($tanda as $m) {
            $v = ['to' => [['email' => $m['email']]]];
            if ($m['asunto'] !== $primero['asunto']) $v['subject']     = $m['asunto'];
            if ($m['html']   !== $primero['html'])   $v['htmlContent'] = $m['html'];
            $versiones[] = $v;
        }

        $codigo = $this->enviarBrevo([
            'subject'         => $primero['asunto'],
            'htmlContent'     => $primero['html'],
            'messageVersions' => $versiones,
        ], 'lote de ' . count($tanda));

        if (self::esExito($codigo)) {
            if ($alEnviar) {
                foreach (array_keys($tanda) as $i) $alEnviar($i);
            }
            return count($tanda);
        }

        // Brevo valida la petición entera: una sola dirección mal escrita devuelve 400
        // y rechaza la tanda completa. Solo en ese caso se reintenta uno por uno, para
        // que esa dirección no deje sin correo al resto. Ante un fallo de red o de
        // Brevo (0 o 5xx) no se reintenta: serían cientos de peticiones fallando igual.
        if ($codigo !== 400 || count($tanda) === 1) {
            return 0;
        }
        $enviados = 0;
        foreach ($tanda as $i => $m) {
            if ($this->enviar($m['email'], $m['asunto'], $m['html'])) {
                $enviados++;
                if ($alEnviar) $alEnviar($i);
            }
        }
        return $enviados;
    }

    /**
     * Deja un texto apto para una línea del log: sin saltos de línea ni otros caracteres de
     * control, y acotado a 500 caracteres. Las direcciones de correo y las respuestas de
     * Brevo vienen de fuera; con un salto de línea dentro alguien podría fabricar entradas
     * falsas en el log (inyección de registros).
     */
    private static function paraLog(string $texto): string
    {
        $limpio = str_replace(["\r", "\n"], ' ', $texto);
        return substr((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $limpio), 0, 500);
    }

    /**
     * Hace la llamada HTTP a Brevo y devuelve el código de respuesta (0 si no hubo
     * respuesta). El remitente se añade aquí, así que ningún payload lo trae.
     */
    private function enviarBrevo(array $payload, string $contexto): int
    {
        $contexto = self::paraLog($contexto);
        $payload['sender'] = ['email' => SMTP_FROM, 'name' => SMTP_FROM_NAME];

        try {
            set_time_limit(60);
            $cuerpo = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($cuerpo === false) {
                error_log('[EmailService] Brevo → ' . $contexto . ': no se pudo codificar el JSON');
                return 0;
            }

            $ch = curl_init(defined('BREVO_API_URL') ? BREVO_API_URL : self::BREVO_URL);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $cuerpo,
                CURLOPT_HTTPHEADER     => [
                    'accept: application/json',
                    'content-type: application/json',
                    'api-key: ' . BREVO_API_KEY,
                ],
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $respuesta = curl_exec($ch);
            $codigo    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error     = curl_error($ch);
            curl_close($ch);

            if (!self::esExito($codigo)) {
                error_log('[EmailService] Brevo HTTP ' . $codigo . ' → ' . $contexto . ': '
                    . self::paraLog($error !== '' ? $error : (string) $respuesta));
            }
            return $codigo;

        } catch (\Throwable $e) {
            error_log('[EmailService] Error inesperado (Brevo) → ' . $contexto . ': ' . self::paraLog($e->getMessage()));
            return 0;
        }
    }

    // Adjuntos en el formato de Brevo: contenido en base64 + nombre
    private function adjuntosBrevo(array $adjuntos): array
    {
        $salida = [];
        foreach ($adjuntos as $adj) {
            if (!empty($adj['ruta']) && is_readable($adj['ruta'])) {
                $salida[] = [
                    'content' => base64_encode((string) file_get_contents($adj['ruta'])),
                    'name'    => $adj['nombre'] ?? basename($adj['ruta']),
                ];
            }
        }
        return $salida;
    }

    private static function esExito(int $codigo): bool
    {
        return $codigo >= 200 && $codigo < 300;
    }

    /**
     * Renderiza una plantilla PHP de /views/emails/ y devuelve el HTML resultante.
     *
     * Todas las claves del array $datos se convierten en variables dentro
     * de la plantilla mediante extract(). La plantilla hace echo del HTML
     * final que es capturado por ob_start().
     *
     * @param string $plantilla  Nombre del archivo sin extensión (ej: 'ticket_confirmacion')
     * @param array  $datos      Variables inyectadas en la plantilla
     * @return string            HTML listo para usar como cuerpo del correo
     * @throws \RuntimeException Si la plantilla no existe
     */
    public static function renderPlantilla(string $plantilla, array $datos = []): string
    {
        $archivo = ROOT_DIR . '/views/emails/' . $plantilla . '.php';

        if (!file_exists($archivo)) {
            throw new \RuntimeException(
                "Plantilla de email no encontrada: views/emails/{$plantilla}.php"
            );
        }

        extract($datos, EXTR_SKIP);
        ob_start();
        // include y no include_once a propósito: la misma plantilla se renderiza varias
        // veces en una petición (lotes de mora, cobro masivo); con _once solo saldría la primera.
        include $archivo; // NOSONAR
        return ob_get_clean() ?: '';
    }

    /**
     * Cierra el socket SMTP que SMTPKeepAlive deja abierto.
     * Cerrar la conexión nunca debe propagar un error al exterior.
     */
    public function __destruct()
    {
        try {
            if ($this->mailer !== null) {
                $this->mailer->smtpClose();
            }
        } catch (\Throwable $e) {
            // Silencio deliberado: el destructor no debe lanzar.
        }
    }

}
