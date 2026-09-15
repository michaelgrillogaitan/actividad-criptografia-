<?php
/**
 * Plantilla: Llamado de atención a un titular
 *
 * Variables esperadas:
 *   string $residente_nombre → "Carlos Gómez"
 *   string $motivo           → "Ruido en horario nocturno"
 *   string $descripcion      → Detalle de la situación
 *   string $emisor_nombre    → "Luisa Martínez"
 *   string $emisor_rol       → "Convivencia"
 *   string $fecha            → "2025-07-15"
 *   string $base_url         → BASE_URL
 */

require_once __DIR__ . '/_layout.php';

$nombre      = htmlspecialchars($residente_nombre ?? 'Residente');
$motivoH     = htmlspecialchars($motivo ?? '');
$descripcionH = nl2br(htmlspecialchars($descripcion ?? ''));
$emisorH     = htmlspecialchars($emisor_nombre ?? 'Administración');
$emisorRolH  = htmlspecialchars($emisor_rol ?? '');
$fechaFmt    = emailFmtFecha($fecha ?? date('Y-m-d'));
$url         = rtrim($base_url ?? '', '/') . '/views/titular/dashboard.php';

$filas  = emailFila('Motivo',   $motivoH);
$filas .= emailFila('Fecha',    $fechaFmt);
$filas .= emailFila('Emitido por', $emisorH . ($emisorRolH !== '' ? ' (' . $emisorRolH . ')' : ''));

$contenido = <<<HTML
<p class="greeting">Hola, {$nombre},</p>

<div class="alert a-warn">
  &#9888;&nbsp; <strong>Has recibido un llamado de atención.</strong><br>
  La administración del conjunto registró la siguiente novedad relacionada con tu unidad.
</div>

<div class="card">
  <div class="card-title">Detalle del llamado</div>
  <table style="width:100%;border-collapse:collapse">
    {$filas}
  </table>
</div>

<div class="resp">
  <div class="resp-lbl">&#128221; Descripción</div>
  <p class="resp-txt">{$descripcionH}</p>
</div>

<p class="txt">
  Este llamado permanecerá visible en tu panel de inicio hasta que la administración,
  el comité de convivencia o el personal de portería lo retire. Si consideras que se
  trata de un error, comunícate con la administración del conjunto.
</p>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ver en la plataforma</a>
</div>
HTML;

echo emailLayout(
    $contenido,
    'Llamado de atención – Habbit',
    "Has recibido un llamado de atención: {$motivoH}."
);
