<?php
/**
 * Plantilla: Confirmación de radicado de PQR / Ticket
 *
 * Variables esperadas:
 *   string  $residente_nombre  → "Carlos Gómez"
 *   int     $ticket_id         → 47
 *   string  $titulo            → "Filtración en el techo del apartamento"
 *   string  $descripcion       → "Desde el viernes hay una..."
 *   string  $categoria         → "Daños en áreas comunes"
 *   string  $prioridad         → "alta" | "media" | "baja"
 *   string  $fecha_creacion    → "2025-06-14 10:32:00"
 *   string  $base_url          → BASE_URL
 */

require_once __DIR__ . '/_layout.php';

$nombre   = htmlspecialchars($residente_nombre ?? 'Residente');
$id       = (int)($ticket_id ?? 0);
$titulo_h = htmlspecialchars($titulo ?? '');
$desc_h   = htmlspecialchars($descripcion ?? '');
$cat_h    = htmlspecialchars($categoria ?? '');
$prio     = strtolower($prioridad ?? 'media');
$fechaH   = emailFmtFecha(substr($fecha_creacion ?? date('Y-m-d'), 0, 10));
$url      = rtrim($base_url ?? '', '/') . '/views/titular/mis_tickets.php';

$badgeClases = ['alta' => 'b-alta', 'media' => 'b-media', 'baja' => 'b-baja'];
$badgeCls   = $badgeClases[$prio] ?? 'b-gray';
$prioLabel  = ucfirst($prio);

$filas  = emailFila('Número de radicado', '<strong>#' . $id . '</strong>');
$filas .= emailFila('Categoría', $cat_h);
$filas .= emailFila('Prioridad', "<span class=\"badge {$badgeCls}\">{$prioLabel}</span>");
$filas .= emailFila('Fecha de radicado', $fechaH);

$contenido = <<<HTML
<p class="greeting">Hola, {$nombre},</p>

<div class="alert a-ok">
  &#10003;&nbsp; <strong>Tu solicitud ha sido radicada exitosamente.</strong><br>
  Hemos recibido tu PQR y la hemos asignado a la administración para su revisión.
  Te notificaremos cuando haya una respuesta.
</div>

<div class="card">
  <div class="card-title">Resumen del radicado</div>
  {$filas}
</div>

<div class="card" style="border-left-color:#64748b">
  <div class="card-title">Asunto reportado</div>
  <p style="font-size:15px;font-weight:600;color:#0f172a;margin:0 0 8px">{$titulo_h}</p>
  <p style="font-size:14px;line-height:1.75;color:#475569;margin:0">{$desc_h}</p>
</div>

<div class="alert a-info">
  &#8987;&nbsp; El tiempo de respuesta promedio es de <strong>1 a 3 días hábiles</strong> según
  la prioridad asignada. Puedes consultar el estado en cualquier momento desde la plataforma.
</div>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ver mis solicitudes</a>
</div>

<hr class="hr">
<p class="txt-sm">
  Si deseas agregar información adicional a esta solicitud, ingresa a la plataforma y
  usa la sección de respuestas del ticket <strong>#</strong>{$id}.
</p>
HTML;

echo emailLayout(
    $contenido,
    "PQR #$id Radicada – {$titulo_h} | Habbit",
    "Tu solicitud #{$id} fue recibida. Prioridad: {$prioLabel}. Responderemos pronto."
);
