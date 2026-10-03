<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/LlamadoAtencionModel.php';

// Vista compartida por administrador y convivencia. El celador quedó fuera: no
// emite llamados ni los retira, así que tampoco tiene la pestaña en su menú.
Auth::requerir(['administrador', 'convivencia']);

// El celador entra a consultar y retirar, pero no puede emitir: se le oculta el
// botón y el modal. El bloqueo real está en LlamadoController::crear().
$puedeEmitir = in_array(Auth::rolActual(), ['administrador', 'ingeniero', 'convivencia'], true);

$model     = new LlamadoAtencionModel();
$titulares = $model->getTitulares();
$todos     = $model->getTodos(false);

$conteos   = $model->getConteoPorTitular();
$documentos = $model->getDocumentosPorLlamados(array_column($todos, 'id'));

$activos   = array_values(array_filter($todos, fn($l) => (int) $l['activo'] === 1));
$retirados = array_values(array_filter($todos, fn($l) => (int) $l['activo'] === 0));

// Torres disponibles para los filtros (del selector del modal y del listado)
$torres = array_values(array_unique(array_filter(array_column($titulares, 'torre'))));
sort($torres, SORT_NATURAL);

$pageTitle = 'Llamados de Atención – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-4 sm:p-6 min-h-screen">

    <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Llamados de Atención</h1>
            <p class="text-slate-500 text-sm mt-0.5">
                Quedan asociados al titular de forma indefinida hasta que se retiren.
            </p>
        </div>
        <?php if ($puedeEmitir): ?>
        <button onclick="document.getElementById('modalCrearLlamado').classList.remove('hidden')"
                class="bg-primary hover:bg-blue-500 text-white px-4 py-2.5 rounded-xl text-sm font-medium transition shadow-lg shadow-primary/30 flex items-center gap-2">
            <i class="fa-solid fa-triangle-exclamation"></i> Nuevo llamado
        </button>
        <?php endif; ?>
    </div>

    <?php include_once __DIR__ . '/../layouts/_alert.php'; ?>

    <!-- KPIs -->
    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 mb-6">
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4">
            <div class="w-9 h-9 rounded-xl bg-amber-50 flex items-center justify-center mb-2">
                <i class="fa-solid fa-triangle-exclamation text-amber-500 text-sm"></i>
            </div>
            <p class="text-2xl font-black text-dark leading-none"><?= count($activos) ?></p>
            <p class="text-xs text-slate-500 mt-1">Vigentes</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4">
            <div class="w-9 h-9 rounded-xl bg-green-50 flex items-center justify-center mb-2">
                <i class="fa-solid fa-circle-check text-green-500 text-sm"></i>
            </div>
            <p class="text-2xl font-black text-dark leading-none"><?= count($retirados) ?></p>
            <p class="text-xs text-slate-500 mt-1">Retirados</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4">
            <div class="w-9 h-9 rounded-xl bg-blue-50 flex items-center justify-center mb-2">
                <i class="fa-solid fa-user-group text-primary text-sm"></i>
            </div>
            <p class="text-2xl font-black text-dark leading-none">
                <?= count(array_unique(array_column($activos, 'usuario_id'))) ?>
            </p>
            <p class="text-xs text-slate-500 mt-1">Titulares con llamados</p>
        </div>
    </div>

    <!-- ── Vigentes ─────────────────────────────────────────────── -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden mb-5">
        <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-bold text-dark flex items-center gap-2">
                <i class="fa-solid fa-triangle-exclamation text-amber-500"></i> Llamados vigentes
            </h2>
            <?php if (!empty($activos)): ?>
            <div class="relative">
                <i class="fa-solid fa-magnifying-glass text-slate-300 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                <label for="buscarLlamado" class="sr-only">Buscar llamado</label>
                <input type="text" id="buscarLlamado" oninput="filtrarListado()" autocomplete="off"
                       placeholder="Buscar por titular, torre, apto o motivo…"
                       class="w-72 max-w-full pl-8 pr-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <?php endif; ?>
        </div>

        <?php if (empty($activos)): ?>
        <div class="p-12 text-center">
            <i class="fa-solid fa-circle-check text-slate-200 text-5xl mb-3"></i>
            <p class="text-slate-500">No hay llamados de atención vigentes.</p>
        </div>
        <?php else: ?>
        <div class="divide-y divide-slate-100">
            <div id="sinResultadosLlamados" class="hidden p-10 text-center text-slate-400 text-sm">
                <i class="fa-solid fa-magnifying-glass text-3xl mb-2 block text-slate-200"></i>
                Ningún llamado coincide con la búsqueda.
            </div>
            <?php foreach ($activos as $l): ?>
            <?php
            $busqueda = $l['titular_nombre'] . ' ' . $l['titular_apellido'] . ' '
                      . ($l['torre'] ?? '') . ' ' . ($l['apartamento'] ?? '') . ' '
                      . $l['motivo'] . ' ' . $l['descripcion'] . ' '
                      . $l['emisor_nombre'] . ' ' . $l['emisor_apellido'] . ' ' . $l['emisor_rol'];
            ?>
            <div class="llamado-row px-5 py-4 flex items-start gap-4"
                 data-busqueda="<?= htmlspecialchars($busqueda, ENT_QUOTES) ?>">
                <div class="w-10 h-10 rounded-xl bg-amber-100 flex items-center justify-center shrink-0 mt-0.5">
                    <i class="fa-solid fa-triangle-exclamation text-amber-500"></i>
                </div>

                <div class="flex-1 min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="font-semibold text-dark text-sm">
                            <?= htmlspecialchars($l['titular_nombre'] . ' ' . $l['titular_apellido']) ?>
                        </p>
                        <?php if ($l['torre'] && $l['apartamento']): ?>
                        <span class="text-xs bg-slate-100 text-slate-600 px-2 py-0.5 rounded-full">
                            <?= htmlspecialchars($l['torre'] . ' – ' . $l['apartamento']) ?>
                        </span>
                        <?php endif; ?>
                    </div>
                    <p class="text-sm font-medium text-amber-700 mt-1"><?= htmlspecialchars($l['motivo']) ?></p>
                    <p class="text-sm text-slate-600 mt-0.5 leading-relaxed whitespace-pre-line"><?= htmlspecialchars($l['descripcion']) ?></p>
                    <p class="text-[11px] text-slate-400 mt-2">
                        <?= date('d/m/Y H:i', strtotime($l['creado_en'])) ?>
                        · Emitido por <?= htmlspecialchars($l['emisor_nombre'] . ' ' . $l['emisor_apellido']) ?>
                        (<?= htmlspecialchars(ucfirst($l['emisor_rol'])) ?>)
                    </p>
                    <?php include_once __DIR__ . '/../layouts/_documentos_llamado.php'; habbit_vista_documentos_llamado($documentos[$l['id']] ?? []); ?>
                </div>

                <form method="POST" action="<?= BASE_URL ?>routes/llamados.php" class="shrink-0"
                      onsubmit="return confirm('¿Retirar este llamado de atención? Dejará de verlo el titular.')">
                    <?= Auth::campoCsrf() ?>
                    <input type="hidden" name="action" value="retirar">
                    <input type="hidden" name="id"     value="<?= $l['id'] ?>">
                    <button class="text-xs px-3 py-1.5 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 transition font-medium whitespace-nowrap">
                        <i class="fa-solid fa-xmark mr-1"></i>Retirar
                    </button>
                </form>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- ── Historial de retirados ───────────────────────────────── -->
    <?php if (!empty($retirados)): ?>
    <details class="bg-white rounded-2xl border border-slate-100 shadow-sm group">
        <summary class="px-5 py-3.5 flex items-center justify-between cursor-pointer list-none select-none">
            <div class="flex items-center gap-2 text-sm font-medium text-slate-600">
                <i class="fa-solid fa-clock-rotate-left text-slate-400"></i> Historial de llamados retirados
                <span class="text-xs font-normal text-slate-400">(<?= count($retirados) ?>)</span>
            </div>
            <i class="fa-solid fa-chevron-down text-slate-400 text-xs transition-transform group-open:rotate-180"></i>
        </summary>
        <div class="border-t border-slate-100 divide-y divide-slate-50">
            <?php foreach ($retirados as $l): ?>
            <div class="px-5 py-3.5">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="text-sm font-medium text-slate-600">
                        <?= htmlspecialchars($l['titular_nombre'] . ' ' . $l['titular_apellido']) ?>
                    </p>
                    <?php if ($l['torre'] && $l['apartamento']): ?>
                    <span class="text-xs bg-slate-100 text-slate-500 px-2 py-0.5 rounded-full">
                        <?= htmlspecialchars($l['torre'] . ' – ' . $l['apartamento']) ?>
                    </span>
                    <?php endif; ?>
                </div>
                <p class="text-sm text-slate-500 mt-0.5"><?= htmlspecialchars($l['motivo']) ?></p>
                <p class="text-[11px] text-slate-400 mt-1">
                    Emitido el <?= date('d/m/Y', strtotime($l['creado_en'])) ?>
                    · Retirado el <?= date('d/m/Y H:i', strtotime($l['retirado_en'])) ?>
                    <?php if ($l['retirador_nombre']): ?>
                    por <?= htmlspecialchars($l['retirador_nombre'] . ' ' . $l['retirador_apellido']) ?>
                    <?php endif; ?>
                </p>
                <?php include_once __DIR__ . '/../layouts/_documentos_llamado.php'; habbit_vista_documentos_llamado($documentos[$l['id']] ?? []); ?>
            </div>
            <?php endforeach; ?>
        </div>
    </details>
    <?php endif; ?>

