<?php
/**
 * EmailService – Servicio centralizado de correo SMTP para Habbit.
 *
 * ── Instalación de PHPMailer ──────────────────────────────────────────────────
 *   composer require phpmailer/phpmailer
 *
 * ── Constantes requeridas (config/config.php) ────────────────────────────────
 *   SMTP_HOST, SMTP_PORT, SMTP_SECURE, SMTP_USER, SMTP_PASS, SMTP_FROM,
 *   SMTP_FROM_NAME, ROOT_DIR
 *
 * ── Uso básico ───────────────────────────────────────────────────────────────
 *   $email   = new EmailService();
 *   $html    = EmailService::renderPlantilla('ticket_confirmacion', $datos);
 *   $enviado = $email->enviar($destinatario, $asunto, $html);
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

class EmailService
{
    private PHPMailer $mailer;

    public function __construct()
    {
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
            error_log('[EmailService] Error SMTP → ' . $destinatario . ': ' . $e->getMessage());
            return false;
        } catch (\Throwable $e) {
            error_log('[EmailService] Error inesperado → ' . $destinatario . ': ' . $e->getMessage());
            return false;
        }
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
        include $archivo;
        return ob_get_clean() ?: '';
    }

    /**
     * Cierra el socket SMTP que SMTPKeepAlive deja abierto.
     * Cerrar la conexión nunca debe propagar un error al exterior.
     */
    public function __destruct()
    {
        try {
            if (isset($this->mailer)) {
                $this->mailer->smtpClose();
            }
        } catch (\Throwable $e) {
            // Silencio deliberado: el destructor no debe lanzar.
        }
    }

}
