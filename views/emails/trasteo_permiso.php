<?php
/**
 * Plantilla: resultado de la solicitud de ingreso de trasteo.
 *
 * Variables esperadas:
 *   string $residente_nombre → "Carlos Gómez"
 *   bool   $autorizado       → true = autorizada, false = denegada
 *   string $codigo           → "A1B2C3" (solo si fue autorizada)
 *   string $respuesta        → nota del administrador o motivo de la negación
 *   string $base_url         → BASE_URL
 */

require_once __DIR__ . '/_layout.php';

$nombre  = htmlspecialchars($residente_nombre ?? 'Residente');
$codigoH = htmlspecialchars($codigo ?? '');
$aut     = !empty($autorizado);
$url     = rtrim($base_url ?? '', '/') . '/views/titular/mis_tickets.php';

$notaAdmin = trim((string) ($respuesta ?? '')) !== ''
    ? '<div class="card"><div class="card-title">'
      . ($aut ? 'Nota de la administración' : 'Motivo de la decisión')
      . '</div><p class="txt">' . nl2br(htmlspecialchars($respuesta)) . '</p></div>'
    : '';

if ($aut) {
    $bloque = <<<HTML
<div class="alert a-ok">
  &#10003;&nbsp; <strong>Tu solicitud de ingreso de trasteo fue autorizada.</strong><br>
  Ya puedes presentar el código en portería el día del trasteo.
</div>

{$notaAdmin}

<div style="background:#f0f9ff;border:2px dashed #38b6ff;border-radius:12px;
            padding:24px;text-align:center;margin:0 0 24px">
  <p style="margin:0 0 6px;font-size:12px;color:#64748b;text-transform:uppercase;
            letter-spacing:0.08em;font-weight:600">
    Código de portería
  </p>
  <p style="margin:0;font-size:34px;font-weight:900;letter-spacing:0.25em;color:#0369a1">
    {$codigoH}
  </p>
</div>

<p class="txt">
  Presenta este código en portería el día del trasteo. El celador lo validará
  en <strong>«Reservas y Autorizaciones»</strong>. El código sirve
  <strong>una sola vez</strong>.
</p>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ver mis solicitudes</a>
</div>
HTML;
    $asunto  = 'Solicitud de ingreso de trasteo autorizada – Habbit';
    $resumen = 'Tu solicitud de ingreso de trasteo fue autorizada. Código de portería: ' . $codigoH;
} else {
    $bloque = <<<HTML
<div class="alert a-warn">
  &#9888;&nbsp; <strong>Tu solicitud de ingreso de trasteo fue denegada.</strong><br>
  El ingreso no fue autorizado por la administración.
</div>

{$notaAdmin}

<p class="txt">
  Si consideras que fue un error o necesitas aclarar algo, comunícate con la
  administración del conjunto.
</p>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ver mis solicitudes</a>
</div>
HTML;
    $asunto  = 'Solicitud de ingreso de trasteo denegada – Habbit';
    $resumen = 'Tu solicitud de ingreso de trasteo fue denegada.';
}

$contenido = '<p class="greeting">Hola, ' . $nombre . ',</p>' . $bloque;

echo emailLayout($contenido, $asunto, $resumen);