</main>

<?php if ($puedeEmitir): ?>
<!-- Modal: Nuevo llamado -->
<div id="modalCrearLlamado" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">Nuevo llamado de atención</h3>
            <button onclick="document.getElementById('modalCrearLlamado').classList.add('hidden')"
                    class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>

        <?php if (empty($titulares)): ?>
        <p class="text-sm text-slate-500">No hay titulares activos registrados.</p>
        <?php else: ?>
        <form method="POST" action="<?= BASE_URL ?>routes/llamados.php" class="space-y-4"
              enctype="multipart/form-data"
              id="formLlamado" onsubmit="return revisarReincidencia(event)">
            <?= Auth::campoCsrf() ?>
            <input type="hidden" name="action" value="crear">

            <!-- Filtros para encontrar al titular -->
            <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 space-y-3">
                <p class="text-[11px] uppercase tracking-wide text-slate-400 font-semibold">Buscar titular</p>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label for="filtroTorre" class="sr-only">Filtrar por torre</label>
                        <select id="filtroTorre" onchange="filtrarTitulares()"
                                class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary/40">
                            <option value="">Todas las torres</option>
                            <?php foreach ($torres as $tr): ?>
                            <option value="<?= htmlspecialchars($tr) ?>"><?= htmlspecialchars($tr) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="filtroApto" class="sr-only">Filtrar por apartamento</label>
                        <input type="text" id="filtroApto" oninput="filtrarTitulares()" autocomplete="off"
                               placeholder="N.º de apto"
                               class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    </div>
                </div>
                <div>
                    <label for="filtroNombre" class="sr-only">Buscar por nombre</label>
                    <input type="text" id="filtroNombre" oninput="filtrarTitulares()" autocomplete="off"
                           placeholder="Nombre o apellido del titular…"
                           class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
            </div>

            <div>
                <div class="flex items-baseline justify-between mb-1.5">
                    <label for="llamadoTitular" class="block text-sm font-medium text-slate-700">Titular *</label>
                    <span id="contadorTitulares" class="text-xs text-slate-400"></span>
                </div>
                <select id="llamadoTitular" name="usuario_id" required size="6"
                        onchange="alSeleccionarTitular()"
                        class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40 bg-white">
                </select>
            </div>

            <!-- Aviso en vivo: el titular seleccionado ya tiene llamados -->
            <div id="avisoTitularLlamados"
                 class="hidden flex items-start gap-2 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2.5">
                <i class="fa-solid fa-circle-exclamation text-amber-500 mt-0.5"></i>
                <p class="text-xs text-amber-800 leading-relaxed" id="avisoTitularTexto"></p>
            </div>

            <div>
                <label for="llamadoMotivo" class="block text-sm font-medium text-slate-700 mb-1.5">Motivo *</label>
                <input type="text" id="llamadoMotivo" name="motivo" required maxlength="150"
                       placeholder="Ej: Ruido en horario nocturno"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>

            <div>
                <label for="llamadoDesc" class="block text-sm font-medium text-slate-700 mb-1.5">Descripción *</label>
                <textarea id="llamadoDesc" name="descripcion" required rows="4" maxlength="1000"
                          placeholder="Describe la situación: fecha, lugar, detalles relevantes…"
                          class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40 resize-none"></textarea>
            </div>

            <div>
                <label for="llamadoDocs" class="block text-sm font-medium text-slate-700 mb-1.5">
                    Documentos adjuntos <span class="font-normal text-slate-400">(opcional)</span>
                </label>
                <input type="file" id="llamadoDocs" name="documentos[]" multiple
                       accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
                       class="block w-full text-sm text-slate-500 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-primary/10 file:text-primary file:font-medium hover:file:bg-primary/20 file:cursor-pointer">
                <p class="text-[11px] text-slate-400 mt-1">PDF, Word, JPG o PNG · hasta 5 archivos de 10 MB. El titular podrá descargarlos.</p>
            </div>

            <p class="text-xs text-slate-400">
                El titular recibirá un correo y verá el llamado en su panel de inicio hasta que sea retirado.
            </p>

            <div class="flex gap-3 pt-1">
                <button type="button" onclick="document.getElementById('modalCrearLlamado').classList.add('hidden')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50">Cancelar</button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition">Emitir</button>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($puedeEmitir): ?>
