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

// ─── Select con búsqueda ──────────────────────────────────────────────────
// Convierte un <select data-buscador> en un campo de texto con lista desplegable: se
// escribe y las opciones se filtran sin distinguir mayúsculas ni tildes. El <select>
// original queda oculto pero sigue enviando el valor al formulario, así que sin JS el
// filtro funciona igual. Se inicializa sola al cargar la página (este archivo va con
// defer). La usan los filtros de categoría de las solicitudes.
const _buscadoresSelect = [];

function _buscadorSinTildes(texto) {
    return String(texto ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}

function habbitBuscadorSelect(select) {
    if (!select || select.dataset.buscadorListo === '1') return;
    select.dataset.buscadorListo = '1';

    if (!select.id) select.id = 'buscadorSelect' + (_buscadoresSelect.length + 1);

    // La etiqueta visible pasa a apuntar al campo de búsqueda; el select queda oculto.
    // El ancho y el estilo del campo se pueden ajustar por vista con
    // data-buscador-envoltura y data-buscador-input (p. ej. el formulario de crear
    // solicitud, donde el campo va a todo el ancho con el padding del resto del form).
    const etiqueta = select.labels && select.labels[0];
    const textoEtiqueta = etiqueta ? etiqueta.textContent.trim() : '';

    const envoltura = document.createElement('div');
    envoltura.className = select.dataset.buscadorEnvoltura || 'relative w-full sm:w-64 max-w-full';

    const icono = document.createElement('i');
    icono.className = 'fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none';
    icono.setAttribute('aria-hidden', 'true');

    const flecha = document.createElement('i');
    flecha.className = 'fa-solid fa-chevron-down absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 text-[10px] pointer-events-none';
    flecha.setAttribute('aria-hidden', 'true');

    const input = document.createElement('input');
    input.type = 'text';
    input.id = select.id + 'Buscador';
    input.className = select.dataset.buscadorInput || 'w-full pl-9 pr-8 py-2 bg-white border border-slate-200 rounded-xl text-sm text-slate-700 truncate placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-primary/40';
    input.placeholder = select.dataset.buscadorPlaceholder || 'Buscar...';
    input.autocomplete = 'off';
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-haspopup', 'listbox');
    input.setAttribute('aria-controls', select.id + 'Opciones');
    input.setAttribute('aria-autocomplete', 'list');
    if (textoEtiqueta) input.setAttribute('aria-label', textoEtiqueta);

    // Un <select required> oculto no puede recibir el mensaje del navegador (intentaría
    // enfocar un elemento invisible y el envío se bloquearía sin aviso). La validación
    // pasa al campo visible; el select, que NO queda disabled, sigue enviando el valor.
    const requerido = select.required;
    if (requerido) {
        select.required = false;
        input.required = true;
    }

    const lista = document.createElement('div');
    lista.id = select.id + 'Opciones';
    lista.className = 'hidden absolute left-0 right-0 mt-1 bg-white border border-slate-100 rounded-xl shadow-lg max-h-60 overflow-y-auto z-30 py-1';
    lista.setAttribute('role', 'listbox');
    if (textoEtiqueta) lista.setAttribute('aria-label', textoEtiqueta);

    const vacio = document.createElement('p');
    vacio.className = 'hidden px-3 py-4 text-sm text-slate-400 text-center';
    vacio.textContent = 'Sin resultados';

    // Una fila por opción del select, con su texto ya normalizado para buscar.
    const items = [];
    Array.from(select.options).forEach(function (op, i) {
        if (op.disabled) return;

        const boton = document.createElement('button');
        boton.type = 'button'; // Dentro de un <form> no debe enviarlo.
        boton.tabIndex = -1;   // Se recorre con las flechas, no con Tab.
        boton.id = select.id + 'Opcion' + i;
        boton.className = 'w-full text-left px-3 py-2 text-sm text-slate-700 hover:bg-primary/10 transition flex items-center gap-2';
        boton.setAttribute('role', 'option');
        boton.setAttribute('aria-selected', 'false');

        const marca = document.createElement('i');
        marca.className = 'fa-solid fa-check text-primary text-[10px] w-3 opacity-0';
        marca.setAttribute('aria-hidden', 'true');

        const texto = document.createElement('span');
        texto.className = 'truncate';
        texto.textContent = op.textContent.trim();

        boton.append(marca, texto);
        lista.appendChild(boton);

        items.push({
            boton: boton,
            marca: marca,
            valor: op.value,
            normal: _buscadorSinTildes(op.textContent),
        });
    });
    lista.appendChild(vacio);

    select.classList.add('hidden');
    select.parentNode.insertBefore(envoltura, select);
    envoltura.append(select, icono, flecha, input, lista);
    if (etiqueta) etiqueta.htmlFor = input.id;

    let visibles = items.slice();
    let activo = -1;
    let seleccionarTodo = false;

    function opcionElegida() {
        const op = select.options[select.selectedIndex];
        return op ? op.textContent.trim() : '';
    }

    function sincronizar() {
        // Con la opción vacía («Todas» / «Selecciona una categoría…») el campo queda en
        // su placeholder, no mostrando el texto de la opción vacía como si fuera búsqueda.
        input.value = select.value === '' ? '' : opcionElegida();
        items.forEach(function (item) {
            const elegido = item.valor === select.value;
            item.boton.setAttribute('aria-selected', elegido ? 'true' : 'false');
            item.marca.classList.toggle('opacity-0', !elegido);
            item.boton.classList.toggle('bg-primary/10', elegido);
        });
    }

    function marcarActivo(indice) {
        if (activo >= 0 && visibles[activo]) {
            visibles[activo].boton.classList.remove('bg-slate-100');
        }
        activo = indice;
        if (activo >= 0 && visibles[activo]) {
            visibles[activo].boton.classList.add('bg-slate-100');
            input.setAttribute('aria-activedescendant', visibles[activo].boton.id);
            visibles[activo].boton.scrollIntoView({ block: 'nearest' });
        } else {
            input.removeAttribute('aria-activedescendant');
        }
    }

    function filtrar(texto) {
        marcarActivo(-1); // Quita el resaltado con la lista anterior.
        const q = _buscadorSinTildes(texto);
        visibles = q ? items.filter(item => item.normal.includes(q)) : items.slice();
        items.forEach(function (item) {
            item.boton.classList.toggle('hidden', !visibles.includes(item));
        });
        vacio.classList.toggle('hidden', visibles.length > 0);
    }

    function abrir(todas) {
        _buscadoresSelect.forEach(function (otro) {
            if (otro !== instancia) otro.cerrar();
        });
        lista.classList.remove('hidden');
        input.setAttribute('aria-expanded', 'true');
        // abrir(true) muestra todas las opciones; abrir(false) conserva el texto escrito.
        filtrar(todas === false ? input.value : '');
    }

    function cerrar() {
        lista.classList.add('hidden');
        input.setAttribute('aria-expanded', 'false');
        marcarActivo(-1);
        sincronizar();
    }

    function elegir(item) {
        const cambio = select.value !== item.valor;
        select.value = item.valor;
        if (cambio) select.dispatchEvent(new Event('change', { bubbles: true }));
        cerrar();
    }

    const instancia = { cerrar: cerrar };
    _buscadoresSelect.push(instancia);

    // El cambio también puede venir de otro script: mantener el texto a la vista.
    select.addEventListener('change', sincronizar);

    input.addEventListener('focus', function () {
        input.select(); // Escribir reemplaza la categoría actual.
        seleccionarTodo = true;
        abrir(true);
    });

    // El clic puede mover el cursor después del focus; en el primer clic se vuelve a
    // seleccionar todo para que el texto que se escriba reemplace la categoría.
    input.addEventListener('mouseup', function () {
        if (seleccionarTodo) {
            input.select();
            seleccionarTodo = false;
        }
    });

    input.addEventListener('click', function () {
        if (lista.classList.contains('hidden')) {
            input.select();
            abrir(true);
        }
    });

    input.addEventListener('input', function () {
        abrir(false); // Con lo que escribió el usuario.
    });

    input.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            e.preventDefault();
            cerrar();
            return;
        }

        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            if (lista.classList.contains('hidden')) {
                if (e.key === 'ArrowUp') return;
                abrir(true);
            }
            if (!visibles.length) return;
            e.preventDefault();
            const paso = e.key === 'ArrowDown' ? 1 : -1;
            let siguiente = activo + paso;
            if (siguiente < 0) siguiente = visibles.length - 1;
            if (siguiente >= visibles.length) siguiente = 0;
            marcarActivo(siguiente);
            return;
        }

        if (e.key === 'Enter') {
            if (lista.classList.contains('hidden')) return; // Envía el formulario.

            if (activo >= 0 && visibles[activo]) {
                e.preventDefault();
                elegir(visibles[activo]);
                return;
            }

            // Si escribió algo distinto de la categoría actual, Enter toma la primera
            // coincidencia. Sin texto nuevo, cierra y deja que el formulario se envíe.
            const q = input.value.trim();
            if (q && q !== opcionElegida()) {
                e.preventDefault();
                if (visibles.length) elegir(visibles[0]);
                else cerrar();
                return;
            }
            cerrar();
        }
    });

    items.forEach(function (item) {
        // Mantener el foco en el campo: si el botón lo toma, el siguiente texto que
        // escriba el usuario se perdería (y al reenfocar se abriría la lista otra vez).
        item.boton.addEventListener('mousedown', function (e) {
            e.preventDefault();
        });

        item.boton.addEventListener('mouseenter', function () {
            const indice = visibles.indexOf(item);
            if (indice >= 0) marcarActivo(indice);
        });

        item.boton.addEventListener('click', function () {
            elegir(item);
        });
    });

    // Cerrar al salir con Tab o al hacer clic fuera (los botones están dentro de la
    // envoltura, así que el clic de una opción no se corta antes de elegirla).
    envoltura.addEventListener('focusout', function () {
        setTimeout(function () {
            if (!envoltura.contains(document.activeElement)) cerrar();
        }, 0);
    });

    document.addEventListener('click', function (e) {
        if (!envoltura.contains(e.target)) cerrar();
    });

    // En los formularios donde el select era required: si el usuario escribió algo pero
    // no eligió categoría, el envío se cancela y se le muestra la lista con lo que
    // escribió. Con el campo vacío responde la validación nativa del propio campo.
    if (requerido) {
        const form = select.closest('form');
        if (form) {
            form.addEventListener('submit', function (e) {
                if (select.value !== '') return;
                e.preventDefault();
                input.focus();
                abrir(false);
            });
        }
    }

    sincronizar();
}

// Convierte todos los <select data-buscador> que haya en la página.
function habbitInitBuscadoresSelect(raiz) {
    (raiz || document).querySelectorAll('select[data-buscador]').forEach(habbitBuscadorSelect);
}

document.addEventListener('DOMContentLoaded', function () {
    habbitInitBuscadoresSelect();
});

// Si el archivo se carga después del evento (por ejemplo, desde una página ya montada),
// inicializa de una vez. Con defer lo normal es que el DOM ya esté listo aquí.
if (document.readyState !== 'loading') habbitInitBuscadoresSelect();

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
