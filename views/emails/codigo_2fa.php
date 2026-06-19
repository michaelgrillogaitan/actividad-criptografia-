<?php
/**
 * Plantilla: Código de verificación 2FA (acceso de administrador)
 *
 * Variables esperadas:
 *   string $residente_nombre → "Carlos Gómez"
 *   string $codigo           → "482917"
 *   string $base_url         → BASE_URL
 */

require_once __DIR__ . '/_layout.php';

$nombre = htmlspecialchars($residente_nombre ?? 'Administrador');
$codigo = htmlspecialchars($codigo ?? '------');

$contenido = <<<HTML
<p class="greeting">Hola, {$nombre},</p>

<p style="color:#475569;font-size:15px;line-height:1.7;margin:0 0 20px">
  Alguien está intentando iniciar sesión como <strong>Administrador</strong> en Habbit.
  Si eres tú, usa el siguiente código para completar el acceso:
</p>

<div style="background:#f0f9ff;border:2px dashed #38b6ff;border-radius:12px;
            padding:28px;text-align:center;margin:0 0 24px">
  <p style="margin:0 0 8px;font-size:12px;color:#64748b;text-transform:uppercase;
            letter-spacing:0.1em;font-weight:700">
    Código de acceso
  </p>
  <p style="margin:0;font-size:48px;font-weight:900;letter-spacing:0.3em;
            color:#1e293b;font-family:monospace">
    {$codigo}
  </p>
  <p style="margin:10px 0 0;font-size:12px;color:#94a3b8">
    Válido por <strong>10 minutos</strong>
  </p>
</div>

<p style="color:#475569;font-size:14px;line-height:1.7;margin:0 0 16px">
  Ingresa este código en la pantalla de verificación para acceder al panel de administración.
</p>

<hr class="hr">
<p class="txt-sm">
  <strong>¿No fuiste tú?</strong> Ignora este mensaje. Tu cuenta permanece segura.
  Si recibes este correo con frecuencia sin haberlo solicitado, cambia tu contraseña
  inmediatamente.
</p>
HTML;

echo emailLayout(
    $contenido,
    'Código de acceso – Habbit Admin',
    "Tu código de verificación es: {$codigo}. Válido 10 minutos. Si no fuiste tú, ignora este mensaje."
);