<!-- Modal: el titular ya tiene llamados de atencion -->
<div id="modalReincidencia" class="fixed inset-0 bg-black/60 z-[60] hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm p-6 text-center">
        <div class="w-14 h-14 rounded-2xl bg-amber-100 flex items-center justify-center mx-auto mb-4">
            <i class="fa-solid fa-triangle-exclamation text-amber-500 text-2xl"></i>
        </div>

        <h3 class="font-bold text-dark text-lg">Este titular ya tiene llamados de atenci&oacute;n</h3>

        <p class="text-sm text-slate-600 mt-2 leading-relaxed" id="reincidenciaTexto"></p>

        <div class="bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 mt-4">
            <p class="text-3xl font-black text-amber-600 leading-none" id="reincidenciaNumero">0</p>
            <p class="text-xs text-amber-700 mt-1" id="reincidenciaDetalle"></p>
        </div>

        <p class="text-xs text-slate-400 mt-4">
            Revisa el historial antes de continuar. El nuevo llamado se sumar&aacute; a los que ya tiene.
        </p>

        <div class="flex gap-3 mt-5">
            <button type="button" onclick="cerrarReincidencia()"
                    class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50">
                Cancelar
            </button>
            <button type="button" onclick="continuarReincidencia()"
                    class="flex-1 py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition">
                Ok, continuar
            </button>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
