<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/FacturaModel.php';
require_once __DIR__ . '/../models/ReservaModel.php';
require_once __DIR__ . '/../models/AuditoriaModel.php';
require_once __DIR__ . '/EmailService.php';

/**
 * Lo que pasa cuando un titular paga una factura, en un solo sitio: fila en `pagos`, factura
 * pagada, reserva confirmada (si la factura era de una reserva), auditoría y correo.
 *
 * Lo usa el pago en línea (WompiService), que es la única forma en que paga un titular, y
 * FacturaController::registrarPago(), que desde el 07/10/2026 rechaza al titular y quedó
 * sin pantalla que lo llame. El botón «Pagado» del administrador
 * (FacturaController::marcarPagado()) sigue aparte, porque no crea fila en `pagos`.
 */
class PagoService
{
    private FacturaModel   $facturas;
    private ReservaModel   $reservas;
    private AuditoriaModel $auditoria;

    public function __construct()
    {
        $this->facturas  = new FacturaModel();
        $this->reservas  = new ReservaModel();
        $this->auditoria = new AuditoriaModel();
    }

    /**
     * Registra el pago de $factura. NO abre ni cierra la transacción: la maneja quien llama,
     * porque el pago en línea mete en la misma el bloqueo y la actualización de su intento.
     * $usuarioId es quien paga: queda en pagos.usuario_id y en la auditoría.
     */
    public function registrar(
        array   $factura,
        float   $monto,
        ?string $metodo,
        string  $referencia,
        int     $usuarioId,
        array   $datosAuditoria = []
    ): void {
        $facturaId = (int) $factura['id'];

        Database::getConnection()->prepare(
            "INSERT INTO pagos (factura_id, usuario_id, monto_pagado, metodo, referencia) VALUES (?,?,?,?,?)"
        )->execute([
            $facturaId,
            $usuarioId,
            $monto,
            $metodo,
            $referencia,
        ]);

        $this->facturas->marcarPagado($facturaId);

        // Si la factura corresponde a una reserva, el pago es lo que la confirma
        $this->reservas->confirmarPorFactura($facturaId);

        $this->auditoria->registrar(
            $usuarioId,
            'pago_registrado',
            'facturas',
            $facturaId,
            (float) $factura['total'],
            $monto,
            $datosAuditoria
        );
    }

    /**
     * Correo al titular por un pago ya registrado. Devuelve la reserva si la factura era de
     * una (quien llama la usa para mostrar el código o redirigir a Reservas), o null.
     * $metodo es lo que se muestra en el correo: una de las claves de la plantilla
     * (transferencia, efectivo, pasarela) o un texto ya listo («Wompi · PSE»).
     * $monto es todo lo que pagó el titular; $costoTransaccion, la parte de ese monto que
     * cobró la pasarela (el correo la muestra en un renglón aparte si no es 0).
     */
    public function notificar(int $facturaId, float $monto, ?string $metodo, string $referencia, float $costoTransaccion = 0.0): ?array
    {
        // Si la factura era de una reserva, el correo que corresponde es el de reserva confirmada
        $reserva = $this->reservas->getPorFactura($facturaId);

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
                $row = Database::getConnection()->prepare(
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
                        'monto_pagado'     => $monto,
                        'metodo'           => $metodo,
                        'referencia'       => $referencia,
                        'costo_transaccion' => $costoTransaccion,
                        'fecha_pago'       => date('Y-m-d'),
                        'base_url'         => BASE_URL,
                    ]);
                    $mailer->enviar($datos['email'], 'Confirmación de pago – Habbit', $html);
                }
            }
        } catch (\Throwable) {}

        return $reserva;
    }
}
