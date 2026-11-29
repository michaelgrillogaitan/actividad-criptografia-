<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/EncuestaModel.php';
require_once __DIR__ . '/../../models/EncuestaAdjuntoModel.php';

Auth::requerir('titular');

$usuarioId = (int) $_SESSION['usuario_id'];
$em        = new EncuestaModel();
$encuestas = $em->getActivasParaTitular($usuarioId);

$opcionesMap = [];
foreach ($encuestas as $enc) {
    $opcionesMap[(int) $enc['id']] = $em->getOpciones((int) $enc['id']);
}
$adjuntosEncuestas = (new EncuestaAdjuntoModel())->getPorEncuestas(array_column($encuestas, 'id'));

$pageTitle = 'Encuestas – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-dark">Encuestas</h1>
        <p class="text-slate-500">Comparte tu opinión con la administración del conjunto.</p>
    </div>

    <?php include_once __DIR__ . '/../layouts/_alert.php'; ?>

    <?php if (empty($encuestas)): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-12 text-center max-w-2xl">
        <i class="fa-solid fa-square-poll-vertical text-slate-200 text-6xl mb-4"></i>
        <p class="text-slate-500 font-medium">No hay encuestas activas</p>
        <p class="text-slate-400 text-sm">Cuando la administración publique una, aparecerá aquí.</p>
    </div>
    <?php else: ?>
    <div class="space-y-4 max-w-2xl">
    <?php foreach ($encuestas as $enc):
        $eid     = (int) $enc['id'];
        $opciones = $opcionesMap[$eid] ?? [];
        $yaVoto  = (bool) $enc['ya_voto'];
        $total   = (int) $enc['total_votos'];
        $recienVoto = !empty($_SESSION['success_encuesta_' . $eid]);
        if ($recienVoto) unset($_SESSION['success_encuesta_' . $eid]);

        $tipoBadge = habbit_badge_tipo_encuesta($enc['tipo']);
    ?>
    <div id="encuesta-<?= $eid ?>" class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">

        <!-- Cabecera -->
        <div class="flex items-start justify-between gap-3 mb-3">
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap mb-1">
                    <span class="<?= $tipoBadge[0] ?> text-xs font-medium px-2 py-0.5 rounded-full">
                        <?= $tipoBadge[1] ?>
                    </span>
                    <?php if ((int) $enc['dias_restantes'] <= 3): ?>
                    <span class="bg-red-100 text-red-600 text-xs font-medium px-2 py-0.5 rounded-full">
                        Cierra en <?= (int) $enc['dias_restantes'] ?> día<?= $enc['dias_restantes'] != 1 ? 's' : '' ?>
                    </span>
                    <?php endif; ?>
                </div>
                <p class="font-bold text-dark"><?= htmlspecialchars($enc['titulo']) ?></p>
                <p class="text-slate-600 text-sm mt-0.5"><?= htmlspecialchars($enc['pregunta']) ?></p>
            </div>
            <p class="text-xs text-slate-400 shrink-0">Cierra <?= date('d/m/Y', strtotime($enc['fecha_cierre'])) ?></p>
        </div>

        <?php
        include_once __DIR__ . '/../layouts/_adjuntos_encuesta.php';
        habbit_vista_adjuntos_encuesta($adjuntosEncuestas[$eid] ?? []);
        ?>

        <?php if ($recienVoto): ?>
        <!-- Confirmación inmediata de voto -->
        <div class="bg-green-50 border border-green-200 text-green-700 rounded-xl px-4 py-3 text-sm flex items-center gap-2">
            <i class="fa-solid fa-circle-check"></i> ¡Gracias por tu respuesta!
        </div>

        <?php elseif ($yaVoto): ?>
        <!-- Resultados (ya votó) -->
        <div class="space-y-2.5 mt-1">
            <p class="text-xs text-slate-400 mb-2 flex items-center gap-1.5">
                <i class="fa-solid fa-check-circle text-green-500"></i>
                Ya respondiste esta encuesta · <?= $total ?> voto<?= $total !== 1 ? 's' : '' ?> totales
            </p>
            <?php foreach ($opciones as $op): ?>
            <?php $pct = $total > 0 ? round((int) $op['votos'] / $total * 100) : 0; ?>
            <div>
                <div class="flex justify-between text-xs mb-1">
                    <span class="text-slate-600 font-medium"><?= htmlspecialchars($op['texto']) ?></span>
                    <span class="text-slate-400"><?= $op['votos'] ?> (<?= $pct ?>%)</span>
                </div>
                <div class="w-full bg-slate-100 rounded-full h-2">
                    <div class="bg-primary h-2 rounded-full transition-all"
                         style="width: <?= $pct ?>%"></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <?php elseif (empty($opciones)): ?>
        <!-- Sin opciones configuradas -->
        <p class="text-sm text-slate-400 italic">Esta encuesta aún no tiene opciones disponibles.</p>

        <?php else: ?>
        <!-- Formulario de votación -->
        <form method="POST" action="<?= BASE_URL ?>routes/encuestas.php" class="mt-1"
              id="form-enc-<?= $eid ?>"
              onsubmit="return validarVoto(<?= $eid ?>)">
            <?= Auth::campoCsrf() ?>
            <input type="hidden" name="action"      value="votar">
            <input type="hidden" name="encuesta_id" value="<?= $eid ?>">

            <?php if ($enc['tipo'] === 'si_no'): ?>
            <!-- Botones Sí / No -->
            <div class="flex gap-3 mb-4">
                <?php foreach ($opciones as $op): ?>
                <button type="button"
                        onclick="elegirOpcion(<?= $eid ?>, <?= $op['id'] ?>)"
                        id="btn-<?= $eid ?>-<?= $op['id'] ?>"
                        class="voto-btn flex-1 py-3 rounded-xl border-2 border-slate-200 font-semibold text-slate-600 text-sm hover:border-blue-300 transition">
                    <?= htmlspecialchars($op['texto']) ?>
                </button>
                <?php endforeach; ?>
            </div>

            <?php elseif ($enc['tipo'] === 'calificacion'): ?>
            <!-- Círculos numerados -->
            <div class="flex gap-2 flex-wrap mb-4">
                <?php foreach ($opciones as $op): ?>
                <button type="button"
                        onclick="elegirOpcion(<?= $eid ?>, <?= $op['id'] ?>)"
                        id="btn-<?= $eid ?>-<?= $op['id'] ?>"
                        class="voto-btn w-11 h-11 rounded-xl border-2 border-slate-200 font-bold text-slate-500 text-sm hover:border-yellow-300 transition">
                    <?= htmlspecialchars($op['texto']) ?>
                </button>
                <?php endforeach; ?>
            </div>

            <?php else: ?>
            <!-- Opción múltiple -->
            <div class="space-y-2 mb-4">
                <?php foreach ($opciones as $op): ?>
                <button type="button"
                        onclick="elegirOpcion(<?= $eid ?>, <?= $op['id'] ?>)"
                        id="btn-<?= $eid ?>-<?= $op['id'] ?>"
                        class="voto-btn w-full text-left flex items-center gap-3 px-4 py-3 rounded-xl border border-slate-200 text-sm text-slate-700 hover:border-blue-300 hover:bg-blue-50 transition">
                    <span class="w-4 h-4 rounded-full border-2 border-slate-300 shrink-0 flex items-center justify-center" id="dot-<?= $eid ?>-<?= $op['id'] ?>"></span>
                    <?= htmlspecialchars($op['texto']) ?>
                </button>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Campo oculto que se llena al elegir -->
            <input type="hidden" name="opcion_id" id="opcion-sel-<?= $eid ?>" value="">

            <p id="err-voto-<?= $eid ?>" class="text-red-500 text-xs mb-2 hidden">
                Debes seleccionar una opción antes de enviar.
            </p>

            <button type="submit"
                    class="w-full py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition shadow shadow-primary/20">
                <i class="fa-solid fa-paper-plane mr-1.5"></i>Enviar respuesta
            </button>
        </form>
        <?php endif; ?>

    </div>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <script>
    var _votoSeleccionado = {};

    function elegirOpcion(eid, opId) {
        _votoSeleccionado[eid] = opId;

        document.querySelectorAll('[id^="btn-' + eid + '-"]').forEach(function(btn) {
            btn.classList.remove('border-primary', 'bg-primary/10', 'text-primary',
                                 'border-yellow-400', 'bg-yellow-50', 'text-yellow-600');
            btn.classList.add('border-slate-200');
            var dot = document.getElementById('dot-' + eid + '-' + btn.id.split('-')[2]);
            if (dot) { dot.innerHTML = ''; dot.classList.remove('border-primary', 'bg-primary'); dot.classList.add('border-slate-300'); }
        });

        var sel = document.getElementById('btn-' + eid + '-' + opId);
        if (sel) {
            sel.classList.remove('border-slate-200');
            sel.classList.add('border-primary', 'bg-primary/10', 'text-primary');
            var dot = document.getElementById('dot-' + eid + '-' + opId);
            if (dot) { dot.innerHTML = '<span class="w-2 h-2 rounded-full bg-primary block"></span>'; dot.classList.remove('border-slate-300'); dot.classList.add('border-primary'); }
        }

        var hidden = document.getElementById('opcion-sel-' + eid);
        if (hidden) hidden.value = opId;
        var err = document.getElementById('err-voto-' + eid);
        if (err) err.classList.add('hidden');
    }

    function validarVoto(eid) {
        var hidden = document.getElementById('opcion-sel-' + eid);
        if (!hidden || !hidden.value) {
            var err = document.getElementById('err-voto-' + eid);
            if (err) err.classList.remove('hidden');
            return false;
        }
        return true;
    }
    </script>
</main>

</div></body></html>
