<?php
/**
 * Exportación de solicitudes para el staff: PDF imprimible y Excel (.xlsx).
 *
 * La usan los botones de views/layouts/_filtros_solicitudes.php. Recibe:
 *   ?rol=administrador|contador|convivencia   → qué listado se exporta (y qué rol se exige)
 *   ?format=pdf|excel                         → formato de descarga
 *   … el resto de filtros de la vista (fechas, estado, prioridad, categoría, torre,
 *     apartamento, orden, archivadas y, en Administración, rol_creador).
 *
 * No duplica consultas: reutiliza TicketModel::getParaAdministrador/Contador/Convivencia
 * y los mismos helpers de filtros de las vistas, para que el archivo coincida con la
 * pantalla. El PDF sigue el patrón del proyecto (HTML limpio + window.print()).
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/TicketModel.php';

$rol = filter_input(INPUT_GET, 'rol', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
if (!in_array($rol, ['administrador', 'contador', 'convivencia'], true)) {
    http_response_code(400);
    exit('Reporte no válido.');
}
Auth::requerir($rol);

$format = strtolower(filter_input(INPUT_GET, 'format', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'pdf');
if (!in_array($format, ['pdf', 'excel'], true)) {
    $format = 'pdf';
}

$tm = new TicketModel();
[$fechaDesde, $fechaHasta] = habbit_sol_rango_get();

$filtros = habbit_sol_filtros_get();
$filtros['archivados'] = !empty(filter_input(INPUT_GET, 'archivadas', FILTER_SANITIZE_NUMBER_INT)) ? 1 : 0;

$tabActual = '';
if ($rol === 'administrador') {
    $tabActual = filter_input(INPUT_GET, 'rol_creador', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'titular';
    if (!in_array($tabActual, ['titular', 'celador'], true)) {
        $tabActual = 'titular';
    }
    $filtros['rol_creador'] = $tabActual;
    $tickets = $tm->getParaAdministrador($filtros);
} elseif ($rol === 'contador') {
    $tickets = $tm->getParaContador($filtros);
} else {
    $tickets = $tm->getParaConvivencia($filtros);
}

$tickets = habbit_sol_por_fecha($tickets, $fechaDesde, $fechaHasta);

$rolLabel = match ($rol) {
    'contador' => 'Contaduría',
    'convivencia' => 'Convivencia',
    default => 'Administración',
};

$estadosCatalogo = habbit_catalogo_estados_ticket();
$conAsignado = $rol === 'administrador';
$nombreArchivo = 'solicitudes_' . $rol . '_' . date('Y-m-d');

// Etiquetas legibles de los filtros aplicados (para la cabecera del PDF).
$categoriasPorId = [];
foreach ($tm->getCategorias() as $cat) {
    $categoriasPorId[(int) $cat['id']] = $cat['nombre'];
}
$torresPorId = [];
foreach ($tm->getTorres() as $torre) {
    $torresPorId[(int) $torre['id']] = $torre['nombre'];
}
$aptosPorId = [];
foreach ($tm->getApartamentosConTorre() as $apto) {
    $aptosPorId[(int) $apto['id']] = $apto['numero'];
}

$filtrosTexto = [
    'Período' => date('d/m/Y', strtotime($fechaDesde)) . ' – ' . date('d/m/Y', strtotime($fechaHasta)),
];
if ($rol === 'administrador') {
    $filtrosTexto['Listado'] = $tabActual === 'celador' ? 'Celadores' : 'Residentes';
}
if (!empty($filtros['estado'])) {
    $filtrosTexto['Estado'] = $estadosCatalogo[$filtros['estado']]['label'] ?? ucfirst($filtros['estado']);
}
if (!empty($filtros['prioridad'])) {
    $filtrosTexto['Prioridad'] = ucfirst($filtros['prioridad']);
}
if (!empty($filtros['categoria_id'])) {
    $filtrosTexto['Categoría'] = $categoriasPorId[(int) $filtros['categoria_id']] ?? ('#' . (int) $filtros['categoria_id']);
}
if (!empty($filtros['torre_id'])) {
    $filtrosTexto['Torre'] = $torresPorId[(int) $filtros['torre_id']] ?? ('#' . (int) $filtros['torre_id']);
}
if (!empty($filtros['apartamento_id'])) {
    $filtrosTexto['Apartamento'] = $aptosPorId[(int) $filtros['apartamento_id']] ?? ('#' . (int) $filtros['apartamento_id']);
}
if (!empty($filtros['archivados'])) {
    $filtrosTexto['Archivo'] = 'Solo archivadas';
}

/** Filas ya normalizadas, iguales para PDF y Excel. */
$filas = [];
foreach ($tickets as $t) {
    $estadoCodigo = (!empty($t['escalado_admin']) && !empty($t['estado_admin']))
        ? $t['estado_admin']
        : $t['estado'];
    $estadoLabel = $estadosCatalogo[$estadoCodigo]['label'] ?? ucfirst($estadoCodigo);

    $asignadoA = '';
    if ($conAsignado) {
        $asignadoA = match (true) {
            !empty($t['escalado_admin'])        => 'Escalado desde Convivencia',
            $t['destino_rol'] === 'convivencia' => 'Convivencia (solo lectura)',
            $t['destino_rol'] === 'contador'    => 'Contaduría (solo lectura)',
            default => ($t['asignado_nombre'] ?? '') ?: 'Administración',
        };
    }

    $filas[] = [
        'id'        => (int) $t['id'],
        'categoria' => $t['categoria'],
        'titulo'    => $t['titulo'],
        'creador'   => trim(($t['creador_nombre'] ?? '') . ' ' . ($t['creador_apellido'] ?? '')),
        'unidad'    => trim((string) ($t['creador_torre'] ?? '') . (!empty($t['creador_apto']) ? ' · Apto ' . $t['creador_apto'] : '')),
        'prioridad' => ucfirst((string) $t['prioridad']),
        'estado'    => $estadoLabel,
        'final'     => habbit_estado_ticket_es_final($estadoCodigo),
        'asignado'  => $asignadoA,
        'fecha'     => date('d/m/Y H:i', strtotime($t['creado_en'])),
    ];
}

