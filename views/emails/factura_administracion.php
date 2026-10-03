<?php
/**
 * Plantilla: Notificación de cobro de Administración
 *
 * Variables esperadas (pasar como $datos a EmailService::renderPlantilla):
 *   string  $residente_nombre    → "María López"
 *   string  $apartamento_torre   → "Torre A"
 *   string  $apartamento_numero  → "101"
 *   string  $periodo             → "2025-06-01" (o "2025-06")
 *   float   $monto_base          → 350000
 *   float   $cargo_gestion       → 1000
 *   float   $cargo_mora          → 0 (0 si no hay mora)
 *   float   $total               → 351000
 *   string  $fecha_limite        → "2025-06-15"
 *   string  $base_url            → BASE_URL
 *   float   $descuento_monto     → 20000 (opcional; 0 o ausente = sin descuento)
 *   string  $descuento_hasta     → "2025-06-10 14:30" (opcional; hasta cuándo aplica)
 */

require_once __DIR__ . '/_layout.php';

$nombre     = htmlspecialchars($residente_nombre ?? 'Residente');
$conceptoN  = htmlspecialchars($concepto_nombre ?? 'Administración');
$apto       = htmlspecialchars(($apartamento_torre ?? '') . ' – Apto ' . ($apartamento_numero ?? ''));
$periodo_f  = emailFmtPeriodo($periodo ?? date('Y-m-01'));
$limite_f  = emailFmtFecha($fecha_limite ?? date('Y-m-d'));
$mBase     = (float)($monto_base   ?? 0);
$mGestion  = (float)($cargo_gestion ?? 0);
$mMora     = (float)($cargo_mora    ?? 0);
$mTotal    = (float)($total         ?? ($mBase + $mGestion + $mMora));
$url       = rtrim($base_url ?? '', '/') . '/routes/facturas.php?action=estado';

$hasMora   = $mMora > 0;

// Descuento por pago puntual (opcional): solo se pinta si llega un monto > 0
$mDesc      = (float)($descuento_monto ?? 0);
$alertaDesc = '';
if ($mDesc > 0 && !empty($descuento_hasta)) {
    $hastaTs    = strtotime($descuento_hasta);
    $hastaF     = emailFmtFecha(date('Y-m-d', $hastaTs)) . ' a las ' . date('g:i a', $hastaTs);
    $conDesc    = emailFmtCOP(max(0, $mTotal - $mDesc));
    $alertaDesc = '
<div class="alert a-ok">
  &#127873;&nbsp; <strong>Descuento por pago puntual: ' . emailFmtCOP($mDesc) . '</strong><br>
  Si pagas hasta el <strong>' . $hastaF . '</strong>, pagas solo <strong>' . $conDesc . '</strong>.
</div>';
}

$filas  = emailFila('Período', $periodo_f);
$filas .= emailFila('Apartamento', $apto);
$filas .= emailFila($conceptoN, emailFmtCOP($mBase));
$filas .= emailFila('Cargo de gestión', emailFmtCOP($mGestion));
if ($hasMora) {
    $filas .= emailFila('Interés por mora', '<span style="color:#ef4444;font-weight:700">' . emailFmtCOP($mMora) . '</span>');
}
$filas .= emailFila('TOTAL A PAGAR', emailFmtCOP($mTotal), true);

$alertaMora = $hasMora ? '
<div class="alert a-warn">
  &#9888;&nbsp; Tu factura incluye <strong>interés por mora</strong>. Realiza el pago cuanto antes para evitar cargos adicionales.
</div>' : '';

$contenido = <<<HTML
<p class="greeting">Hola, {$nombre},</p>
<p class="txt">
  Se ha generado tu cobro de <strong>{$conceptoN}</strong> correspondiente al período
  <strong>{$periodo_f}</strong>. A continuación encontrarás el resumen de tu factura.
</p>

{$alertaMora}

<div class="card">
  <div class="card-title">Detalle de la factura</div>
  {$filas}
</div>

{$alertaDesc}

<div class="alert a-info">
  &#128197;&nbsp; <strong>Fecha límite de pago: {$limite_f}</strong><br>
  Ingresa a la plataforma para realizar tu pago en línea y descargar el comprobante.
</div>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ver mi estado de cuenta</a>
</div>

<hr class="hr">
<p class="txt-sm">
  Si ya realizaste este pago, por favor ignora este mensaje o comunícate con la administración
  del conjunto para validar el registro.
</p>
HTML;

echo emailLayout(
    $contenido,
    "{$conceptoN} – {$periodo_f} | Habbit",
    "Tu factura de {$conceptoN} por " . emailFmtCOP($mTotal) . " vence el {$limite_f}."
);
