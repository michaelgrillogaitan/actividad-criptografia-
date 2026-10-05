// ─── Utilidades globales Kabash ────────────────────────────────────────────

function toggleModal(id) {
    document.getElementById(id)?.classList.toggle('hidden');
}

function setVal(id, val) {
    const el = document.getElementById(id);
    if (el) el.value = val;
}

function setTxt(id, text) {
    const el = document.getElementById(id);
    if (el) el.textContent = text;
}

function escHtml(str) {
    return String(str ?? '')
        .replaceAll('&',  '&amp;')
        .replaceAll('<',  '&lt;')
        .replaceAll('>',  '&gt;')
        .replaceAll('"',  '&quot;');
}

// Alias corto usado en algunos módulos
const esc = escHtml;

// Bloque «Residentes del hogar» del detalle de un apartamento (administrador/apartamentos.php
// y administrador/dashboard.php). Devuelve el HTML: la lista, o el aviso si no hay ninguno.
function htmlResidentesHogar(residentes, hayTitular) {
    if (residentes.length === 0) {
        return hayTitular
            ? `<div class="bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 flex items-start gap-3">
                   <i class="fa-solid fa-triangle-exclamation text-amber-500 mt-0.5"></i>
                   <div>
                       <p class="text-sm font-semibold text-amber-700">Sin residentes registrados</p>
                       <p class="text-xs text-amber-600 mt-0.5">El titular aún no ha registrado ningún habitante del hogar.</p>
                   </div>
               </div>`
            : `<p class="text-sm text-slate-400 italic bg-slate-50 rounded-xl px-4 py-3">Sin titular asignado.</p>`;
    }
    const filas = residentes.map(r => `
        <div class="flex items-center gap-3 py-2.5 border-b border-slate-50 last:border-0">
            <div class="w-8 h-8 rounded-full bg-primary/10 flex items-center justify-center text-primary text-xs font-bold flex-shrink-0">
                ${(r.nombre[0] + r.apellido[0]).toUpperCase()}
            </div>
            <div class="min-w-0 flex-1">
                <p class="text-sm font-medium text-dark">${escHtml(r.nombre + ' ' + r.apellido)}</p>
                <p class="text-xs text-slate-400">
                    <i class="fa-solid fa-id-card mr-1"></i>${escHtml(r.documento_identidad)}
                    ${r.telefono ? `<span class="ml-2"><i class="fa-solid fa-phone mr-1"></i>${escHtml(r.telefono)}</span>` : ''}
                </p>
            </div>
        </div>`).join('');
    return `<div class="bg-slate-50 rounded-xl px-4 divide-y divide-slate-100">${filas}</div>`;
}

