<?php
/**
 * Plantilla: Aviso de cartera en mora
 *
 * Variables esperadas:
 *   string $residente_nombre  → "Juan Pérez"
 *   int    $cantidad_mora     → 2
 *   float  $total_mora        → 350000
 *   string $base_url          → BASE_URL
 */

require_once __DIR__ . '/_layout.php';

$nombre   = htmlspecialchars($residente_nombre ?? 'Residente');
$cantidad = (int)($cantidad_mora ?? 0);
$totalFmt = emailFmtCOP((float)($total_mora ?? 0));
$url      = rtrim($base_url ?? '', '/') . '/routes/facturas.php?action=estado';
$label    = $cantidad === 1 ? 'factura' : 'facturas';

$contenido = <<<HTML
<p class="greeting">Estimado/a {$nombre},</p>

<div class="alert a-danger">
  &#9888;&nbsp; <strong>Tienes {$cantidad} {$label} en mora.</strong><br>
  Tu cuenta presenta obligaciones vencidas pendientes de pago. Por favor regulariza
  tu situación a la brevedad para evitar el incremento de intereses.
</div>

<div class="card">
  <div class="card-title">Resumen de tu cartera</div>
  <table style="width:100%;border-collapse:collapse">
    <tr style="border-bottom:1px solid #f1f5f9">
      <td style="padding:10px 0;color:#64748b;font-size:13px">Facturas en mora</td>
      <td style="padding:10px 0;text-align:right;font-weight:600;color:#0f172a;font-size:14px">{$cantidad}</td>
    </tr>
    <tr>
      <td style="padding:12px 0;color:#64748b;font-size:13px;font-weight:700">TOTAL EN MORA</td>
      <td style="padding:12px 0;text-align:right;font-weight:800;color:#ef4444;font-size:16px">{$totalFmt}</td>
    </tr>
  </table>
</div>

<p class="txt">
  Los intereses de mora se calculan diariamente según la tasa configurada por la administración.
  Regularizar tu pago lo antes posible minimizará los cargos adicionales.
</p>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ver mi estado de cuenta</a>
</div>

<hr class="hr">
<p class="txt-sm">
  Si tienes dudas sobre estas facturas, ingresa a la plataforma o contacta directamente
  con la administración del conjunto.
</p>
HTML;

echo emailLayout(
    $contenido,
    'Aviso de mora – Habbit',
    "Tienes {$cantidad} {$label} en mora por un total de {$totalFmt}. Regulariza pronto."
);
