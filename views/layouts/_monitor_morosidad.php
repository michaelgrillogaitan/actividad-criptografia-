<?php
// Modal «Monitor de morosidad», compartido por los dashboards de administrador y contador.
// Espera $morosidad (FacturaModel::getMonitorMorosidad()). $linkFacturasMorosidad es opcional:
// solo el admin lo pasa, porque administrador/facturas.php le da 403 al contador.
// Se abre con toggleModal('modalMorosidad') de assets/js/common.js.
//
// Las filas NO se pintan en PHP: con un conjunto de 1000 apartamentos eran 1000 filas de HTML
// (1,9 MB) dentro de una ventana que casi nunca se abre. Los datos van en un arreglo compacto
// y el JS de abajo pinta 25 por página, con buscador. Cada residente es
// [nombre, unidad, relación, facturas en mora, pendientes, deuda, estado].
$morosidadJs = array_map(fn ($r) => [
    trim($r['nombre'] . ' ' . $r['apellido']),
    $r['torre'] ? $r['torre'] . ' – Apto ' . $r['apartamento'] : '',
    (string) ($r['tipo_relacion'] ?? ''),
    (int) $r['facturas_mora'],
    (int) $r['facturas_pendiente'],
    (float) $r['total_deuda'],
    (string) $r['estado_peor'],
], $morosidad);
?>
<!-- Modal Monitor de morosidad -->
<div id="modalMorosidad" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-5xl p-6 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">
                <i class="fa-solid fa-chart-line text-danger mr-2"></i>Monitor de morosidad
                <span class="ml-2 bg-danger/10 text-danger text-sm font-bold px-2.5 py-1 rounded-full"><?= count($morosidad) ?></span>
            </h3>
            <div class="flex items-center gap-3">
                <?php if (!empty($linkFacturasMorosidad)): ?>
                <a href="<?= htmlspecialchars($linkFacturasMorosidad) ?>" class="text-primary text-sm hover:underline">Ver todas las facturas →</a>
                <?php endif; ?>
                <button onclick="toggleModal('modalMorosidad')" class="text-slate-400 hover:text-slate-600">
                    <i class="fa-solid fa-xmark text-xl"></i>
                </button>
            </div>
        </div>

        <?php if (empty($morosidad)): ?>
        <div class="text-center py-10 text-slate-400">
            <i class="fa-solid fa-circle-check text-success text-3xl mb-2 block"></i>
            <p class="text-sm">No hay residentes registrados aún.</p>
        </div>
        <?php else: ?>
        <div class="flex flex-wrap items-center gap-3 mb-4">
            <label for="morosidadBuscar" class="sr-only">Buscar residente o unidad</label>
            <input type="search" id="morosidadBuscar" placeholder="Buscar por residente o unidad…"
                   class="flex-1 min-w-[12rem] px-4 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            <p id="morosidadConteo" class="text-xs text-slate-400"></p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-slate-400 border-b border-slate-100 text-xs uppercase tracking-wide">
                        <th class="pb-3 font-medium">Residente</th>
                        <th class="pb-3 font-medium">Unidad</th>
                        <th class="pb-3 font-medium">Tipo</th>
                        <th class="pb-3 font-medium text-center">Mora</th>
                        <th class="pb-3 font-medium text-center">Pendiente</th>
                        <th class="pb-3 font-medium text-right">Deuda total</th>
                        <th class="pb-3 font-medium text-center">Estado</th>
                    </tr>
                </thead>
                <tbody id="morosidadFilas" class="divide-y divide-slate-50"></tbody>
            </table>
        </div>
        <div class="flex items-center justify-between gap-3 mt-4">
            <button type="button" id="morosidadAnterior"
                    class="px-3 py-1.5 rounded-lg border border-slate-200 text-slate-600 text-xs font-medium hover:bg-slate-50 transition disabled:opacity-40 disabled:cursor-not-allowed">
                <i class="fa-solid fa-chevron-left mr-1"></i>Anterior
            </button>
            <p id="morosidadPagina" class="text-xs text-slate-500"></p>
            <button type="button" id="morosidadSiguiente"
                    class="px-3 py-1.5 rounded-lg border border-slate-200 text-slate-600 text-xs font-medium hover:bg-slate-50 transition disabled:opacity-40 disabled:cursor-not-allowed">
                Siguiente<i class="fa-solid fa-chevron-right ml-1"></i>
            </button>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($morosidad)): ?>
