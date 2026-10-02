<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/BaseModel.php';
require_once __DIR__ . '/../../models/ReservaModel.php';
require_once __DIR__ . '/../../models/EncuestaModel.php';
require_once __DIR__ . '/../../models/NoticiaAdjuntoModel.php';

Auth::requerir(['titular','administrador','contador','celador']);

// Consulta noticias publicadas
class NoticiaModel extends BaseModel {
    public function getPublicadas(): array {
        return $this->query(
            "SELECT n.*, u.nombre AS autor, u.apellido AS autor_apellido
             FROM noticias n JOIN usuarios u ON u.id = n.autor_id
             WHERE n.publicado = 1 ORDER BY n.creado_en DESC LIMIT 30"
        )->fetchAll();
    }
    public function getNotifNoticias(int $usuarioId): bool {
        $row = $this->query(
            "SELECT notif_noticias FROM usuarios WHERE id = ?", [$usuarioId]
        )->fetch();
        return (bool)(int)($row['notif_noticias'] ?? 1);
    }
}

$nm        = new NoticiaModel();
$noticias  = $nm->getPublicadas();
$adjuntos  = (new NoticiaAdjuntoModel())->getPorNoticias(array_column($noticias, 'id'));
$rm        = new ReservaModel();
$reservas  = $rm->getReservasActivasProximas();

$usuarioId     = (int) $_SESSION['usuario_id'];
$notifNoticias = $nm->getNotifNoticias($usuarioId);
$em        = new EncuestaModel();
$encuestas = [];
if ($_SESSION['usuario_rol'] === 'titular') {
    $encuestas    = $em->getActivasParaTitular($usuarioId);
    $opcionesMap  = [];
    foreach ($encuestas as $enc) {
        $opcionesMap[$enc['id']] = $em->getOpciones((int)$enc['id']);
    }
}

$pageTitle = 'Noticias – Habbit';