// ── Excel (.xlsx) ────────────────────────────────────────────────────
if ($format === 'excel') {
    require_once __DIR__ . '/../../services/XlsxWriter.php';

    $xlsx = new XlsxWriter();
    $xlsx->addSheet('Solicitudes');

    $encabezado = ['ID', 'Categoría', 'Asunto', 'Residente', 'Unidad', 'Prioridad', 'Estado'];
    if ($conAsignado) {
        $encabezado[] = 'Asignado a';
    }
    $encabezado[] = 'Fecha';

    $tipos = ['number', 'string', 'string', 'string', 'string', 'string', 'string'];
    if ($conAsignado) {
        $tipos[] = 'string';
    }
    $tipos[] = 'string';
    $xlsx->setColumnTypes($tipos);
    $xlsx->addRow($encabezado, true);

    foreach ($filas as $fila) {
        $valores = [
            $fila['id'],
            $fila['categoria'],
            $fila['titulo'],
            $fila['creador'],
            $fila['unidad'],
            $fila['prioridad'],
            $fila['estado'],
        ];
        if ($conAsignado) {
            $valores[] = $fila['asignado'];
        }
        $valores[] = $fila['fecha'];
        $xlsx->addRow($valores);
    }

    $xlsx->download($nombreArchivo . '.xlsx');
}

// ── PDF (HTML imprimible) ────────────────────────────────────────────
$logo = habbit_logo_conjunto();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte de Solicitudes – <?= htmlspecialchars(habbit_nombre_conjunto()) ?></title>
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
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th { text-align: left; background: #1e293b; color: #fff; padding: 8px 10px; font-size: 10px;
             text-transform: uppercase; letter-spacing: .04em; }
        td { padding: 8px 10px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        tr:nth-child(even) td { background: #fafbfc; }
        .estado { display: inline-block; font-size: 10px; padding: 2px 8px; border-radius: 99px;
                  background: #e0f2fe; color: #0369a1; white-space: nowrap; }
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
        }
    </style>
</head>
<body>

<div class="no-print">
    <button class="btn" onclick="window.print()">Imprimir / Guardar PDF</button>
    <a class="btn sec" href="<?= BASE_URL ?>views/<?= htmlspecialchars($rol === 'administrador' ? 'administrador' : $rol) ?>/tickets.php">Volver</a>
</div>

<div class="hoja">
    <header>
        <?php if ($logo): ?><img src="<?= htmlspecialchars($logo) ?>" alt=""><?php endif; ?>
        <div>
            <h1>Reporte de Solicitudes · <?= htmlspecialchars($rolLabel) ?></h1>
            <p class="sub"><?= htmlspecialchars(habbit_nombre_conjunto()) ?> · Generado el <?= date('d/m/Y H:i') ?></p>
        </div>
    </header>

    <div class="meta">
        <?php foreach ($filtrosTexto as $etiqueta => $valor): ?>
        <span><b><?= htmlspecialchars($etiqueta) ?>:</b> <?= htmlspecialchars($valor) ?></span>
        <?php endforeach; ?>
    </div>

    <div class="kpis">
        <div class="kpi"><b><?= count($filas) ?></b><span>Solicitudes en el reporte</span></div>
        <div class="kpi"><b><?= count(array_filter($filas, fn($f) => !$f['final'])) ?></b><span>En curso</span></div>
        <div class="kpi"><b><?= count(array_filter($filas, fn($f) => $f['final'])) ?></b><span>Finalizadas</span></div>
    </div>

    <?php if (empty($filas)): ?>
    <p class="vacio">No hay solicitudes con los filtros aplicados.</p>
    <?php else: ?>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Categoría</th>
                <th>Asunto</th>
                <th>Residente</th>
                <th>Unidad</th>
                <th>Prioridad</th>
                <th>Estado</th>
                <?php if ($conAsignado): ?><th>Asignado a</th><?php endif; ?>
                <th>Fecha</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($filas as $f): ?>
            <tr>
                <td><strong>#<?= (int) $f['id'] ?></strong></td>
                <td><?= htmlspecialchars($f['categoria']) ?></td>
                <td><?= htmlspecialchars($f['titulo']) ?></td>
                <td><?= htmlspecialchars($f['creador']) ?></td>
                <td><?= htmlspecialchars($f['unidad']) ?></td>
                <td><?= htmlspecialchars($f['prioridad']) ?></td>
                <td><span class="estado"><?= htmlspecialchars($f['estado']) ?></span></td>
                <?php if ($conAsignado): ?><td><?= htmlspecialchars($f['asignado']) ?></td><?php endif; ?>
                <td><?= htmlspecialchars($f['fecha']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <div class="footer">Habbit &copy; <?= date('Y') ?> · Reporte generado automáticamente</div>
</div>

<script>
    if (window.history.length > 1) { setTimeout(() => window.print(), 500); }
</script>
</body>
</html>
