<?php
/**
 * Plantilla: Código de verificación para cambio de contraseña
 *
 * Variables esperadas:
 *   string $residente_nombre → "Carlos Gómez"
 *   string $codigo           → "482917"
 *   string $base_url         → BASE_URL
 */

require_once __DIR__ . '/_layout.php';

$nombre = htmlspecialchars($residente_nombre ?? 'Usuario');
$codigo = htmlspecialchars($codigo ?? '------');

$contenido = <<<HTML
<p class="greeting">Hola, {$nombre},</p>

<p style="color:#475569;font-size:15px;line-height:1.7;margin:0 0 20px">
  Recibimos una solicitud para cambiar la contraseña de tu cuenta en Habbit.
  Usa el siguiente código de verificación:
</p>

<div style="background:#f0f9ff;border:2px dashed #38b6ff;border-radius:12px;
            padding:24px;text-align:center;margin:0 0 24px">
  <p style="margin:0 0 6px;font-size:12px;color:#64748b;text-transform:uppercase;
            letter-spacing:0.08em;font-weight:600">
    Código de verificación
  </p>
  <p style="margin:0;font-size:40px;font-weight:900;letter-spacing:0.25em;
            color:#1e293b;font-family:monospace">
    {$codigo}
  </p>
  <p style="margin:8px 0 0;font-size:12px;color:#94a3b8">
    Válido por <strong>15 minutos</strong>
  </p>
</div>

<p style="color:#475569;font-size:14px;line-height:1.7;margin:0 0 16px">
  Ingresa este código en la plataforma para confirmar el cambio de contraseña.
</p>

<hr class="hr">
<p class="txt-sm">
  Si no solicitaste este cambio, ignora este mensaje. Tu contraseña actual
  no será modificada.
</p>
HTML;

echo emailLayout(
    $contenido,
    'Código de verificación – Habbit',
    "Tu código para cambiar la contraseña es: {$codigo}. Válido 15 minutos."
);
