<?php
/**
 * Plantilla: Cancelación de reserva de espacio común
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
// Opcional: por qué se canceló. Lo manda el cron cuando la cancela el vencimiento
// del plazo de pago; en la cancelación manual no llega y el bloque no se pinta.
$motivoH    = htmlspecialchars($motivo ?? '');
$motivoTxt  = $motivoH !== '' ? "<br>{$motivoH}" : '';

$filas  = emailFila('Espacio',     $espacio);
$filas .= emailFila('Fecha',       $fechaFmt);
$filas .= emailFila('Hora inicio', $horaInicio);
$filas .= emailFila('Hora fin',    $horaFin);

$contenido = <<<HTML
<p class="greeting">Hola, {$nombre},</p>

<div class="alert a-warn">
  &#9888;&nbsp; <strong>Tu reserva ha sido cancelada.</strong><br>
  La siguiente reserva fue cancelada en la plataforma Habbit.{$motivoTxt}
</div>

<div class="card">
  <div class="card-title">Reserva cancelada</div>
  <table style="width:100%;border-collapse:collapse">
    {$filas}
  </table>
</div>

<p class="txt">
  Si no realizaste esta cancelación o tienes alguna duda, comunícate con
  la administración del conjunto.
</p>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ver mis reservas</a>
</div>
HTML;

echo emailLayout($contenido, 'Reserva cancelada – Habbit', "Tu reserva de {$espacio} el {$fechaFmt} fue cancelada.");
