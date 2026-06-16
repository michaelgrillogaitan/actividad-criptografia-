<?php
/**
 * Plantilla: Notificación de Multa
 *
 * Variables esperadas:
 *   string  $residente_nombre    → "Juan Pérez"
 *   string  $apartamento_torre   → "Torre B"
 *   string  $apartamento_numero  → "204"
 *   string  $descripcion_multa   → "Ruido excesivo en horas de descanso"
 *   string  $articulo_reglamento → "Art. 35 – Manual de Convivencia" (opcional)
 *   string  $fecha_infraccion    → "2025-06-10"
 *   float   $monto               → 200000
 *   string  $fecha_limite        → "2025-06-30"
 *   string  $base_url            → BASE_URL
 *   bool    $tiene_adjunto       → true si se adjuntó PDF de la infracción
 */

require_once __DIR__ . '/_layout.php';

$nombre    = htmlspecialchars($residente_nombre ?? 'Residente');
$apto      = htmlspecialchars(($apartamento_torre ?? '') . ' – Apto ' . ($apartamento_numero ?? ''));
$desc      = htmlspecialchars($descripcion_multa ?? '');
$articulo  = htmlspecialchars($articulo_reglamento ?? '');
$fechaInf  = emailFmtFecha($fecha_infraccion ?? date('Y-m-d'));
$fechaLim  = emailFmtFecha($fecha_limite ?? date('Y-m-d'));
$monto_f   = emailFmtCOP((float)($monto ?? 0));
$url       = rtrim($base_url ?? '', '/') . '/routes/facturas.php?action=estado';
$adjunto   = !empty($tiene_adjunto);

$filas  = emailFila('Apartamento', $apto);
$filas .= emailFila('Fecha de la infracción', $fechaInf);
if ($articulo) {
    $filas .= emailFila('Normativa aplicada', $articulo);
}
$filas .= emailFila('Descripción', $desc);
$filas .= emailFila('MONTO DE LA MULTA', '<span style="color:#ef4444;font-weight:800">' . $monto_f . '</span>', true);

$notaAdjunto = $adjunto ? '
<div class="alert a-info">
  &#128206;&nbsp; Se ha adjuntado a este correo el <strong>acta de infracción</strong> en formato PDF
  con el detalle completo del reporte.
</div>' : '';

$contenido = <<<HTML
<p class="greeting">Estimado/a {$nombre},</p>

<div class="alert a-danger">
  &#128683;&nbsp; <strong>Notificación de multa registrada en tu cuenta.</strong><br>
  La administración del conjunto ha aplicado una sanción económica según lo estipulado
  en el Reglamento de Propiedad Horizontal.
</div>

<div class="card">
  <div class="card-title">Detalle de la sanción</div>
  {$filas}
</div>

{$notaAdjunto}

<div class="alert a-warn">
  &#128197;&nbsp; <strong>Fecha límite de pago: {$fechaLim}</strong><br>
  El no pago oportuno generará intereses de mora según la tasa configurada por la administración.
</div>

<p class="txt">
  Si consideras que esta multa ha sido aplicada por error, tienes derecho a presentar
  un <strong>recurso de reconsideración</strong> ante la administración dentro de los
  próximos cinco (5) días hábiles.
</p>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ver mi estado de cuenta</a>
</div>

<hr class="hr">
<p class="txt-sm">
  Para más información, comunícate directamente con la administración del conjunto o
  ingresa a la plataforma y crea una PQR.
</p>
HTML;

echo emailLayout(
    $contenido,
    "Notificación de Multa – {$fechaInf} | Habbit",
    "Se ha aplicado una multa de {$monto_f} a tu cuenta. Fecha límite: {$fechaLim}."
);
