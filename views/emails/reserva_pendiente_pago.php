<?php
/**
 * Plantilla: Reserva registrada, pendiente del pago que la confirma
 *
 * Variables esperadas:
 *   string $residente_nombre → "Carlos Gómez"
 *   string $espacio          → "Salón Social"
 *   string $fecha            → "2025-07-15"
 *   string $hora_inicio      → "14:00"
 *   string $hora_fin         → "17:00"
 *   float  $horas            → 3
 *   float  $precio_hora      → 20000
 *   float  $precio_total     → 60000
 *   float  $cargo_gestion    → 1000
 *   string $codigo           → "A1B2C3"
 *   string $base_url         → BASE_URL
 */

require_once __DIR__ . '/_layout.php';

$nombre     = htmlspecialchars($residente_nombre ?? 'Residente');
$espacioH   = htmlspecialchars($espacio ?? '');
$fechaFmt   = emailFmtFecha($fecha ?? date('Y-m-d'));
$horaInicio = htmlspecialchars($hora_inicio ?? '');
$horaFin    = htmlspecialchars($hora_fin ?? '');
$codigoH    = htmlspecialchars($codigo ?? '');
$horasNum   = (float) ($horas ?? 0);
$precioHora = (float) ($precio_hora ?? 0);
$total      = (float) ($precio_total ?? 0);
$gestion    = (float) ($cargo_gestion ?? 0);
$url        = rtrim($base_url ?? '', '/') . '/views/titular/estado_cuenta.php';
$horasLim   = (int) ($horas_limite ?? 24);
$limiteFmt  = !empty($limite_pago)
            ? date('d/m/Y \a \l\a\s H:i', strtotime($limite_pago))
            : '';

$horasTxt = rtrim(rtrim(number_format($horasNum, 1, ',', '.'), '0'), ',');

$filas  = emailFila('Espacio',          $espacioH);
$filas .= emailFila('Fecha',            $fechaFmt);
$filas .= emailFila('Horario',          $horaInicio . ' – ' . $horaFin . ' (' . $horasTxt . ' h)');
$filas .= emailFila('Valor por hora',   emailFmtCOP($precioHora));
$filas .= emailFila('Subtotal reserva', emailFmtCOP($total));
$filas .= emailFila('Cargo de gestión', emailFmtCOP($gestion));
$filas .= emailFila('Total a pagar',    emailFmtCOP($total + $gestion), true);

$contenido = <<<HTML
<p class="greeting">Hola, {$nombre},</p>

<div class="alert a-warn">
  &#9888;&nbsp; <strong>Tu reserva está pendiente de pago.</strong><br>
  Generamos el recibo correspondiente. La reserva quedará <strong>confirmada únicamente
  cuando el pago sea registrado</strong>.
</div>

<div class="card">
  <div class="card-title">Detalles de la reserva</div>
  <table style="width:100%;border-collapse:collapse">
    {$filas}
  </table>
</div>

<div class="card">
  <div class="card-title">Código de confirmación</div>
  <p class="txt" style="font-size:26px;font-weight:700;letter-spacing:4px;margin:6px 0">{$codigoH}</p>
  <p class="txt-sm">
    Deberás mostrar este código al administrador o al celador el día de tu reserva.
    También lo puedes consultar en cualquier momento desde la sección Reservas de la plataforma.
  </p>
</div>

<div class="alert a-warn">
  &#9888;&nbsp; <strong>Tienes {$horasLim} horas para pagar esta reserva.</strong><br>
  Si no registramos el pago antes del {$limiteFmt}, la reserva se cancelará
  automáticamente y el horario volverá a quedar libre para otros residentes.
</div>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ir a pagar mi reserva</a>
</div>
HTML;

echo emailLayout(
    $contenido,
    'Reserva pendiente de pago – Habbit',
    "Tu reserva de {$espacioH} el {$fechaFmt} está pendiente de pago."
);
