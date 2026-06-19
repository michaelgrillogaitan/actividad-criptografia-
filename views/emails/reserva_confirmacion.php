<?php
/**
 * Plantilla: Confirmación de reserva de espacio común
 *
 * Variables esperadas:
 *   string $residente_nombre → "Carlos Gómez"
 *   string $espacio          → "Salón Social"
 *   string $fecha            → "2025-07-15"
 *   string $hora_inicio      → "14:00"
 *   string $hora_fin         → "17:00"
 *   string $base_url         → BASE_URL
 */

require_once __DIR__ . '/_layout.php';

$nombre     = htmlspecialchars($residente_nombre ?? 'Residente');
$espacio    = htmlspecialchars($espacio ?? '');
$fechaFmt   = emailFmtFecha($fecha ?? date('Y-m-d'));
$horaInicio = htmlspecialchars($hora_inicio ?? '');
$horaFin    = htmlspecialchars($hora_fin ?? '');
$url        = rtrim($base_url ?? '', '/') . '/views/titular/reservas.php';

$filas  = emailFila('Espacio',     $espacio);
$filas .= emailFila('Fecha',       $fechaFmt);
$filas .= emailFila('Hora inicio', $horaInicio);
$filas .= emailFila('Hora fin',    $horaFin);

$contenido = <<<HTML
<p class="greeting">Hola, {$nombre},</p>

<div class="alert a-ok">
  &#10003;&nbsp; <strong>¡Tu reserva ha sido confirmada!</strong><br>
  Hemos registrado tu solicitud de espacio común. A continuación los detalles.
</div>

<div class="card">
  <div class="card-title">Detalles de la reserva</div>
  <table style="width:100%;border-collapse:collapse">
    {$filas}
  </table>
</div>

<p class="txt">
  Recuerda respetar el horario reservado y dejar el espacio en las mismas condiciones
  en que lo encontraste. Si necesitas cancelar, puedes hacerlo desde la plataforma.
</p>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ver mis reservas</a>
</div>
HTML;

echo emailLayout($contenido, 'Reserva confirmada – Habbit', "Tu reserva de {$espacio} el {$fechaFmt} ha sido confirmada.");
