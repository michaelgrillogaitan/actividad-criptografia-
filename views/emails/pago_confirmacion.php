<?php
/**
 * Plantilla: Confirmación de pago registrado
 *
 * Variables esperadas:
 *   string  $residente_nombre  → "Carlos Gómez"
 *   string  $concepto          → "Administración mensual"
 *   string  $periodo           → "2025-06-01"
 *   float   $monto_pagado      → 185000
 *   string  $metodo            → "transferencia" | "efectivo" | "pasarela"
 *   string  $referencia        → "TXN-2025-001234" (opcional)
 *   float   $costo_transaccion → 10662 (opcional): lo que cobró la pasarela, incluido en $monto_pagado
 *   string  $fecha_pago        → "2025-06-14"
 *   string  $base_url          → BASE_URL
 */

require_once __DIR__ . '/_layout.php';

$nombre   = htmlspecialchars($residente_nombre ?? 'Residente');
$concepto = htmlspecialchars($concepto ?? '');
$periodo  = emailFmtPeriodo($periodo ?? date('Y-m-01'));
$monto    = emailFmtCOP((float)($monto_pagado ?? 0));
$metodosLabel = [
    'transferencia' => 'Transferencia bancaria',
    'efectivo'      => 'Efectivo',
    'pasarela'      => 'Pasarela de pagos',
];
$metodoH  = htmlspecialchars($metodosLabel[$metodo ?? ''] ?? ucfirst($metodo ?? ''));
$refH     = htmlspecialchars($referencia ?? '');
$fechaH   = emailFmtFecha($fecha_pago ?? date('Y-m-d'));
$url      = rtrim($base_url ?? '', '/') . '/views/titular/estado_cuenta.php';

$filas  = emailFila('Concepto', $concepto);
$filas .= emailFila('Período', $periodo);
$filas .= emailFila('Método de pago', $metodoH);
if ($refH) {
    $filas .= emailFila('Referencia', $refH);
}
$filas .= emailFila('Fecha de pago', $fechaH);
// Pago en línea: lo que cobró la pasarela, que ya va incluido en el monto pagado
if (!empty($costo_transaccion)) {
    $filas .= emailFila('Costo de transacción (incluido)', emailFmtCOP((float) $costo_transaccion));
}
$filas .= emailFila('MONTO PAGADO', '<span style="color:#16a34a;font-weight:800">' . $monto . '</span>', true);

$contenido = <<<HTML
<p class="greeting">Hola, {$nombre},</p>

<div class="alert a-ok">
  &#10003;&nbsp; <strong>Tu pago ha sido registrado exitosamente.</strong><br>
  Hemos recibido y procesado tu pago. A continuación encontrarás el resumen del comprobante.
</div>

<div class="card">
  <div class="card-title">Resumen del pago</div>
  {$filas}
</div>

<div class="alert a-info">
  &#128203;&nbsp; Puedes consultar el estado actualizado de tu cuenta en cualquier momento
  desde la plataforma.
</div>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ver mi estado de cuenta</a>
</div>

<hr class="hr">
<p class="txt-sm">
  Si crees que este pago fue registrado por error, contacta a la administración del conjunto
  a la brevedad posible.
</p>
HTML;

echo emailLayout(
    $contenido,
    'Confirmación de pago – ' . $periodo . ' | Habbit',
    "Pago de {$monto} registrado correctamente. Concepto: {$concepto}."
);
