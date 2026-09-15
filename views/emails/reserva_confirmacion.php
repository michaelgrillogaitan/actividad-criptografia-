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
 *   string $codigo           → "A1B2C3" (código a mostrar en portería)
 *   string $base_url         → BASE_URL
 */

require_once __DIR__ . '/_layout.php';

$nombre     = htmlspecialchars($residente_nombre ?? 'Residente');
$espacio    = htmlspecialchars($espacio ?? '');
$fechaFmt   = emailFmtFecha($fecha ?? date('Y-m-d'));
$horaInicio = htmlspecialchars($hora_inicio ?? '');
$horaFin    = htmlspecialchars($hora_fin ?? '');
$codigoH    = htmlspecialchars($codigo ?? '');
$url        = rtrim($base_url ?? '', '/') . '/views/titular/reservas.php';

$filas  = emailFila('Espacio',     $espacio);
$filas .= emailFila('Fecha',       $fechaFmt);
$filas .= emailFila('Hora inicio', $horaInicio);
$filas .= emailFila('Hora fin',    $horaFin);

$bloqueCodigo = $codigoH === '' ? '' : <<<HTML
<div class="card">
  <div class="card-title">Código de confirmación</div>
  <p class="txt" style="font-size:26px;font-weight:700;letter-spacing:4px;margin:6px 0">{$codigoH}</p>
  <p class="txt-sm">Muéstralo al administrador o al celador el día de tu reserva.</p>
</div>
HTML;

$contenido = <<<HTML
<p class="greeting">Hola, {$nombre},</p>

<div class="alert a-ok">
  &#10003;&nbsp; <strong>¡Tu reserva ha sido confirmada!</strong><br>
  Recibimos el pago de tu reserva. A continuación los detalles.
</div>

<div class="card">
  <div class="card-title">Detalles de la reserva</div>
  <table style="width:100%;border-collapse:collapse">
    {$filas}
  </table>
</div>

{$bloqueCodigo}

<p class="txt">
  Recuerda respetar el horario reservado y dejar el espacio en las mismas condiciones
  en que lo encontraste. Si necesitas cancelar, puedes hacerlo desde la plataforma.
</p>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ver mis reservas</a>
</div>
HTML;

echo emailLayout($contenido, 'Reserva confirmada – Habbit', "Tu reserva de {$espacio} el {$fechaFmt} ha sido confirmada.");