<?php if ($puedeEmitir): ?>
const TITULARES = <?= json_encode(array_map(fn($t) => [
    'id'     => (int) $t['id'],
    'nombre' => $t['nombre'] . ' ' . $t['apellido'],
    'torre'  => $t['torre'] ?? '',
    'apto'   => $t['apartamento'] ?? '',
    // Llamados que ya acumula este titular (para el aviso de reincidencia)
    'activos' => $conteos[(int) $t['id']]['activos'] ?? 0,
    'total'   => $conteos[(int) $t['id']]['total']   ?? 0,
], $titulares), JSON_UNESCAPED_UNICODE) ?>;

// Quita tildes para que "Sofia" encuentre a "Sofía"
<?php endif; ?>

const DIACRITICOS = new RegExp("[\u0300-\u036f]", "g");
function normalizar(txt) {
    return (txt || "").toString().toLowerCase().normalize("NFD").replace(DIACRITICOS, "");
}

<?php if ($puedeEmitir): ?>
function filtrarTitulares() {
    const torre  = document.getElementById('filtroTorre')?.value || '';
    const apto   = normalizar(document.getElementById('filtroApto')?.value).trim();
    const nombre = normalizar(document.getElementById('filtroNombre')?.value).trim();
    const select = document.getElementById('llamadoTitular');
    if (!select) return;

    const seleccionado = select.value;
    const filtrados = TITULARES.filter(t =>
        (torre  === '' || t.torre === torre) &&
        (apto   === '' || normalizar(t.apto).includes(apto)) &&
        (nombre === '' || normalizar(t.nombre).includes(nombre))
    );

    select.innerHTML = '';
    if (filtrados.length === 0) {
        const opt = document.createElement('option');
        opt.value = '';
        opt.textContent = 'Ningún titular coincide con los filtros';
        opt.disabled = true;
        select.appendChild(opt);
    } else {
        filtrados.forEach(t => {
            const opt = document.createElement('option');
            opt.value = t.id;
            const ubicacion = t.torre && t.apto ? ` — ${t.torre} ${t.apto}` : '';
            const marca     = t.activos > 0 ? `  ⚠ ${t.activos} llamado${t.activos === 1 ? '' : 's'}` : '';
            opt.textContent = t.nombre + ubicacion + marca;
            if (String(t.id) === seleccionado) opt.selected = true;
            select.appendChild(opt);
        });
    }

    setTxt('contadorTitulares', `${filtrados.length} de ${TITULARES.length}`);
    alSeleccionarTitular();
}

