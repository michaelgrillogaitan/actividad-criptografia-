<?php
/**
 * Caso imprimible de una solicitud: todo lo que el rol puede ver en el detalle, en una hoja
 * lista para imprimir o guardar como PDF. Lo sirve TicketController::descargarCaso(), que ya
 * validó el rol y que la solicitud le corresponde, y deja:
 *   $caso        → la solicitud con su categoría, quien la radicó, su unidad y el implicado
 *   $comentarios → conversación con quien radicó (interno = 0) y, si el rol las ve, notas internas (1)
 *   $documentos  → documentos adjuntos (solo se listan; se descargan desde la plataforma)
 *   $medidas     → claves de las medidas aplicadas (administrador, y convivencia en solo lectura
 *                  cuando el caso ya se reenvió), o null si no aplica
 *   $antecedentes→ habbit_sol_antecedentes() de quien radicó
 *   $rolCaso     → rol con que se está viendo
 *
 * Es una página independiente (sin sidebar), como el reporte de parqueaderos.
 */
if (!isset($caso)) { header('Location: ' . BASE_URL); exit; }

$estados   = habbit_catalogo_estados_ticket();
$etiqueta  = fn(?string $e) => $e ? ($estados[$e]['label'] ?? ucfirst(str_replace('_', ' ', $e))) : '—';
$fechaHora = fn(?string $f) => $f ? habbit_fecha_es('d \d\e F \d\e Y, g:i a', $f) : '—';
$prioridad = ['urgente' => 'Urgente', 'media' => 'Media', 'baja' => 'Baja'][$caso['prioridad']] ?? ucfirst((string) $caso['prioridad']);
$destinos  = ['administrador' => 'Administración', 'contador' => 'Contabilidad', 'convivencia' => 'Comité de Convivencia'];
$roles     = ['titular' => 'Titular', 'celador' => 'Celador', 'administrador' => 'Administración',
              'ingeniero' => 'Administración', 'contador' => 'Contabilidad', 'convivencia' => 'Convivencia'];