<script>
(function () {
    const DATOS      = <?= json_encode($morosidadJs, JSON_UNESCAPED_UNICODE) ?>;
    const POR_PAGINA = 25;
    const ESTADOS    = {
        mora:      ['bg-red-100 text-red-700',       'En mora'],
        pendiente: ['bg-yellow-100 text-yellow-700', 'Pendiente'],
        pagado:    ['bg-green-100 text-green-700',   'Al día'],
    };
    const sinTildes = t => t.toLowerCase().normalize('NFD').replaceAll(new RegExp('[\\u0300-\\u036f]', 'g'), '');
    let filtrados = DATOS, pagina = 1;

    function fila([nombre, unidad, relacion, mora, pendiente, deuda, estado]) {
        const [clase, etiqueta] = ESTADOS[estado] ?? ['bg-slate-100 text-slate-500', 'Sin facturas'];
        const nada = '<span class="text-slate-300 text-xs">—</span>';
        return `
            <tr class="hover:bg-slate-50 transition">
                <td class="py-3">
                    <div class="flex items-center gap-2">
                        <div class="w-7 h-7 rounded-full bg-primary/10 flex items-center justify-center text-primary text-xs font-bold flex-shrink-0">${escHtml(nombre.charAt(0).toUpperCase())}</div>
                        <span class="font-medium text-dark">${escHtml(nombre)}</span>
                    </div>
                </td>
                <td class="py-3 text-slate-500 text-xs">${unidad ? escHtml(unidad) : '<span class="italic text-slate-300">Sin asignar</span>'}</td>
                <td class="py-3">${relacion
                    ? `<span class="${relacion === 'propietario' ? 'bg-indigo-100 text-indigo-700' : 'bg-cyan-100 text-cyan-700'} text-xs font-medium px-2 py-0.5 rounded-full capitalize">${escHtml(relacion)}</span>`
                    : nada}</td>
                <td class="py-3 text-center">${mora > 0 ? `<span class="bg-red-100 text-red-700 text-xs font-bold px-2 py-0.5 rounded-full">${mora}</span>` : nada}</td>
                <td class="py-3 text-center">${pendiente > 0 ? `<span class="bg-yellow-100 text-yellow-700 text-xs font-bold px-2 py-0.5 rounded-full">${pendiente}</span>` : nada}</td>
                <td class="py-3 text-right font-bold ${deuda > 0 ? 'text-red-600' : 'text-slate-300'}">${deuda > 0 ? '$' + Math.round(deuda).toLocaleString('es-CO') : '—'}</td>
                <td class="py-3 text-center"><span class="${clase} text-xs font-medium px-2.5 py-1 rounded-full">${etiqueta}</span></td>
            </tr>`;
    }

    function pintar() {
        const paginas = Math.max(1, Math.ceil(filtrados.length / POR_PAGINA));
        pagina = Math.min(Math.max(1, pagina), paginas);
        const desde = (pagina - 1) * POR_PAGINA;
        document.getElementById('morosidadFilas').innerHTML = filtrados.length
            ? filtrados.slice(desde, desde + POR_PAGINA).map(fila).join('')
            : '<tr><td colspan="7" class="py-8 text-center text-slate-400 text-sm">Ningún residente coincide con la búsqueda.</td></tr>';
        document.getElementById('morosidadPagina').textContent  = `Página ${pagina} de ${paginas}`;
        document.getElementById('morosidadConteo').textContent  = filtrados.length === DATOS.length
            ? `${DATOS.length} residentes`
            : `${filtrados.length} de ${DATOS.length} residentes`;
        document.getElementById('morosidadAnterior').disabled  = pagina <= 1;
        document.getElementById('morosidadSiguiente').disabled = pagina >= paginas;
    }

    // common.js (escHtml) se carga con defer: se pinta cuando el documento ya está listo.
    document.addEventListener('DOMContentLoaded', () => {
        document.getElementById('morosidadBuscar').addEventListener('input', e => {
            const q = sinTildes(e.target.value.trim());
            filtrados = q ? DATOS.filter(r => sinTildes(r[0] + ' ' + r[1]).includes(q)) : DATOS;
            pagina = 1;
            pintar();
        });
        document.getElementById('morosidadAnterior').addEventListener('click', () => { pagina--; pintar(); });
        document.getElementById('morosidadSiguiente').addEventListener('click', () => { pagina++; pintar(); });
        pintar();
    });
})();
</script>
<?php endif; ?>