// ── Aviso de reincidencia ─────────────────────────────────────
// Se marca al aceptar el modal; cambiar de titular obliga a confirmar de nuevo
let reincidenciaConfirmada = false;

function titularSeleccionado() {
    const select = document.getElementById('llamadoTitular');
    if (!select || !select.value) return null;
    return TITULARES.find(t => String(t.id) === select.value) || null;
}

function plural(n, singular, pluralTxt) {
    return n === 1 ? singular : pluralTxt;
}

function alSeleccionarTitular() {
    reincidenciaConfirmada = false;
    const aviso = document.getElementById('avisoTitularLlamados');
    if (!aviso) return;

    const t = titularSeleccionado();
    if (!t || t.activos === 0) {
        aviso.classList.add('hidden');
        return;
    }
    aviso.classList.remove('hidden');
    setTxt('avisoTitularTexto',
        `${t.nombre} ya tiene ${t.activos} ${plural(t.activos, 'llamado', 'llamados')} de atención ` +
        `${plural(t.activos, 'vigente', 'vigentes')}.`);
}

// Intercepta el envío: si el titular ya tiene llamados, muestra el aviso antes de emitir
function revisarReincidencia(e) {
    const t = titularSeleccionado();
    if (reincidenciaConfirmada || !t || t.activos === 0) return true;

    e.preventDefault();

    const ubicacion = t.torre && t.apto ? ` (${t.torre} – ${t.apto})` : '';
    const retirados = Math.max(0, t.total - t.activos);

    setTxt('reincidenciaTexto',
        `${t.nombre}${ubicacion} ya cuenta con llamados de atención registrados en su historial.`);
    setTxt('reincidenciaNumero', t.activos);
    setTxt('reincidenciaDetalle',
        `${plural(t.activos, 'llamado', 'llamados')} de atención ${plural(t.activos, 'vigente', 'vigentes')}` +
        (retirados > 0 ? ` · ${retirados} ${plural(retirados, 'retirado', 'retirados')} en el historial` : ''));

    document.getElementById('modalReincidencia').classList.remove('hidden');
    return false;
}

function cerrarReincidencia() {
    document.getElementById('modalReincidencia').classList.add('hidden');
}

function continuarReincidencia() {
    reincidenciaConfirmada = true;
    cerrarReincidencia();
    const form = document.getElementById('formLlamado');
    if (!form) return;
    // requestSubmit conserva la validación nativa de los campos requeridos
    if (form.requestSubmit) { form.requestSubmit(); } else { form.submit(); }
}

// Filtro del listado de llamados vigentes
<?php endif; ?>

function filtrarListado() {
    const q = normalizar(document.getElementById('buscarLlamado')?.value).trim();
    let visibles = 0;
    document.querySelectorAll('.llamado-row').forEach(row => {
        const coincide = q === '' || normalizar(row.dataset.busqueda).includes(q);
        row.classList.toggle('hidden', !coincide);
        if (coincide) visibles++;
    });
    const vacio = document.getElementById('sinResultadosLlamados');
    if (vacio) vacio.classList.toggle('hidden', visibles > 0);
}

<?php if ($puedeEmitir): ?>
document.addEventListener('DOMContentLoaded', filtrarTitulares);
<?php endif; ?>

</script>

</div></body></html>