$publicos = array_values(array_filter($comentarios, fn($c) => (int) $c['interno'] === 0));
$internos = array_values(array_filter($comentarios, fn($c) => (int) $c['interno'] === 1));
$catalogoMedidas = habbit_medidas_solicitud();
$numero   = str_pad((string) $caso['id'], 6, '0', STR_PAD_LEFT);
$logo     = habbit_logo_conjunto();
$unidad   = !empty($caso['creador_apto']) ? trim(($caso['creador_torre'] ?? '') . ' · Apto ' . $caso['creador_apto']) : '';
$implicado = !empty($caso['implicado_apto']) ? trim(($caso['implicado_torre'] ?? '') . ' · Apto ' . $caso['implicado_apto']) : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Caso <?= $numero ?> – <?= htmlspecialchars(habbit_nombre_conjunto()) ?></title>
    <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/logos/FAVICON.png">
    <style>
        * { box-sizing: border-box; }
        body { font-family: -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: #1e293b;
               margin: 0; padding: 32px; background: #f8fafc; font-size: 13px; line-height: 1.5; }
        .hoja { max-width: 860px; margin: 0 auto; background: #fff; padding: 36px;
                border-radius: 16px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        header { display: flex; align-items: center; gap: 16px; border-bottom: 2px solid #e2e8f0;
                 padding-bottom: 16px; margin-bottom: 20px; }
        header img { height: 52px; width: auto; max-width: 160px; object-fit: contain; }
        header .num { margin-left: auto; text-align: right; }
        header .num b { display: block; font-size: 20px; color: #0b4ea2; }
        h1 { font-size: 19px; margin: 0; }
        h2 { font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: #64748b;
             margin: 22px 0 8px; padding-bottom: 4px; border-bottom: 1px solid #e2e8f0; }
        .sub { font-size: 12px; color: #64748b; }
        .datos { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 24px; }
        .datos div > span { display: block; font-size: 10.5px; color: #64748b; text-transform: uppercase; letter-spacing: .03em; }
        .datos div b { font-weight: 600; }
        .ancho { grid-column: 1 / -1; }
        .texto { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; white-space: pre-line; }
        .tag { display: inline-block; font-size: 11px; font-weight: 600; padding: 2px 9px; border-radius: 99px; background: #e2e8f0; color: #334155; }
        .tag.rojo { background: #fee2e2; color: #b91c1c; }
        .msg { border-left: 3px solid #cbd5e1; padding: 4px 0 4px 12px; margin-bottom: 10px; break-inside: avoid; }
        .msg.interno { border-left-color: #f59e0b; }
        .msg .quien { font-size: 11.5px; color: #475569; }
        .msg .quien b { color: #1e293b; }
        .msg p { margin: 2px 0 0; white-space: pre-line; }
        ul { margin: 0; padding-left: 18px; }
        .vacio { color: #94a3b8; font-style: italic; }
        footer { margin-top: 26px; padding-top: 10px; border-top: 1px solid #e2e8f0; font-size: 10.5px; color: #94a3b8; }
        .no-print { text-align: center; margin: 0 auto 20px; max-width: 860px; }
        .btn { background: #38b6ff; color: #fff; border: 0; padding: 10px 18px; border-radius: 10px;
               font-size: 13px; font-weight: 600; cursor: pointer; }
        .btn.sec { background: #fff; color: #475569; border: 1px solid #cbd5e1; margin-left: 8px; }
        @media print {
            body { background: #fff; padding: 0; }
            .hoja { box-shadow: none; border-radius: 0; padding: 0; max-width: none; }
            .no-print { display: none; }
            .texto, .tag { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>

<div class="no-print">
    <button type="button" class="btn" onclick="window.print()">Imprimir o guardar como PDF</button>
    <button type="button" class="btn sec" onclick="window.close()">Cerrar</button>
</div>

<div class="hoja">
    <header>
        <?php if ($logo): ?><img src="<?= htmlspecialchars($logo) ?>" alt="Logo del conjunto"><?php endif; ?>
        <div>
            <h1><?= htmlspecialchars(habbit_nombre_conjunto()) ?></h1>
            <p class="sub">Expediente de solicitud · <?= $destinos[$caso['destino_rol']] ?? ucfirst((string) $caso['destino_rol']) ?></p>
        </div>
        <div class="num"><span class="sub">Caso</span><b>#<?= $numero ?></b></div>
    </header>

    <h2>Solicitud</h2>
    <div class="datos">
        <div class="ancho"><span>Asunto</span><b><?= htmlspecialchars($caso['titulo'], ENT_QUOTES, 'UTF-8', false) ?></b></div>
        <div><span>Categoría</span><b><?= htmlspecialchars($caso['categoria'] ?? '—', ENT_QUOTES, 'UTF-8', false) ?></b></div>
        <div><span>Prioridad</span><b><span class="tag <?= $caso['prioridad'] === 'urgente' ? 'rojo' : '' ?>"><?= htmlspecialchars($prioridad) ?></span></b></div>
        <div><span>Radicada</span><b><?= $fechaHora($caso['creado_en']) ?></b></div>
        <div><span>Cerrada</span><b><?= $fechaHora($caso['cerrado_en'] ?? null) ?></b></div>
        <div><span>Estado</span><b><?= htmlspecialchars($etiqueta($caso['estado'])) ?></b></div>
        <?php if (!empty($caso['estado_admin'])): ?>
        <div><span>Estado designado por Administración</span><b><?= htmlspecialchars($etiqueta($caso['estado_admin'])) ?></b></div>
        <?php endif; ?>
        <?php if ((int) ($caso['escalado_admin'] ?? 0) === 1): ?>
        <div class="ancho"><span>Escalamiento</span><b>Caso escalado por Convivencia a la Administración</b></div>
        <?php endif; ?>
    </div>

    <h2>Quien radicó</h2>
    <div class="datos">
        <div><span>Nombre</span><b><?= htmlspecialchars($caso['creador_nombre'] . ' ' . $caso['creador_apellido']) ?></b></div>
        <div><span>Rol</span><b><?= $roles[$caso['creador_rol']] ?? ucfirst((string) $caso['creador_rol']) ?></b></div>
        <?php if ($unidad !== ''): ?>
        <div><span>Unidad</span><b><?= htmlspecialchars($unidad) ?></b></div>
        <?php endif; ?>
        <div><span>Solicitudes radicadas en total</span><b><?= (int) $antecedentes['solicitudes'] ?></b></div>
        <?php if ($caso['creador_rol'] === 'titular'): ?>
        <div><span>Llamados de atención</span><b>
            <?= (int) $antecedentes['llamados'] ?> vigente(s)<?php $ret = $antecedentes['llamados_total'] - $antecedentes['llamados'];
            if ($ret > 0): ?> · <?= (int) $ret ?> retirado(s)<?php endif; ?></b></div>
        <?php endif; ?>
        <?php if ($implicado !== ''): ?>
        <div class="ancho"><span>Posible implicado</span><b><?= htmlspecialchars($implicado) ?></b></div>
        <?php endif; ?>
    </div>

    <h2>Descripción</h2>
    <div class="texto"><?= htmlspecialchars($caso['descripcion'] ?? '', ENT_QUOTES, 'UTF-8', false) ?></div>
    <?php if (!empty($caso['evidencia_url'])): ?>
    <p class="sub">Se adjuntó una evidencia a la solicitud (se consulta desde la plataforma).</p>
    <?php endif; ?>

    <?php if ($medidas !== null): ?>
    <h2>Medidas aplicadas</h2>
    <?php if ($medidas): ?>
    <ul><?php foreach ($medidas as $m): ?><li><?= htmlspecialchars($catalogoMedidas[$m] ?? $m) ?></li><?php endforeach; ?></ul>
    <?php else: ?><p class="vacio">Ninguna.</p><?php endif; ?>
    <?php endif; ?>

    <h2>Historial de la solicitud</h2>
    <?php if (!$publicos): ?><p class="vacio">Sin respuestas registradas.</p><?php endif; ?>
    <?php foreach ($publicos as $c): ?>
    <div class="msg">
        <div class="quien"><b><?= htmlspecialchars($c['nombre'] . ' ' . $c['apellido']) ?></b>
            (<?= $roles[$c['autor_rol']] ?? ucfirst((string) $c['autor_rol']) ?>) · <?= $fechaHora($c['creado_en']) ?></div>
        <p><?= htmlspecialchars($c['comentario'], ENT_QUOTES, 'UTF-8', false) ?></p>
    </div>
    <?php endforeach; ?>

    <?php if ($verInternos): ?>
    <h2>Notas internas (no visibles para quien radicó)</h2>
    <?php if (!$internos): ?><p class="vacio">Sin notas internas.</p><?php endif; ?>
    <?php foreach ($internos as $c): ?>
    <div class="msg interno">
        <div class="quien"><b><?= htmlspecialchars($c['nombre'] . ' ' . $c['apellido']) ?></b>
            (<?= $roles[$c['autor_rol']] ?? ucfirst((string) $c['autor_rol']) ?>) · <?= $fechaHora($c['creado_en']) ?></div>
        <p><?= htmlspecialchars($c['comentario'], ENT_QUOTES, 'UTF-8', false) ?></p>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>

    <h2>Documentos adjuntos</h2>
    <?php if ($documentos): ?>
    <ul>
        <?php foreach ($documentos as $d): ?>
        <li><?= htmlspecialchars($d['nombre_original']) ?>
            <span class="sub">— <?= ($d['visibilidad'] ?? 'interno') === 'titular' ? 'dirigido a quien radicó' : 'comprobante interno' ?>,
            <?= $fechaHora($d['creado_en'] ?? null) ?></span></li>
        <?php endforeach; ?>
    </ul>
    <p class="sub">Los archivos se descargan desde la plataforma; aquí solo se relacionan.</p>
    <?php else: ?><p class="vacio">Sin documentos adjuntos.</p><?php endif; ?>

    <footer>
        Generado el <?= $fechaHora(date('Y-m-d H:i:s')) ?> desde Habbit por <?= htmlspecialchars($_SESSION['usuario_nombre'] ?? '') ?>
        (<?= $roles[$rolCaso] ?? ucfirst($rolCaso) ?>). Documento con datos personales: uso exclusivo para la gestión del caso.
    </footer>
</div>

</body>
</html>
