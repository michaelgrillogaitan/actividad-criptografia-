<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/LlamadoAtencionModel.php';

Auth::requerir('titular');

$lam        = new LlamadoAtencionModel();
$titular_id = (int) $_SESSION['usuario_id'];

// Se traen todos (vigentes + retirados) en una sola consulta y se separan en PHP:
// el titular ve su historial completo, pero solo los vigentes cuentan como activos.
$todos      = $lam->getPorUsuario($titular_id, false);
$vigentes   = array_values(array_filter($todos, fn($l) => (int) $l['activo'] === 1));
$retirados  = array_values(array_filter($todos, fn($l) => (int) $l['activo'] === 0));
$documentos = $lam->getDocumentosPorLlamados(array_column($todos, 'id'));

$pageTitle = 'Mis Llamados de Atención – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-dark">Mis Llamados de Atención</h1>
        <p class="text-slate-500">Consulta los llamados que la administración, convivencia o portería te han emitido.</p>
    </div>

    <!-- Estado actual -->
    <?php if (empty($vigentes)): ?>
    <div class="bg-emerald-50 border border-emerald-200 rounded-2xl px-5 py-4 mb-6 flex items-center gap-4">
        <div class="w-11 h-11 rounded-xl bg-emerald-100 flex items-center justify-center flex-shrink-0">
            <i class="fa-solid fa-circle-check text-emerald-500 text-lg"></i>
        </div>
        <div>
            <p class="font-bold text-emerald-800 text-sm">No tienes llamados de atención vigentes</p>
            <p class="text-xs text-emerald-700 mt-0.5">Tu convivencia en el conjunto está al día. ¡Gracias!</p>
        </div>
    </div>
    <?php else: ?>
    <div class="bg-red-50 border border-red-300 rounded-2xl px-5 py-4 mb-6 flex items-center gap-4">
        <div class="w-11 h-11 rounded-xl bg-red-100 flex items-center justify-center flex-shrink-0">
            <i class="fa-solid fa-triangle-exclamation text-red-500 text-lg"></i>
        </div>
        <div>
            <p class="font-bold text-red-800 text-sm">
                Tienes <?= count($vigentes) ?> llamado<?= count($vigentes) === 1 ? '' : 's' ?> de atención vigente<?= count($vigentes) === 1 ? '' : 's' ?>
            </p>
            <p class="text-xs text-red-700 mt-0.5">
                Permanecerá<?= count($vigentes) === 1 ? '' : 'n' ?> aquí hasta que la administración,
                el comité de convivencia o la portería lo<?= count($vigentes) === 1 ? '' : 's' ?>
                retire<?= count($vigentes) === 1 ? '' : 'n' ?>.
            </p>
        </div>
    </div>
    <?php endif; ?>

    <!-- Llamados vigentes -->
    <?php if (!empty($vigentes)): ?>
    <div class="space-y-3 mb-6">
        <?php foreach ($vigentes as $l): ?>
        <div class="bg-white border border-red-200 rounded-2xl shadow-sm px-5 py-4">
            <div class="flex items-start justify-between gap-3 flex-wrap">
                <p class="font-bold text-red-800"><?= htmlspecialchars($l['motivo']) ?></p>
                <span class="text-[11px] font-semibold px-2.5 py-1 rounded-lg bg-red-100 text-red-700 whitespace-nowrap">
                    Vigente
                </span>
            </div>
            <p class="text-sm text-slate-600 mt-2 leading-relaxed whitespace-pre-line"><?= htmlspecialchars($l['descripcion']) ?></p>
            <p class="text-[11px] text-slate-400 mt-3">
                <?= date('d/m/Y', strtotime($l['creado_en'])) ?>
                · Emitido por <?= htmlspecialchars($l['emisor_nombre'] . ' ' . $l['emisor_apellido']) ?>
                (<?= htmlspecialchars(ucfirst($l['emisor_rol'])) ?>)
            </p>
            <?php include_once __DIR__ . '/../layouts/_documentos_llamado.php'; habbit_vista_documentos_llamado($documentos[$l['id']] ?? []); ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Historial de retirados -->
    <?php if (!empty($retirados)): ?>
    <details class="bg-white rounded-2xl shadow-sm border border-slate-100">
        <summary class="px-5 py-4 cursor-pointer text-sm font-semibold text-slate-600 select-none">
            <i class="fa-solid fa-clock-rotate-left text-slate-400 mr-1.5"></i>
            Historial de llamados retirados (<?= count($retirados) ?>)
        </summary>
        <div class="px-5 pb-5 space-y-3">
            <?php foreach ($retirados as $l): ?>
            <div class="border border-slate-200 rounded-xl px-4 py-3 bg-slate-50">
                <div class="flex items-start justify-between gap-3 flex-wrap">
                    <p class="font-semibold text-slate-600 text-sm"><?= htmlspecialchars($l['motivo']) ?></p>
                    <span class="text-[11px] font-semibold px-2.5 py-1 rounded-lg bg-emerald-100 text-emerald-700 whitespace-nowrap">
                        Retirado
                    </span>
                </div>
                <p class="text-sm text-slate-500 mt-1.5 leading-relaxed whitespace-pre-line"><?= htmlspecialchars($l['descripcion']) ?></p>
                <p class="text-[11px] text-slate-400 mt-2">
                    Emitido el <?= date('d/m/Y', strtotime($l['creado_en'])) ?>
                    por <?= htmlspecialchars($l['emisor_nombre'] . ' ' . $l['emisor_apellido']) ?>
                    <?php if (!empty($l['retirado_en'])): ?>
                        · Retirado el <?= date('d/m/Y', strtotime($l['retirado_en'])) ?>
                        <?php if (!empty($l['retirador_nombre'])): ?>
                            por <?= htmlspecialchars($l['retirador_nombre'] . ' ' . $l['retirador_apellido']) ?>
                        <?php endif; ?>
                    <?php endif; ?>
                </p>
                <?php include_once __DIR__ . '/../layouts/_documentos_llamado.php'; habbit_vista_documentos_llamado($documentos[$l['id']] ?? []); ?>
            </div>
            <?php endforeach; ?>
        </div>
    </details>
    <?php endif; ?>

    <?php if (empty($todos)): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 px-5 py-10 text-center">
        <i class="fa-solid fa-face-smile text-slate-200 text-4xl mb-3"></i>
        <p class="text-sm text-slate-400">Nunca has recibido un llamado de atención.</p>
    </div>
    <?php endif; ?>
</main>

</div></body></html>
