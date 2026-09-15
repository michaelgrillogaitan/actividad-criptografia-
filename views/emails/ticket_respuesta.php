<?php
/**
 * Plantilla: Respuesta del administrador a una PQR / Ticket
 *
 * Variables esperadas:
 *   string  $residente_nombre  → "Carlos Gómez"
 *   int     $ticket_id         → 47
 *   string  $titulo_ticket     → "Filtración en el techo del apartamento"
 *   string  $respuesta_admin   → "Texto de la respuesta / solución planteada"
 *   string  $estado_nuevo      → "en_proceso" | "cerrado"
 *   string  $admin_nombre      → "Luisa Martínez"
 *   string  $fecha_respuesta   → "2025-06-15 14:20:00"
 *   string  $base_url          → BASE_URL
 */

require_once __DIR__ . '/_layout.php';

$nombre   = htmlspecialchars($residente_nombre ?? 'Residente');
$id       = (int)($ticket_id ?? 0);
$titulo_h = htmlspecialchars($titulo_ticket ?? '');
$respuesta = htmlspecialchars($respuesta_admin ?? '');
$estado   = $estado_nuevo ?? 'en_proceso';
$adminH   = htmlspecialchars($admin_nombre ?? 'Administración');
$fechaH   = emailFmtFecha(substr($fecha_respuesta ?? date('Y-m-d'), 0, 10));
$url      = rtrim($base_url ?? '', '/') . '/views/titular/mis_tickets.php';

$estadoLabels = [
    'abierto'                      => ['texto' => 'Abierto',    'cls' => 'b-blue'],
    'en_proceso'                   => ['texto' => 'En proceso', 'cls' => 'b-media'],
    'cerrado'                      => ['texto' => 'Resuelto',   'cls' => 'b-baja'],
    'en_revision_convivencia'       => ['texto' => 'En Revisión de Convivencia',      'cls' => 'b-blue'],
    'llamado_atencion_pedagogico'   => ['texto' => 'Llamado de Atención Pedagógico',  'cls' => 'b-media'],
    'citacion_conciliacion'         => ['texto' => 'Citación Conciliación',           'cls' => 'b-media'],
    'reincidente_requiere_atencion' => ['texto' => 'Reincidente - Requiere Atención', 'cls' => 'b-alta'],
    'acuerdo_compromisos'           => ['texto' => 'Acuerdo / Compromisos',           'cls' => 'b-baja'],
    'asignado_administracion'       => ['texto' => 'Asignado a Administración',       'cls' => 'b-blue'],
    'cierre_preventivo'             => ['texto' => 'Cierre Preventivo',               'cls' => 'b-gray'],
    'archivado'                     => ['texto' => 'Archivado',                       'cls' => 'b-gray'],
];
$estInfo  = $estadoLabels[$estado] ?? ['texto' => ucfirst($estado), 'cls' => 'b-gray'];
$badgeEst = "<span class=\"badge {$estInfo['cls']}\">{$estInfo['texto']}</span>";

$esCerrado = in_array($estado, ['cerrado', 'archivado'], true);

$alertaCierre = $esCerrado ? '
<div class="alert a-ok">
  &#127881;&nbsp; <strong>Tu solicitud ha sido marcada como resuelta.</strong><br>
  Si el problema persiste, puedes abrir una nueva PQR desde la plataforma.
</div>' : '
<div class="alert a-info">
  &#128295;&nbsp; Tu solicitud continúa <strong>en proceso</strong>.
  La administración está trabajando en la solución. Te avisaremos ante cualquier novedad.
</div>';

$filas  = emailFila('Número de radicado', '<strong>#' . $id . '</strong>');
$filas .= emailFila('Asunto', $titulo_h);
$filas .= emailFila('Estado actual', $badgeEst);
$filas .= emailFila('Respondido por', $adminH);
$filas .= emailFila('Fecha de respuesta', $fechaH);

$contenido = <<<HTML
<p class="greeting">Hola, {$nombre},</p>
<p class="txt">
  La administración ha dado respuesta a tu solicitud <strong>#{$id}</strong>.
  A continuación encontrarás la información actualizada y la solución planteada.
</p>

<div class="resp">
  <div class="resp-lbl">&#128172; Respuesta de la administración</div>
  <p class="resp-txt">{$respuesta}</p>
</div>

{$alertaCierre}

<div class="card">
  <div class="card-title">Detalle del ticket</div>
  {$filas}
</div>

<div class="btn-wrap">
  <a class="btn" href="{$url}">Ver detalles completos</a>
</div>

<hr class="hr">
<p class="txt-sm">
  Si la solución planteada no resuelve tu situación, puedes agregar un nuevo comentario
  directamente en la plataforma o contactar a la administración.
</p>
HTML;

$asuntoEmail = $esCerrado
    ? "✔ PQR #{$id} Resuelta – {$titulo_h} | Habbit"
    : "Respuesta a tu PQR #{$id} – {$titulo_h} | Habbit";

echo emailLayout(
    $contenido,
    $asuntoEmail,
    "La administración respondió tu solicitud #{$id}: {$estInfo['texto']}."
);
