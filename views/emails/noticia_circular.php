<?php
/**
 * Plantilla: Noticia / Circular del conjunto
 *
 * Variables esperadas:
 *   string  $titulo              → "Mantenimiento programado del ascensor"
 *   string  $contenido_noticia   → "Estimados residentes, les informamos que..."
 *   string  $fecha_publicacion   → "2025-06-14" (o timestamp completo)
 *   string  $autor_nombre        → "Administración" (opcional)
 *   string  $etiqueta            → "Mantenimiento" | "Seguridad" | "General" (opcional)
 *   string  $base_url            → BASE_URL
 */

require_once __DIR__ . '/_layout.php';

$titulo_h   = htmlspecialchars($titulo ?? 'Comunicado del conjunto');
$cuerpo     = htmlspecialchars($contenido_noticia ?? '');
$fecha_f    = emailFmtFecha(substr($fecha_publicacion ?? date('Y-m-d'), 0, 10));
$autorH     = htmlspecialchars($autor_nombre ?? 'Administración');
$etiq       = htmlspecialchars($etiqueta ?? 'Comunicado');
$url        = rtrim($base_url ?? '', '/') . '/views/titular/noticias.php';

$contenido = <<<HTML
<div style="margin-bottom:20px">
  <span class="badge b-blue" style="font-size:11px">{$etiq}</span>
  &nbsp;
  <span class="txt-sm" style="font-size:12px">{$fecha_f}</span>
</div>

<p class="greeting" style="font-size:22px;line-height:1.4">{$titulo_h}</p>

<hr class="hr" style="margin:20px 0">

<div class="noticia-content">{$cuerpo}</div>

<hr class="hr">

<div style="display:flex;align-items:center;gap:10px;margin:20px 0">
  <div style="width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,#38b6ff,#1295d8);
              display:flex;align-items:center;justify-content:center;flex-shrink:0">
    <span style="color:#fff;font-size:14px;font-weight:700">A</span>
  </div>
  <div>
    <p style="margin:0;font-size:14px;font-weight:600;color:#0f172a">{$autorH}</p>
    <p style="margin:0;font-size:12px;color:#94a3b8">Publicado el {$fecha_f}</p>
  </div>
</div>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ver todas las noticias</a>
</div>

<hr class="hr">
<p class="txt-sm">
  Estás recibiendo este comunicado porque eres residente registrado/a en la plataforma
  <strong>Habbit</strong>. Para gestionar tus preferencias, accede a tu perfil en la plataforma.
</p>
HTML;

echo emailLayout(
    $contenido,
    "{$titulo_h} | Habbit",
    "Nuevo comunicado: {$titulo_h} – Publicado el {$fecha_f}."
);
