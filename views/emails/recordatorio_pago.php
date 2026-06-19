<?php
/**
 * Plantilla: Recordatorio de pago próximo a vencer
 *
 * Variables esperadas:
 *   string $residente_nombre → "Carlos Gómez"
 *   string $concepto         → "Administración mensual"
 *   string $periodo          → "2025-07-01"
 *   float  $total            → 185000
 *   string $fecha_limite     → "2025-07-20"
 *   int    $dias_restantes   → 5
 *   string $base_url         → BASE_URL
 */

require_once __DIR__ . '/_layout.php';

$nombre      = htmlspecialchars($residente_nombre ?? 'Residente');
$concepto    = htmlspecialchars($concepto ?? '');
$periodo     = emailFmtPeriodo($periodo ?? date('Y-m-01'));
$totalFmt    = emailFmtCOP((float)($total ?? 0));
$vencimiento = emailFmtFecha($fecha_limite ?? date('Y-m-d'));
$dias        = (int)($dias_restantes ?? 5);
$url         = rtrim($base_url ?? '', '/') . '/views/titular/estado_cuenta.php';
$diasLabel   = $dias === 1 ? 'día' : 'días';

$filas  = emailFila('Concepto',   $concepto);
$filas .= emailFila('Período',    $periodo);
$filas .= emailFila('Vence el',   $vencimiento);
$filas .= emailFila('TOTAL A PAGAR', '<span style="color:#1e293b;font-weight:800">' . $totalFmt . '</span>', true);

$contenido = <<<HTML
<p class="greeting">Hola, {$nombre},</p>

<div class="alert a-warn">
  &#9201;&nbsp; <strong>Tu factura vence en {$dias} {$diasLabel}.</strong><br>
  Tienes una obligación pendiente próxima a vencer. Paga a tiempo para evitar intereses de mora.
</div>

<div class="card">
  <div class="card-title">Detalle de la factura</div>
  <table style="width:100%;border-collapse:collapse">
    {$filas}
  </table>
</div>

<p class="txt">
  Puedes revisar y gestionar tus obligaciones desde tu estado de cuenta en la plataforma.
</p>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ver estado de cuenta</a>
</div>

<hr class="hr">
<p class="txt-sm">
  Si ya realizaste el pago, ignora este mensaje. El sistema se actualiza
  dentro de las próximas horas hábiles.
</p>
HTML;

echo emailLayout(
    $contenido,
    'Recordatorio de pago – Habbit',
    "Tu factura de {$concepto} vence en {$dias} {$diasLabel}. Total: {$totalFmt}."
);
