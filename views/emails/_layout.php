<?php
/**
 * Layout base compartido por todas las plantillas de email de Habbit.
 *
 * Define tres funciones helper disponibles en todas las plantillas:
 *   emailLayout(string $contenido, string $asunto, string $preheader): string
 *   emailFila(string $label, string $valor, bool $esTotal = false): string
 *   emailFmtCOP(float $monto): string        → "$ 1.234.000"
 *   emailFmtFecha(string $fecha): string     → "14 de junio de 2025"
 *   emailFmtPeriodo(string $periodo): string → "Junio 2025"
 */

if (!function_exists('emailLayout')) {
    function emailLayout(string $contenido, string $asunto = 'Notificación', string $preheader = ''): string
    {
        $conjunto = function_exists('habbit_nombre_conjunto')
            ? htmlspecialchars(habbit_nombre_conjunto())
            : (defined('CONJUNTO_NOMBRE') ? htmlspecialchars(CONJUNTO_NOMBRE) : 'Habbit');
        $anio     = date('Y');
        $pre      = htmlspecialchars($preheader);

        return <<<HTML
<!DOCTYPE html>
<html lang="es" xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:v="urn:schemas-microsoft-com:vml">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <title>{$asunto}</title>
  <!--[if mso]>
  <noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript>
  <![endif]-->
  <style>
    *,*::before,*::after{box-sizing:border-box}
    body,table,td,p,a,li{-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%}
    table,td{mso-table-lspace:0pt;mso-table-rspace:0pt;border-collapse:collapse}
    img{border:0;outline:none;text-decoration:none;-ms-interpolation-mode:bicubic}
    body{margin:0;padding:0;background-color:#eef6ff;
         font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif}
    .wrap{width:100%;background:#eef6ff;padding:40px 16px}
    .box {max-width:600px;margin:0 auto;background:#fff;border-radius:20px;
          overflow:hidden;box-shadow:0 8px 40px rgba(56,182,255,.12)}
    /* Header */
    .hdr{background:linear-gradient(135deg,#38b6ff 0%,#1295d8 100%);padding:36px 48px;text-align:center}
    .hdr-logo{font-size:26px;font-weight:800;color:#fff;letter-spacing:-1px;text-decoration:none}
    .hdr-sub{font-size:11.5px;color:rgba(255,255,255,.82);margin-top:5px;
             text-transform:uppercase;letter-spacing:1.8px}
    /* Body */
    .body{padding:40px 48px}
    /* Typography */
    .greeting{font-size:20px;font-weight:700;color:#0f172a;margin:0 0 14px}
    .txt{font-size:15px;line-height:1.78;color:#475569;margin:0 0 16px}
    .txt-sm{font-size:13px;line-height:1.7;color:#64748b;margin:0}
    /* Card */
    .card{background:#f8fafc;border:1px solid #e2e8f0;border-left:4px solid #38b6ff;
          border-radius:12px;padding:22px 26px;margin:28px 0}
    .card-title{font-size:10.5px;font-weight:700;text-transform:uppercase;
                letter-spacing:1.8px;color:#94a3b8;margin:0 0 14px}
    .fila{display:table;width:100%;padding:8px 0;border-bottom:1px solid #f1f5f9}
    .fila:last-child{border-bottom:none}
    .f-lbl{display:table-cell;color:#64748b;font-size:14px}
    .f-val{display:table-cell;text-align:right;font-weight:600;color:#0f172a;font-size:14px}
    .fila-total{padding-top:14px;border-top:2px solid #38b6ff;border-bottom:none;margin-top:6px}
    .fila-total .f-lbl{font-weight:700;font-size:15px;color:#0f172a}
    .fila-total .f-val{font-size:21px;font-weight:800;color:#38b6ff}
    /* Alerts */
    .alert{border-radius:10px;padding:15px 20px;margin:22px 0;font-size:14px;line-height:1.65}
    .a-warn  {background:#fffbeb;border:1px solid #fde68a;color:#92400e}
    .a-danger{background:#fef2f2;border:1px solid #fecaca;color:#991b1b}
    .a-info  {background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af}
    .a-ok    {background:#f0fdf4;border:1px solid #bbf7d0;color:#166534}
    /* Badges */
    .badge{display:inline-block;padding:3px 10px;border-radius:100px;
           font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.6px}
    .b-alta {background:#fef2f2;color:#ef4444;border:1px solid #fecaca}
    .b-media{background:#fffbeb;color:#f59e0b;border:1px solid #fde68a}
    .b-baja {background:#f0fdf4;color:#22c55e;border:1px solid #bbf7d0}
    .b-blue {background:#eff6ff;color:#3b82f6;border:1px solid #bfdbfe}
    .b-gray {background:#f8fafc;color:#64748b;border:1px solid #e2e8f0}
    /* Button */
    .btn-wrap{text-align:center;margin:32px 0 8px}
    .btn{display:inline-block;background:#38b6ff;color:#fff;padding:14px 38px;
         border-radius:12px;font-size:15px;font-weight:700;text-decoration:none;letter-spacing:-.2px}
    /* Divider */
    .hr{border:none;border-top:1px solid #f1f5f9;margin:28px 0}
    /* Respuesta admin */
    .resp{background:#f0fdf4;border:1px solid #bbf7d0;border-left:4px solid #22c55e;
          border-radius:12px;padding:20px 24px;margin:24px 0}
    .resp-lbl{font-size:10.5px;font-weight:700;text-transform:uppercase;
              letter-spacing:1.8px;color:#16a34a;margin:0 0 10px}
    .resp-txt{font-size:15px;line-height:1.78;color:#166534;white-space:pre-wrap;margin:0}
    /* Noticia */
    .noticia-content{font-size:15px;line-height:1.85;color:#334155;white-space:pre-wrap}
    /* Footer */
    .ftr{background:#f8fafc;border-top:1px solid #e2e8f0;padding:26px 48px;text-align:center}
    .ftr p{font-size:12px;color:#94a3b8;line-height:1.8;margin:0 0 4px}
    .ftr a{color:#38b6ff;text-decoration:none}
    /* Mobile */
    @media(max-width:480px){
      .body,.hdr,.ftr{padding-left:24px!important;padding-right:24px!important}
      .fila{display:block}
      .f-val{text-align:left;margin-top:2px;display:block}
    }
  </style>
</head>
<body>
  <div style="display:none;font-size:1px;color:#eef6ff;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden">{$pre}</div>
  <div class="wrap">
    <div class="box">
      <div class="hdr">
        <div class="hdr-logo">&#127963; Habbit</div>
        <div class="hdr-sub">Gestión Residencial &nbsp;·&nbsp; {$conjunto}</div>
      </div>
      <div class="body">
        {$contenido}
      </div>
      <div class="ftr">
        <p>Este correo fue generado automáticamente por <strong>Habbit</strong>.</p>
        <p>Por favor no respondas directamente a este mensaje.</p>
        <p style="margin-top:10px;font-size:11px;color:#cbd5e1">© {$anio} {$conjunto} &nbsp;·&nbsp; Todos los derechos reservados</p>
      </div>
    </div>
  </div>
</body>
</html>
HTML;
    }
}

if (!function_exists('emailFila')) {
    function emailFila(string $label, string $valor, bool $esTotal = false): string
    {
        $cls   = $esTotal ? 'fila fila-total' : 'fila';
        $lbl   = htmlspecialchars($label);
        $val   = $valor; // el valor puede contener HTML (badges, etc.)
        return "<div class=\"{$cls}\"><span class=\"f-lbl\">{$lbl}</span><span class=\"f-val\">{$val}</span></div>";
    }
}

if (!function_exists('emailFmtCOP')) {
    function emailFmtCOP(float $monto): string
    {
        return '$ ' . number_format($monto, 0, ',', '.');
    }
}

if (!function_exists('emailFmtFecha')) {
    function emailFmtFecha(string $fecha): string
    {
        static $meses = ['enero','febrero','marzo','abril','mayo','junio',
                         'julio','agosto','septiembre','octubre','noviembre','diciembre'];
        try {
            $dt = new \DateTime($fecha);
            return $dt->format('d') . ' de ' . $meses[(int)$dt->format('n') - 1] . ' de ' . $dt->format('Y');
        } catch (\Throwable $e) {
            return htmlspecialchars($fecha);
        }
    }
}

if (!function_exists('emailFmtPeriodo')) {
    function emailFmtPeriodo(string $periodo): string
    {
        static $meses = ['Enero','Febrero','Marzo','Abril','Mayo','Junio',
                         'Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
        try {
            $dt = new \DateTime($periodo);
            return $meses[(int)$dt->format('n') - 1] . ' ' . $dt->format('Y');
        } catch (\Throwable $e) {
            return htmlspecialchars($periodo);
        }
    }
}