function renderContenidoNoticia(string $texto): string {
    $lines  = explode("\n", $texto);
    $html   = '';
    $inList = false;
    foreach ($lines as $line) {
        $t = trim($line);
        if (str_starts_with($t, '•')) {
            if (!$inList) { $html .= '<ul class="list-disc list-inside space-y-1 mt-2">'; $inList = true; }
            $html .= '<li class="text-slate-600 text-sm">' . htmlspecialchars(ltrim(substr($t, mb_strlen('•')))) . '</li>';
        } else {
            if ($inList) { $html .= '</ul>'; $inList = false; }
            if ($t !== '') $html .= '<p class="text-slate-600 leading-relaxed text-sm">' . htmlspecialchars($t) . '</p>';
        }
    }
    if ($inList) $html .= '</ul>';
    return $html;
}
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <div class="mb-6 flex items-start justify-between gap-4 flex-wrap">
        <div>
            <h1 class="text-2xl font-bold text-dark">Noticias y Comunicados</h1>
            <p class="text-slate-500">Mantente informado sobre el conjunto.</p>
        </div>
        <?php if ($_SESSION['usuario_rol'] === 'titular'): ?>
        <form method="POST" action="<?= BASE_URL ?>routes/usuarios.php">
            <?= Auth::campoCsrf() ?>
            <input type="hidden" name="action" value="toggle_notif_noticias">
            <button type="submit"
                    class="flex items-center gap-2 px-4 py-2 rounded-xl border text-sm font-medium transition
                           <?= $notifNoticias
                               ? 'bg-primary/10 border-primary/30 text-primary hover:bg-primary/20'
                               : 'bg-slate-100 border-slate-200 text-slate-500 hover:bg-slate-200' ?>">
                <i class="fa-solid <?= $notifNoticias ? 'fa-bell' : 'fa-bell-slash' ?>"></i>
                <?= $notifNoticias ? 'Notificaciones activas' : 'Notificaciones desactivadas' ?>
            </button>
        </form>
        <?php endif; ?>
    </div>

    <?php include_once __DIR__ . '/../layouts/_alert.php'; ?>

    <?php if (empty($noticias)): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-12 text-center max-w-2xl">
        <i class="fa-solid fa-newspaper text-slate-200 text-6xl mb-4"></i>
        <p class="text-slate-500 font-medium">Sin comunicados por el momento</p>
        <p class="text-slate-400 text-sm">La administración publicará noticias aquí.</p>
    </div>
    <?php else: ?>
    <div class="space-y-3 max-w-2xl">
        <?php foreach ($noticias as $i => $n): ?>
        <article class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
            <button type="button"
                    onclick="toggleNoticia(<?= $i ?>)"
                    class="w-full text-left px-6 py-4 flex items-center justify-between gap-4 hover:bg-slate-50 transition">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-8 h-8 rounded-full bg-primary/15 flex items-center justify-center text-primary font-bold text-sm shrink-0">
                        <?= strtoupper(substr($n['autor'], 0, 1)) ?>
                    </div>
                    <div class="min-w-0">
                        <p class="font-semibold text-dark text-sm truncate"><?= htmlspecialchars($n['titulo']) ?></p>
                        <p class="text-xs text-slate-400">
                            <?= htmlspecialchars($n['autor'] . ' ' . $n['autor_apellido']) ?>
                            · <time><?= date('d \d\e F, Y', strtotime($n['creado_en'])) ?></time>
                        </p>
                    </div>
                </div>
                <i id="ico-<?= $i ?>" class="fa-solid fa-chevron-down text-slate-400 text-xs shrink-0 transition-transform duration-200"></i>
            </button>
            <div id="body-<?= $i ?>" class="hidden">
                <?php if (!empty($n['imagen_url'])): ?>
                <img src="<?= BASE_URL ?>uploads/<?= htmlspecialchars($n['imagen_url']) ?>"
                     alt="comunicado"
                     class="w-full max-h-64 object-cover">
                <?php endif; ?>
                <div class="px-6 pb-5 pt-1 space-y-1 border-t border-slate-100">
                    <?= renderContenidoNoticia($n['contenido']) ?>
                </div>
                <?php $adjNoticia = $adjuntos[$n['id']] ?? []; include __DIR__ . '/../layouts/_adjuntos_noticia.php'; ?>
            </div>
        </article>
        <?php endforeach; ?>
    </div>

    <script>
    function toggleNoticia(i) {
        const body = document.getElementById('body-' + i);
        const ico  = document.getElementById('ico-' + i);
        const open = !body.classList.contains('hidden');
        body.classList.toggle('hidden', open);
        ico.style.transform = open ? '' : 'rotate(180deg)';
    }
    </script>
    <?php endif; ?>

    <!-- ── Encuestas Activas ────────────────────────────────────── -->
    <?php if (!empty($encuestas)): ?>
    <div class="mt-8 max-w-2xl">
        <h2 class="text-lg font-bold text-dark mb-3 flex items-center gap-2">
            <i class="fa-solid fa-square-poll-vertical text-primary"></i> Encuestas
        </h2>
        <div class="space-y-4">
        <?php foreach ($encuestas as $enc):
            $eid     = (int) $enc['id'];
            $opciones = $opcionesMap[$eid] ?? [];
            $yaVoto  = (bool) $enc['ya_voto'];
            $total   = (int) $enc['total_votos'];
            $recienVoto = !empty($_SESSION['success_encuesta_' . $eid]);
            if ($recienVoto) unset($_SESSION['success_encuesta_' . $eid]);

            $tipoBadge = match($enc['tipo']) {
                'si_no'           => ['bg-purple-100 text-purple-700', 'Sí / No'],
                'calificacion'    => ['bg-yellow-100 text-yellow-700', 'Calificación'],
                default           => ['bg-blue-100 text-blue-700',     'Opción múltiple'],
            };
        ?>
        <div id="encuesta-<?= $eid ?>" class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5">

            <!-- Cabecera -->
            <div class="flex items-start justify-between gap-3 mb-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap mb-1">
                        <span class="<?= $tipoBadge[0] ?> text-xs font-medium px-2 py-0.5 rounded-full">
                            <?= $tipoBadge[1] ?>
                        </span>
                        <?php if ((int)$enc['dias_restantes'] <= 3): ?>
                        <span class="bg-red-100 text-red-600 text-xs font-medium px-2 py-0.5 rounded-full">
                            Cierra en <?= (int)$enc['dias_restantes'] ?> día<?= $enc['dias_restantes'] != 1 ? 's' : '' ?>
                        </span>
                        <?php endif; ?>
                    </div>
                    <p class="font-bold text-dark"><?= htmlspecialchars($enc['titulo']) ?></p>
                    <p class="text-slate-600 text-sm mt-0.5"><?= htmlspecialchars($enc['pregunta']) ?></p>
                </div>
                <p class="text-xs text-slate-400 shrink-0">Cierra <?= date('d/m/Y', strtotime($enc['fecha_cierre'])) ?></p>
            </div>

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
                <?php $pct = $total > 0 ? round((int)$op['votos'] / $total * 100) : 0; ?>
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
    </div>
    <?php endif; ?>

    <script>
    var _votoSeleccionado = {};

    function elegirOpcion(eid, opId) {
        _votoSeleccionado[eid] = opId;

        // Quitar estilo activo de todos los botones de esta encuesta
        document.querySelectorAll('[id^="btn-' + eid + '-"]').forEach(function(btn) {
            btn.classList.remove('border-primary', 'bg-primary/10', 'text-primary',
                                 'border-yellow-400', 'bg-yellow-50', 'text-yellow-600');
            btn.classList.add('border-slate-200');
            var dot = document.getElementById('dot-' + eid + '-' + btn.id.split('-')[2]);
            if (dot) { dot.innerHTML = ''; dot.classList.remove('border-primary', 'bg-primary'); dot.classList.add('border-slate-300'); }
        });

        // Aplicar estilo al botón seleccionado
        var sel = document.getElementById('btn-' + eid + '-' + opId);
        if (sel) {
            sel.classList.remove('border-slate-200');
            sel.classList.add('border-primary', 'bg-primary/10', 'text-primary');
            var dot = document.getElementById('dot-' + eid + '-' + opId);
            if (dot) { dot.innerHTML = '<span class="w-2 h-2 rounded-full bg-primary block"></span>'; dot.classList.remove('border-slate-300'); dot.classList.add('border-primary'); }
        }

        // Llenar el campo oculto y ocultar el error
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

    <!-- ── Espacios Reservados ──────────────────────────────────── -->
    <?php if (!empty($reservas)): ?>
    <div class="mt-8 max-w-2xl">
        <h2 class="text-lg font-bold text-dark mb-3 flex items-center gap-2">
            <i class="fa-solid fa-calendar-check text-primary"></i> Espacios Reservados
        </h2>
        <div class="space-y-2">
            <?php foreach ($reservas as $r): ?>
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 px-5 py-4 flex items-center gap-4">
                <div class="w-11 h-11 rounded-xl bg-primary/10 flex flex-col items-center justify-center shrink-0 text-primary">
                    <span class="text-[10px] font-bold leading-none uppercase"><?= date('M', strtotime($r['fecha_reserva'])) ?></span>
                    <span class="text-base font-extrabold leading-none"><?= date('d', strtotime($r['fecha_reserva'])) ?></span>
                </div>
                <div>
                    <p class="font-semibold text-dark text-sm"><?= htmlspecialchars($r['espacio']) ?></p>
                    <p class="text-xs text-slate-500 mt-0.5">
                        <?= date('d \d\e F \d\e Y', strtotime($r['fecha_reserva'])) ?>
                        &nbsp;·&nbsp;
                        <?= substr($r['hora_inicio'], 0, 5) ?> – <?= substr($r['hora_fin'], 0, 5) ?>
                    </p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

</main>

</div></body></html>
