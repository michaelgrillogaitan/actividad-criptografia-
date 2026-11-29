<?php
/**
 * Plantilla: Nueva encuesta disponible para el titular
 *
 * Variables esperadas:
 *   int     $encuesta_id   → 12 (para el ancla del enlace)
 *   string  $titulo        → "Horario del gimnasio"
 *   string  $pregunta      → "¿Qué horario prefieres?"
 *   string  $fecha_cierre  → "2026-10-20"
 *   string  $alcance       → "Todo el conjunto" | "Torre 2"
 *   string  $base_url      → BASE_URL
 *
 * El HTML no lleva el nombre del destinatario a propósito: es el mismo para todos y
 * EmailService::enviarLote() lo manda una vez por tanda.
 */

require_once __DIR__ . '/_layout.php';

// titulo y pregunta llegan ya escapados de la BD (FILTER_SANITIZE_SPECIAL_CHARS al crear):
// se decodifican antes de escapar para no mostrar "&#39;" en el correo.
$tituloH   = htmlspecialchars(html_entity_decode($titulo ?? 'Nueva encuesta', ENT_QUOTES, 'UTF-8'));
$preguntaH = htmlspecialchars(html_entity_decode($pregunta ?? '', ENT_QUOTES, 'UTF-8'));
$cierreF   = emailFmtFecha($fecha_cierre ?? date('Y-m-d'));
$alcanceH  = htmlspecialchars($alcance ?? 'Todo el conjunto');
$url       = rtrim($base_url ?? '', '/') . '/views/titular/encuestas.php#encuesta-' . (int) ($encuesta_id ?? 0);

$filas  = emailFila('Encuesta', $tituloH);
$filas .= emailFila('Dirigida a', $alcanceH);
$filas .= emailFila('Disponible hasta', $cierreF, true);

$contenido = <<<HTML
<p class="greeting">¡Tu opinión cuenta!</p>
<p class="txt">
  La administración del conjunto publicó una <strong>nueva encuesta</strong> y queremos conocer tu respuesta.
</p>

<div class="alert a-info">
  &#128202;&nbsp; <strong>{$preguntaH}</strong>
</div>

<div class="card">
  <div class="card-title">Detalle de la encuesta</div>
  {$filas}
</div>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Responder la encuesta</a>
</div>

<hr class="hr">
<p class="txt-sm">
  Puedes responderla desde la sección <strong>Noticias</strong> de la plataforma hasta el {$cierreF}.
  Para dejar de recibir estos avisos, desactiva las notificaciones en esa misma sección.
</p>
HTML;

echo emailLayout(
    $contenido,
    "Nueva encuesta: {$tituloH} | Habbit",
    "Responde la encuesta «{$tituloH}» antes del {$cierreF}."
);
