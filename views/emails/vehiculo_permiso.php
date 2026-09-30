<?php
/**
 * Plantilla: resultado de la solicitud de cambio de información de vehículo.
 *
 * Variables esperadas:
 *   string $residente_nombre → "Carlos Gómez"
 *   bool   $aprobado         → true = aprobada, false = denegada
 *   string $codigo           → "A1B2C3" (solo si fue aprobada)
 *   string $respuesta        → texto que escribió el administrador (opcional)
 *   string $base_url         → BASE_URL
 */

require_once __DIR__ . '/_layout.php';

$nombre   = htmlspecialchars($residente_nombre ?? 'Residente');
$codigoH  = htmlspecialchars($codigo ?? '');
$aprob    = !empty($aprobado);
$url      = rtrim($base_url ?? '', '/') . '/views/perfil.php';

$notaAdmin = trim((string) ($respuesta ?? '')) !== ''
    ? '<div class="card"><div class="card-title">Respuesta de la administración</div>'
      . '<p class="txt">' . nl2br(htmlspecialchars($respuesta)) . '</p></div>'
    : '';

if ($aprob) {
    $bloque = <<<HTML
<div class="alert a-ok">
  &#10003;&nbsp; <strong>Tu solicitud fue aprobada.</strong><br>
  Ya puedes actualizar la información de tu vehículo.
</div>

{$notaAdmin}

<div style="background:#f0f9ff;border:2px dashed #38b6ff;border-radius:12px;
            padding:24px;text-align:center;margin:0 0 24px">
  <p style="margin:0 0 6px;font-size:12px;color:#64748b;text-transform:uppercase;
            letter-spacing:0.08em;font-weight:600">
    Código de aprobación
  </p>
  <p style="margin:0;font-size:34px;font-weight:900;letter-spacing:0.25em;color:#0369a1">
    {$codigoH}
  </p>
</div>

<p class="txt">
  Entra a tu perfil, pega este código en <strong>«Código de aprobación»</strong> y
  el formulario de vehículo se habilitará. El código sirve <strong>una sola vez</strong>:
  al guardar los cambios se consume y el formulario vuelve a bloquearse.
</p>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ir a mi perfil</a>
</div>
HTML;
    $asunto  = 'Cambio de información de vehículo aprobado – Habbit';
    $resumen = 'Tu solicitud fue aprobada. Código de aprobación: ' . $codigoH;
} else {
    $bloque = <<<HTML
<div class="alert a-warn">
  &#9888;&nbsp; <strong>Tu solicitud fue denegada.</strong><br>
  La información de tu vehículo no se modificó.
</div>

{$notaAdmin}

<p class="txt">
  Si consideras que fue un error o necesitas aclarar algo, comunícate con la
  administración del conjunto.
</p>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ir a mi perfil</a>
</div>
HTML;
    $asunto  = 'Cambio de información de vehículo denegado – Habbit';
    $resumen = 'Tu solicitud de cambio de información de vehículo fue denegada.';
}

$contenido = '<p class="greeting">Hola, ' . $nombre . ',</p>' . $bloque;

echo emailLayout($contenido, $asunto, $resumen);
