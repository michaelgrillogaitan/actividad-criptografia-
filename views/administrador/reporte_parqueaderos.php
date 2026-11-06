<?php
/**
 * Reporte imprimible de parqueaderos: a qué apartamento pertenece cada puesto y
 * con qué vehículo. Lo sirve ParqueaderoController::reporte(), que ya validó el rol
 * y dejó $filas con el resultado de ParqueaderoModel::getReporteParqueaderos().
 *
 * Es una página independiente (no usa sidebar) para que al imprimirla salga limpia.
 */
if (!isset($filas)) { header('Location: ' . BASE_URL . 'views/administrador/parqueaderos.php'); exit; }

$asignados = array_values(array_filter($filas, fn($f) => !empty($f['titular_nombre'])));
$libres    = count($filas) - count($asignados);
$porTipo   = ['carro' => 0, 'moto' => 0];
foreach ($asignados as $f) {
    if (isset($porTipo[$f['tipo_zona']])) $porTipo[$f['tipo_zona']]++;
}

$etiquetaVehiculo = fn(?string $t) => match ($t) {
    'carro'  => 'Carro',
    'moto'   => 'Moto',
    'ambos'  => 'Carro y moto',
    default  => '—',
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte de Parqueaderos – <?= htmlspecialchars(habbit_nombre_conjunto()) ?></title>
    <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/logos/FAVICON.png">
    <style>
        * { box-sizing: border-box; }
        body { font-family: -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: #1e293b;
               margin: 0; padding: 32px; background: #f8fafc; }
        .hoja { max-width: 1100px; margin: 0 auto; background: #fff; padding: 32px;
                border-radius: 16px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        header { display: flex; align-items: center; gap: 16px; border-bottom: 2px solid #e2e8f0;
                 padding-bottom: 16px; margin-bottom: 20px; }
        header img { height: 48px; width: auto; }
        h1 { font-size: 20px; margin: 0; }
        .sub { font-size: 12px; color: #64748b; margin-top: 2px; }
        .kpis { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 20px; }
        .kpi { flex: 1; min-width: 120px; background: #f1f5f9; border-radius: 10px; padding: 10px 14px; }
        .kpi b { display: block; font-size: 22px; line-height: 1.1; }
        .kpi span { font-size: 11px; color: #64748b; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th { text-align: left; background: #f1f5f9; padding: 8px 10px; font-size: 11px;
             text-transform: uppercase; letter-spacing: .03em; color: #475569; }
        td { padding: 8px 10px; border-bottom: 1px solid #e2e8f0; }
        tr:nth-child(even) td { background: #fafbfc; }
        .libre { color: #94a3b8; font-style: italic; }
        .tag { display: inline-block; font-size: 10px; padding: 2px 7px; border-radius: 99px;
               background: #e0f2fe; color: #0369a1; }
        .tag.moto { background: #eef2ff; color: #4338ca; }
        .no-print { text-align: center; margin: 0 auto 20px; max-width: 1100px; }
        .btn { background: #38b6ff; color: #fff; border: 0; padding: 10px 18px; border-radius: 10px;
               font-size: 13px; font-weight: 600; cursor: pointer; }
        .btn.sec { background: #fff; color: #475569; border: 1px solid #cbd5e1; margin-left: 8px; }
        .btn.excel { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; margin-left: 8px;
                     text-decoration: none; display: inline-block; }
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
    <button class="btn" onclick="window.print()">Descargar PDF / Imprimir</button>
    <a class="btn excel" href="<?= BASE_URL ?>routes/parqueaderos.php?action=reporte&amp;format=excel">
        Descargar Excel
    </a>
    <a class="btn sec" href="<?= BASE_URL ?>views/administrador/parqueaderos.php">Volver</a>
</div>

<div class="hoja">
    <header>
        <?php $logo = habbit_logo_conjunto(); ?>
        <?php if ($logo): ?><img src="<?= htmlspecialchars($logo) ?>" alt=""><?php endif; ?>
        <div>
            <h1>Reporte de Parqueaderos</h1>
            <p class="sub">
                <?= htmlspecialchars(habbit_nombre_conjunto()) ?>
                · Generado el <?= date('d/m/Y H:i') ?>
            </p>
        </div>
    </header>

    <div class="kpis">
        <div class="kpi"><b><?= count($filas) ?></b><span>Puestos totales</span></div>
        <div class="kpi"><b><?= count($asignados) ?></b><span>Asignados</span></div>
        <div class="kpi"><b><?= $libres ?></b><span>Libres</span></div>
        <div class="kpi"><b><?= $porTipo['carro'] ?></b><span>Carros asignados</span></div>
        <div class="kpi"><b><?= $porTipo['moto'] ?></b><span>Motos asignadas</span></div>
    </div>

    <?php if (empty($filas)): ?>
    <p class="libre">No hay parqueaderos registrados.</p>
    <?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Zona</th>
                <th>Tipo</th>
                <th>Puesto</th>
                <th>Torre</th>
                <th>Apto</th>
                <th>Titular</th>
                <th>Vehículo</th>
                <th>Placa</th>
                <th>Teléfono</th>
                <th>Desde</th>
                <th>Asignación</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($filas as $f): ?>
            <?php $ocupado = !empty($f['titular_nombre']); ?>
            <tr>
                <td><?= htmlspecialchars($f['zona']) ?></td>
                <td><span class="tag <?= $f['tipo_zona'] === 'moto' ? 'moto' : '' ?>"><?= htmlspecialchars(ucfirst($f['tipo_zona'])) ?></span></td>
                <td><strong><?= htmlspecialchars($f['puesto']) ?></strong></td>
                <?php if ($ocupado): ?>
                <td><?= htmlspecialchars($f['torre'] ?? '—') ?></td>
                <td><?= htmlspecialchars($f['apartamento'] ?? '—') ?></td>
                <td><?= htmlspecialchars($f['titular_nombre'] . ' ' . $f['titular_apellido']) ?></td>
                <td><?= $etiquetaVehiculo($f['tipo_vehiculo'] ?? null) ?></td>
                <td><?= htmlspecialchars($f['placa_vehiculo'] ?: '—') ?></td>
                <td><?= htmlspecialchars($f['telefono'] ?: '—') ?></td>
                <td><?= $f['fecha_inicio'] ? date('d/m/Y', strtotime($f['fecha_inicio'])) : '—' ?></td>
                <td><?= htmlspecialchars(ucfirst($f['tipo_asignacion'] ?? '—')) ?></td>
                <?php else: ?>
                <td class="libre" colspan="8">Libre</td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

</body>
</html>