// Pide al servidor el detalle de UN apartamento (routes/apartamentos.php). Las páginas ya no
// traen el detalle de todos: con un conjunto grande eran megas de datos que casi nunca se
// miraban. Devuelve el objeto, o null si falló (y avisa).
async function cargarDetalleApto(id) {
    try {
        const r = await fetch(window.HABBIT_BASE + 'routes/apartamentos.php?action=detalle&id=' + encodeURIComponent(id),
                              { credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return await r.json();
    } catch (e) {
        alert('No se pudo cargar la información del apartamento. Revisa tu conexión e intenta de nuevo.');
        return null;
    }
}

// Bloque «Titular» del detalle de un apartamento (mismas dos vistas que htmlResidentesHogar).
// titular: { nombre, email, telefono, documento, tipo_vehiculo, placa, dia_cobro } o null.
// El correo y el día de cobro solo se pintan si vienen (el inicio del admin trae el día).
function htmlTitularApto(titular) {
    if (!titular) {
        return `<p class="text-sm text-slate-400 italic bg-slate-50 rounded-xl px-4 py-3">Sin titular asignado</p>`;
    }
    const t        = titular;
    const initials = t.nombre.split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase();
    return `
        <div class="bg-slate-50 rounded-xl p-4">
            <div class="flex items-center gap-3 mb-2">
                <div class="w-10 h-10 rounded-full bg-primary/20 flex items-center justify-center text-primary font-bold text-sm flex-shrink-0">
                    ${initials}
                </div>
                <div class="min-w-0">
                    <p class="font-semibold text-dark text-sm">${escHtml(t.nombre)}</p>
                    ${t.email ? `<p class="text-xs text-slate-500 truncate">${escHtml(t.email)}</p>` : ''}
                    <div class="flex flex-wrap gap-x-3 mt-0.5">
                        ${t.telefono ? `<span class="text-xs text-slate-400"><i class="fa-solid fa-phone mr-1"></i>${escHtml(t.telefono)}</span>` : ''}
                        ${t.documento ? `<span class="text-xs text-slate-400"><i class="fa-solid fa-id-card mr-1"></i>${escHtml(t.documento)}</span>` : ''}
                    </div>
                </div>
            </div>
            ${htmlVehiculosTitular(t)}
        </div>`;
}

// Vehículos de un titular: cuántos tiene en total y la placa de cada uno, con su ícono de
// carro o moto. t.vehiculos = [{tipo, placa}] sale de vehiculos_usuario; si viene vacío se
// usa la placa única de antes (t.placa), para los titulares que aún no tienen esa lista.
function htmlVehiculosTitular(t) {
    const icono = { carro: 'fa-car text-blue-500', moto: 'fa-motorcycle text-indigo-500' };
    let lista = (t.vehiculos ?? []).filter(v => v.placa);
    if (!lista.length && t.placa) {
        lista = [{ tipo: t.tipo_vehiculo === 'moto' ? 'moto' : 'carro', placa: t.placa }];
    }
    const dia = t.dia_cobro
        ? `<span class="ml-auto bg-primary/10 text-primary text-[10px] font-semibold px-2 py-0.5 rounded-full">Día ${escHtml(t.dia_cobro)}</span>`
        : '';
    const tieneVehiculo = t.tipo_vehiculo && t.tipo_vehiculo !== 'ninguno';

    if (!lista.length) {
        return `
            <div class="flex items-center gap-1 border-t border-slate-200 pt-2 mt-1 flex-wrap">
                <span class="text-[10px] text-slate-400 font-medium uppercase tracking-wide">Vehículos:</span>
                <span class="text-[10px] text-slate-400 ml-1">${tieneVehiculo ? 'Declaró vehículo' : 'Sin vehículo'}</span>
                ${dia}
            </div>
            ${tieneVehiculo ? `
            <div class="mt-2 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2 flex items-center gap-2">
                <i class="fa-solid fa-triangle-exclamation text-amber-500 text-xs"></i>
                <p class="text-xs text-amber-700 font-medium">Sin placa registrada</p>
            </div>` : ''}`;
    }
    const nCarros = lista.filter(v => v.tipo === 'carro').length;
    const nMotos  = lista.filter(v => v.tipo === 'moto').length;
    const resumen = [nCarros ? `${nCarros} ${nCarros === 1 ? 'carro' : 'carros'}` : '', nMotos ? `${nMotos} ${nMotos === 1 ? 'moto' : 'motos'}` : '']
        .filter(Boolean).join(' y ');
    const placas = lista.map(v => `
                <span class="bg-white border border-slate-200 text-slate-700 text-[11px] font-mono font-semibold px-2 py-0.5 rounded-full inline-flex items-center gap-1.5">
                    <i class="fa-solid ${icono[v.tipo] ?? 'fa-car text-slate-400'} text-[10px]"></i>${escHtml(v.placa)}
                </span>`).join('');
    return `
            <div class="border-t border-slate-200 pt-2 mt-1">
                <div class="flex items-center gap-1 flex-wrap">
                    <span class="text-[10px] text-slate-400 font-medium uppercase tracking-wide">Vehículos:</span>
                    <span class="text-xs font-semibold text-dark ml-1">${lista.length} en total</span>
                    <span class="text-[10px] text-slate-400">(${resumen})</span>
                    ${dia}
                </div>
                <div class="flex flex-wrap gap-1.5 mt-1.5">${placas}
                </div>
            </div>`;
}

// Bloque «Vehículo y parqueadero» del mismo detalle: los puestos asignados ([{zona, numero, tipo}]).
function htmlParqueaderoApto(puestos, hayTitular) {
    if (puestos && puestos.length > 0) {
        const icono = { carro: 'fa-car', moto: 'fa-motorcycle' };
        const color = { carro: 'bg-blue-50 text-blue-600', moto: 'bg-indigo-50 text-indigo-600' };
        const chips = puestos.map(s => `
            <span class="${color[s.tipo] ?? 'bg-slate-100 text-slate-600'} text-xs font-semibold px-3 py-1.5 rounded-full inline-flex items-center gap-1.5">
                <i class="fa-solid ${icono[s.tipo] ?? 'fa-square-parking'}"></i>
                ${escHtml(s.zona)} #${escHtml(s.numero)}
            </span>`).join('');
        return `<div class="flex flex-wrap gap-2">${chips}</div>`;
    }
    return hayTitular
        ? `<span class="text-xs text-slate-400 italic bg-slate-50 rounded-lg px-3 py-2 inline-block">Sin parqueadero asignado</span>`
        : `<span class="text-xs text-slate-300 italic">—</span>`;
}

// Tabla «Facturas recientes» del detalle de un apartamento (mismas dos vistas que
// htmlResidentesHogar). Devuelve el HTML: la tabla, o el aviso si no hay ninguna.
function htmlFacturasRecientes(facturas) {
    if (facturas.length === 0) {
        return `<p class="text-sm text-slate-400 italic bg-slate-50 rounded-xl px-4 py-3">Sin facturas registradas</p>`;
    }
    const colores = { pagado: 'bg-green-100 text-green-700', pendiente: 'bg-yellow-100 text-yellow-700', mora: 'bg-red-100 text-red-700' };
    const filas = facturas.map(f => {
        const badge   = colores[f.estado] ?? 'bg-slate-100 text-slate-600';
        const periodo = new Date(f.periodo + 'T12:00:00').toLocaleDateString('es-CO', { month: 'short', year: 'numeric' });
        const mora    = Number.parseFloat(f.mora_acumulada || 0);
        return `
            <tr class="border-b border-slate-50 last:border-0">
                <td class="py-2.5 pr-3 pl-4 text-xs text-slate-600 max-w-[140px] truncate">${escHtml(f.concepto)}</td>
                <td class="py-2.5 pr-3 text-xs text-slate-500 whitespace-nowrap">${periodo}</td>
                <td class="py-2.5 pr-3 text-xs font-semibold text-dark whitespace-nowrap text-right">${fmt(f.total)}</td>
                <td class="py-2.5 pr-3 text-xs text-right ${mora > 0 ? 'text-red-500 font-medium' : 'text-slate-300'} whitespace-nowrap">${mora > 0 ? fmt(mora) : '—'}</td>
                <td class="py-2.5 text-right">
                    <span class="${badge} text-[10px] font-semibold px-2 py-0.5 rounded-full capitalize whitespace-nowrap">${f.estado}</span>
                </td>
            </tr>`;
    }).join('');
    return `
        <div class="bg-slate-50 rounded-xl overflow-hidden">
            <table class="w-full text-left">
                <thead>
                    <tr class="text-[10px] uppercase tracking-wide text-slate-400 border-b border-slate-200">
                        <th class="px-4 pt-2.5 pb-1.5 font-medium">Concepto</th>
                        <th class="pt-2.5 pb-1.5 pr-3 font-medium">Período</th>
                        <th class="pt-2.5 pb-1.5 pr-3 font-medium text-right">Total</th>
                        <th class="pt-2.5 pb-1.5 pr-3 font-medium text-right">Mora</th>
                        <th class="pt-2.5 pb-1.5 font-medium text-right pr-4">Estado</th>
                    </tr>
                </thead>
                <tbody class="px-4">${filas}</tbody>
            </table>
            <div class="px-4 pb-2.5"></div>
        </div>`;
}

// Buscador con lista desplegable de resultados (administrador/apartamentos.php y
// administrador/parqueaderos.php). Cada vista pone lo suyo:
//   buscar(q) → arreglo de resultados para el texto q (ya en minúsculas); se muestran 12.
//   fila(r)   → { alAbrir: 'código del onclick', fondo: 'clase del recuadro del ícono',
//                 icono: 'clases del <i>', cuerpo: 'HTML de las dos líneas de texto' }
// Este archivo se carga con defer: llamarla dentro de DOMContentLoaded, no al vuelo.
function buscadorDesplegable(idInput, idCaja, buscar, fila) {
    const inp = document.getElementById(idInput);
    const box = document.getElementById(idCaja);
    if (!inp || !box) return;

    inp.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        if (!q) { box.innerHTML = ''; box.classList.add('hidden'); return; }

        const hits = buscar(q).slice(0, 12);
        box.innerHTML = !hits.length
            ? '<p class="text-sm text-slate-400 text-center py-5">Sin resultados</p>'
            : hits.map(r => {
                const f = fila(r);
                return `
                <button onclick="${f.alAbrir}; document.getElementById('${idCaja}').classList.add('hidden')"
                        class="w-full text-left flex items-center gap-3 px-4 py-3 hover:bg-slate-50 border-b border-slate-50 last:border-0 transition">
                    <div class="w-8 h-8 rounded-lg ${f.fondo} flex items-center justify-center flex-shrink-0">
                        <i class="fa-solid ${f.icono} text-xs"></i>
                    </div>
                    <div class="min-w-0 flex-1">${f.cuerpo}</div>
                </button>`;
            }).join('');
        box.classList.remove('hidden');
    });

    document.addEventListener('click', e => {
        if (!inp.contains(e.target) && !box.contains(e.target)) box.classList.add('hidden');
    });
}

