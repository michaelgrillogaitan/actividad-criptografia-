<?php
/**
 * Exportación de encuestas: PDF imprimible y Excel (.xlsx).
 *
 * Recibe los mismos filtros que views/administrador/encuestas.php (estado, tipo,
 * fecha_desde, fecha_hasta) para que el archivo coincida con el listado en pantalla.
 * El Excel lleva dos hojas: «Encuestas» y «Resultados» (votos por opción); el PDF
 * incluye el mismo resumen y, debajo, los resultados de cada encuesta.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/EncuestaModel.php';

Auth::requerir('administrador');

$format = strtolower(filter_input(INPUT_GET, 'format', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'pdf');
if (!in_array($format, ['pdf', 'excel'], true)) {
    $format = 'pdf';
}

$filtros = [
    'estado'      => filter_input(INPUT_GET, 'estado',      FILTER_SANITIZE_SPECIAL_CHARS) ?: '',
    'tipo'        => filter_input(INPUT_GET, 'tipo',        FILTER_SANITIZE_SPECIAL_CHARS) ?: '',
    'fecha_desde' => filter_input(INPUT_GET, 'fecha_desde', FILTER_SANITIZE_SPECIAL_CHARS) ?: '',
    'fecha_hasta' => filter_input(INPUT_GET, 'fecha_hasta', FILTER_SANITIZE_SPECIAL_CHARS) ?: '',
];

$em       = new EncuestaModel();
$todas    = $em->getTodas($filtros);
// El listado de la vista muestra las cerradas solo cuando se filtra por «cerrada»;
// el resto del tiempo enseña activas y programadas. El reporte hace lo mismo.
$lista    = $filtros['estado'] === 'cerrada'
    ? array_values(array_filter($todas, fn($e) => $e['estado'] === 'cerrada'))
    : array_values(array_filter($todas, fn($e) => $e['estado'] !== 'cerrada'));

$tipoLabel = fn(string $t): string => match ($t) {
    'si_no'        => 'Sí / No',
    'calificacion' => 'Calificación',
    default        => 'Opción múltiple',
};
$estadoLabel = fn(string $e): string => match ($e) {
    'activa'     => 'Activa',
    'programada' => 'Programada',
    'cerrada'    => 'Cerrada',
    default      => ucfirst($e),
};

$resultados = [];
foreach ($lista as $encuesta) {
    $opciones = $em->getOpciones((int) $encuesta['id']);
    if (!empty($opciones)) {
        $resultados[(int) $encuesta['id']] = $opciones;
    }
}

$nombreArchivo = 'encuestas_' . date('Y-m-d');

// ── Excel (.xlsx) ────────────────────────────────────────────────────
if ($format === 'excel') {
    require_once __DIR__ . '/../../services/XlsxWriter.php';

    $xlsx = new XlsxWriter();
    $xlsx->addSheet('Encuestas');
    $xlsx->setColumnTypes(['string','string','string','string','string','string','string','string','number','string']);
    $xlsx->addRow([
        'Código', 'Título', 'Pregunta', 'Tipo', 'Estado', 'Destinatario',
        'Inicio', 'Cierre', 'Votos', 'Creada',
    ], true);

    foreach ($lista as $e) {
        $destinatario = $e['destinatario'] === 'torre' && $e['torre_nombre']
            ? 'Torre ' . $e['torre_nombre']
            : 'Todo el conjunto';
        $xlsx->addRow([
            (string) $e['codigo'],
            (string) $e['titulo'],
            (string) $e['pregunta'],
            $tipoLabel((string) $e['tipo']),
            $estadoLabel((string) $e['estado']),
            $destinatario,
            !empty($e['fecha_inicio']) ? date('d/m/Y', strtotime($e['fecha_inicio'])) : '',
            date('d/m/Y', strtotime($e['fecha_cierre'])),
            (int) $e['total_votos'],
            date('d/m/Y H:i', strtotime($e['creado_en'])),
        ]);
    }

    $xlsx->addSheet('Resultados');
    $xlsx->setColumnTypes(['string','string','number']);
    $xlsx->addRow(['Encuesta', 'Opción', 'Votos'], true);
    foreach ($resultados as $encuestaId => $opciones) {
        $encuesta = null;
        foreach ($lista as $e) {
            if ((int) $e['id'] === $encuestaId) {
                $encuesta = $e;
                break;
            }
        }
        $titulo = $encuesta ? ($encuesta['codigo'] . ' · ' . $encuesta['titulo']) : ('Encuesta #' . $encuestaId);
        foreach ($opciones as $opcion) {
            $xlsx->addRow([$titulo, (string) $opcion['texto'], (int) $opcion['votos']]);
        }
    }

    $xlsx->download($nombreArchivo . '.xlsx');
}

// ── PDF (HTML imprimible) ────────────────────────────────────────────
$logo = habbit_logo_conjunto();

$filtrosTexto = [];
if ($filtros['estado'] !== '') {
    $filtrosTexto['Estado'] = $estadoLabel($filtros['estado']);
}
if ($filtros['tipo'] !== '') {
    $filtrosTexto['Tipo'] = $tipoLabel($filtros['tipo']);
}
if ($filtros['fecha_desde'] !== '') {
    $filtrosTexto['Desde'] = date('d/m/Y', strtotime($filtros['fecha_desde']));
}
if ($filtros['fecha_hasta'] !== '') {
    $filtrosTexto['Hasta'] = date('d/m/Y', strtotime($filtros['fecha_hasta']));
}

$totalVotos = array_sum(array_map(fn($e) => (int) $e['total_votos'], $lista));
$activas    = count(array_filter($lista, fn($e) => $e['estado'] === 'activa'));
$cerradas   = count(array_filter($lista, fn($e) => $e['estado'] === 'cerrada'));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte de Encuestas – <?= htmlspecialchars(habbit_nombre_conjunto()) ?></title>
    <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/logos/FAVICON.png">
    <style>
        * { box-sizing: border-box; }
        body { font-family: -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: #1e293b;
               margin: 0; padding: 32px; background: #f8fafc; }
        .hoja { max-width: 1100px; margin: 0 auto; background: #fff; padding: 32px;
                border-radius: 16px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        header { display: flex; align-items: center; gap: 16px; border-bottom: 2px solid #e2e8f0;
                 padding-bottom: 16px; margin-bottom: 18px; }
        header img { height: 48px; width: auto; }
        h1 { font-size: 20px; margin: 0; }
        .sub { font-size: 12px; color: #64748b; margin-top: 2px; }
        .meta { display: flex; flex-wrap: wrap; gap: 8px 18px; margin-bottom: 18px;
                font-size: 12px; color: #475569; }
        .meta b { color: #1e293b; }
        .kpis { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 18px; }
        .kpi { flex: 1; min-width: 130px; background: #f1f5f9; border-radius: 10px; padding: 10px 14px; }
        .kpi b { display: block; font-size: 22px; line-height: 1.1; }
        .kpi span { font-size: 11px; color: #64748b; }
        h2 { font-size: 14px; margin: 24px 0 10px; color: #334155; }
        table { width: 100%; border-collapse: collapse; font-size: 11px; }
        th { text-align: left; background: #1e293b; color: #fff; padding: 7px 9px; font-size: 9px;
             text-transform: uppercase; letter-spacing: .04em; }
        td { padding: 7px 9px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        tr:nth-child(even) td { background: #fafbfc; }
        .pregunta { color: #64748b; font-size: 10px; margin-top: 2px; }
        .tag { display: inline-block; font-size: 9px; padding: 2px 7px; border-radius: 99px;
               background: #e0f2fe; color: #0369a1; white-space: nowrap; }
        .resultado { margin-bottom: 14px; break-inside: avoid; }
        .resultado h3 { font-size: 12px; margin: 0 0 6px; color: #334155; }
        .resultado table { font-size: 11px; }
        .vacio { text-align: center; color: #94a3b8; padding: 36px 0; }
        .footer { margin-top: 20px; text-align: center; color: #94a3b8; font-size: 9px; }
        .no-print { text-align: center; margin: 0 auto 20px; max-width: 1100px; }
        .btn { background: #38b6ff; color: #fff; border: 0; padding: 10px 18px; border-radius: 10px;
               font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn.sec { background: #fff; color: #475569; border: 1px solid #cbd5e1; margin-left: 8px; }
        @media print {
            body { background: #fff; padding: 0; }
            .hoja { box-shadow: none; border-radius: 0; padding: 0; max-width: none; }
            .no-print { display: none; }
            tr { break-inside: avoid; }
            .resultado { break-inside: avoid; }
        }
    </style>
</head>
<body>

<div class="no-print">
    <button class="btn" onclick="window.print()">Imprimir / Guardar PDF</button>
    <a class="btn sec" href="<?= BASE_URL ?>views/administrador/encuestas.php">Volver</a>
</div>

<div class="hoja">
    <header>
        <?php if ($logo): ?><img src="<?= htmlspecialchars($logo) ?>" alt=""><?php endif; ?>
        <div>
            <h1>Reporte de Encuestas</h1>
            <p class="sub"><?= htmlspecialchars(habbit_nombre_conjunto()) ?> · Generado el <?= date('d/m/Y H:i') ?></p>
        </div>
    </header>

    <?php if (!empty($filtrosTexto)): ?>
    <div class="meta">
        <?php foreach ($filtrosTexto as $etiqueta => $valor): ?>
        <span><b><?= htmlspecialchars($etiqueta) ?>:</b> <?= htmlspecialchars($valor) ?></span>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="kpis">
        <div class="kpi"><b><?= count($lista) ?></b><span>Encuestas en el reporte</span></div>
        <div class="kpi"><b><?= $activas ?></b><span>Activas</span></div>
        <div class="kpi"><b><?= $cerradas ?></b><span>Cerradas</span></div>
        <div class="kpi"><b><?= $totalVotos ?></b><span>Votos totales</span></div>
    </div>

    <?php if (empty($lista)): ?>
    <p class="vacio">No hay encuestas con los filtros aplicados.</p>
    <?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Código</th>
                <th>Título / pregunta</th>
                <th>Tipo</th>
                <th>Estado</th>
                <th>Destinatario</th>
                <th>Inicio</th>
                <th>Cierre</th>
                <th>Votos</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($lista as $e): ?>
            <tr>
                <td><strong><?= htmlspecialchars($e['codigo']) ?></strong></td>
                <td>
                    <?= htmlspecialchars($e['titulo']) ?>
                    <div class="pregunta"><?= htmlspecialchars($e['pregunta']) ?></div>
                </td>
                <td><?= htmlspecialchars($tipoLabel((string) $e['tipo'])) ?></td>
                <td><span class="tag"><?= htmlspecialchars($estadoLabel((string) $e['estado'])) ?></span></td>
                <td><?= htmlspecialchars($e['destinatario'] === 'torre' && $e['torre_nombre'] ? 'Torre ' . $e['torre_nombre'] : 'Todo el conjunto') ?></td>
                <td><?= !empty($e['fecha_inicio']) ? date('d/m/Y', strtotime($e['fecha_inicio'])) : '—' ?></td>
                <td><?= date('d/m/Y', strtotime($e['fecha_cierre'])) ?></td>
                <td><?= (int) $e['total_votos'] ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php if (!empty($resultados)): ?>
    <h2>Resultados por encuesta</h2>
    <?php foreach ($lista as $e): ?>
        <?php $opciones = $resultados[(int) $e['id']] ?? []; ?>
        <?php if (empty($opciones)) continue; ?>
        <?php
        $votosEncuesta = array_sum(array_map(fn($o) => (int) $o['votos'], $opciones));
        ?>
        <div class="resultado">
            <h3><?= htmlspecialchars($e['codigo'] . ' · ' . $e['titulo']) ?></h3>
            <table>
                <thead>
                    <tr><th>Opción</th><th>Votos</th><th>%</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($opciones as $opcion): ?>
                    <tr>
                        <td><?= htmlspecialchars($opcion['texto']) ?></td>
                        <td><?= (int) $opcion['votos'] ?></td>
                        <td><?= $votosEncuesta > 0 ? number_format((int) $opcion['votos'] * 100 / $votosEncuesta, 1, ',', '.') . '%' : '0%' ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endforeach; ?>
    <?php endif; ?>
    <?php endif; ?>

    <div class="footer">Habbit &copy; <?= date('Y') ?> · Reporte generado automáticamente</div>
</div>

<script>
    if (window.history.length > 1) { setTimeout(() => window.print(), 500); }
</script>
</body>
</html>
