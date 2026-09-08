<?php
/**
 * Plantilla: Notificación al administrador de nueva solicitud/ticket
 *
 * Variables esperadas:
 *   string  $admin_nombre     → "Carlos Administrador"
 *   string  $creador_nombre   → "María López"
 *   string  $creador_rol      → "Titular" | "Celador"
 *   int     $ticket_id        → 47
 *   string  $titulo           → "Filtración en el techo"
 *   string  $descripcion      → "Desde el viernes..."
 *   string  $categoria        → "Daños en áreas comunes"
 *   string  $prioridad        → "urgente" | "media" | "baja"
 *   string  $fecha_creacion   → "2025-06-14 10:32:00"
 *   string  $base_url         → BASE_URL
 */

require_once __DIR__ . '/_layout.php';

$nombre     = htmlspecialchars($admin_nombre    ?? 'Administrador');
$creadorN   = htmlspecialchars($creador_nombre  ?? 'Residente');
$creadorRol = htmlspecialchars($creador_rol     ?? 'Usuario');
$id         = (int)($ticket_id ?? 0);
$tituloH    = htmlspecialchars($titulo          ?? '');
$descH      = htmlspecialchars($descripcion     ?? '');
$catH       = htmlspecialchars($categoria       ?? '');
$prio       = strtolower($prioridad ?? 'media');
$fechaH     = emailFmtFecha(substr($fecha_creacion ?? date('Y-m-d'), 0, 10));
$url        = rtrim($base_url ?? '', '/') . '/views/administrador/tickets.php';

$badgeClases = ['urgente' => 'b-alta', 'media' => 'b-media', 'baja' => 'b-baja'];
$badgeCls    = $badgeClases[$prio] ?? 'b-gray';
$prioLabel   = ucfirst($prio);

$filas  = emailFila('Radicado',   '<strong>#' . $id . '</strong>');
$filas .= emailFila('Solicitante', "{$creadorN} <span style='color:#64748b;font-size:12px'>({$creadorRol})</span>");
$filas .= emailFila('Categoría',  $catH);
$filas .= emailFila('Prioridad',  "<span class=\"badge {$badgeCls}\">{$prioLabel}</span>");
$filas .= emailFila('Fecha',      $fechaH);

$contenido = <<<HTML
<p class="greeting">Hola, {$nombre},</p>

<div class="alert a-warn">
  &#128276;&nbsp; <strong>Nueva solicitud recibida.</strong><br>
  {$creadorN} ({$creadorRol}) ha radicado una nueva PQR que requiere tu atención.
</div>

<div class="card">
  <div class="card-title">Detalles del radicado</div>
  {$filas}
</div>

<div class="card" style="border-left-color:#64748b">
  <div class="card-title">Asunto reportado</div>
  <p style="font-size:15px;font-weight:600;color:#0f172a;margin:0 0 8px">{$tituloH}</p>
  <p style="font-size:14px;line-height:1.75;color:#475569;margin:0">{$descH}</p>
</div>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ver solicitudes pendientes</a>
</div>

<hr class="hr">
<p class="txt-sm">
  Este aviso fue generado automáticamente por la plataforma Habbit.
  Ingresa para responder, cambiar el estado o reasignar la solicitud.
</p>
HTML;

echo emailLayout(
    $contenido,
    "Nueva solicitud #$id – {$tituloH} | Habbit",
    "Nueva PQR #{$id} de {$creadorN} ({$creadorRol}). Prioridad: {$prioLabel}."
);