function fmt(n) {
    return '$' + Number.parseFloat(n || 0).toLocaleString('es-CO', { maximumFractionDigits: 0 });
}

// ─── Paginación de tablas de tickets ──────────────────────────────────────
// allRows y curPage son seteados por cada vista antes de llamar renderPage(1)
let allRows = [];
let curPage = 1;

function getPerPage() {
    return Number.parseInt(document.getElementById('perPageSelect')?.value ?? '10', 10);
}

function renderPage(page) {
    const pp    = getPerPage();
    const total = allRows.length;
    const pages = Math.max(1, Math.ceil(total / pp));
    curPage = Math.max(1, Math.min(page, pages));

    const start = (curPage - 1) * pp;
    const end   = Math.min(start + pp, total);

    allRows.forEach((r, i) => { r.style.display = i >= start && i < end ? '' : 'none'; });

    const showingCount = document.getElementById('showingCount');
    const pageInfo     = document.getElementById('pageInfo');
    if (showingCount) showingCount.textContent = end - start;
    if (pageInfo)     pageInfo.textContent     = `${start + 1}–${end}`;

    buildNav(curPage, pages);
}

function buildNav(cur, total) {
    const nav = document.getElementById('paginationNav');
    if (!nav) return;
    nav.innerHTML = '';

    const mkBtn = (label, target) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.innerHTML = label;
        const isActive = target === cur;
        const disabled = target === null;
        b.className = [
            'min-w-[32px] h-8 rounded-lg text-xs font-medium px-2 transition',
            isActive  ? 'bg-primary text-white shadow-sm' :
            disabled  ? 'text-slate-300 cursor-not-allowed' :
                        'border border-slate-200 text-slate-600 hover:bg-slate-50'
        ].join(' ');
        if (!disabled && !isActive) b.onclick = () => renderPage(target);
        return b;
    };

    nav.appendChild(mkBtn('‹', cur > 1 ? cur - 1 : null));

    let pages = [];
    if (total <= 7) {
        for (let i = 1; i <= total; i++) pages.push(i);
    } else {
        pages = [1, 2, 3];
        if (cur > 4) pages.push('…');
        if (cur > 3 && cur < total - 2) pages.push(cur);
        if (cur < total - 3) pages.push('…');
        pages.push(total);
    }
    pages.forEach(p => {
        if (typeof p !== 'number') {
            const s = document.createElement('span');
            s.textContent = '...';
            s.className = 'text-slate-400 text-xs px-1';
            nav.appendChild(s);
        } else {
            nav.appendChild(mkBtn(p, p));
        }
    });

    nav.appendChild(mkBtn('›', cur < total ? cur + 1 : null));
}

// ─── Cierra modales al pulsar el backdrop (elementos con clase .modal-backdrop)
document.addEventListener('click', function (e) {
    if (e.target.classList.contains('modal-backdrop')) {
        toggleModal(e.target.id);
    }
});
