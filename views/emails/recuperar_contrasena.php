<?php
/**
 * Plantilla: Recuperación de contraseña (clave temporal)
 *
 * Variables esperadas:
 *   string $residente_nombre → "Carlos Gómez"
 *   string $password_temp    → clave temporal generada
 *   string $base_url         → BASE_URL
 */

require_once __DIR__ . '/_layout.php';

$nombre   = htmlspecialchars($residente_nombre ?? 'Usuario');
$passTemp = htmlspecialchars($password_temp ?? '');
$url      = rtrim($base_url ?? '', '/') . '/views/auth/login.php';

$contenido = <<<HTML
<p class="greeting">Hola, {$nombre},</p>

<div class="alert a-warn">
  &#9888;&nbsp; <strong>Solicitud de recuperación de contraseña.</strong><br>
  Recibimos una solicitud para restablecer el acceso a tu cuenta en Habbit.
</div>

<p style="color:#475569;font-size:15px;line-height:1.7;margin:0 0 20px">
  Tu contraseña ha sido reemplazada por una <strong>clave temporal</strong>.
  Usa esta clave para ingresar y luego cámbiala desde tu perfil.
</p>

<div style="background:#f0f9ff;border:2px dashed #38b6ff;border-radius:12px;padding:20px 24px;text-align:center;margin:0 0 24px">
  <p style="margin:0 0 6px;font-size:13px;color:#64748b;text-transform:uppercase;letter-spacing:0.05em;font-weight:600">
    Tu contraseña temporal
  </p>
  <p style="margin:0;font-size:28px;font-weight:900;letter-spacing:0.15em;color:#1e293b;font-family:monospace">
    {$passTemp}
  </p>
</div>

<p style="color:#475569;font-size:14px;line-height:1.7;margin:0 0 24px">
  Por seguridad, esta clave es de un solo uso. Una vez ingreses, dirígete a
  <strong>tu perfil</strong> y crea una contraseña nueva que solo tú conozcas.
</p>

<div style="text-align:center;margin:0 0 24px">
  <a href="{$url}"
     style="display:inline-block;background:linear-gradient(135deg,#38b6ff 0%,#1ea0f0 100%);
            color:white;text-decoration:none;padding:14px 36px;border-radius:10px;
            font-size:15px;font-weight:700;box-shadow:0 4px 14px rgba(56,182,255,.35)">
    Ir al inicio de sesión &rarr;
  </a>
</div>

<p style="color:#94a3b8;font-size:13px;line-height:1.6;margin:0">
  Si no solicitaste este cambio, comunícate de inmediato con la administración del conjunto.
  Tu contraseña anterior ya no es válida.
</p>
HTML;

echo emailLayout($contenido, 'Recuperación de contraseña – Habbit', 'Tu contraseña temporal está lista. Úsala para ingresar y cámbiala cuanto antes.');
