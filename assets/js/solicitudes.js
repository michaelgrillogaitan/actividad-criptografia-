/**
 * Código compartido por las tres vistas de solicitudes del staff:
 * administrador/tickets.php, contador/tickets.php y convivencia/tickets.php.
 *
 * Antes cada vista tenía su propia copia de todo esto (SonarQube lo marcaba como
 * código duplicado). Lo que cambia entre vistas llega por constantes que cada una
 * define en su <script> en línea, ANTES de usar estas funciones:
 *
 *   BASE_URL, CSRF_NAME, CSRF        → como siempre
 *   SOLICITUDES = {
 *       prefijo:     'tkt' | 'ctk' | 'cvk',   // prefijo de los ids de los filtros
 *       csvArchivo:  'solicitudes.csv',       // nombre del CSV descargado
 *       csvAsignado: true | false,            // si el CSV lleva la columna «Asignado a»
 *       paramsMes:   { rol_creador: '…' },    // parámetros extra al cambiar de mes
 *   }
 *   APTOS_FILTRO, APTO_FILTRO_SEL    → datos del filtro de apartamentos
 *
 * Se carga SIN defer y justo antes del <script> en línea de la vista: ese script
 * registra listeners con estas funciones en cuanto se ejecuta. La paginación
 * (allRows / renderPage) sigue viviendo en common.js.
 */

// ── Month picker ───────────────────────────────────────────────
// Abre el calendario nativo del <input type="month">.
// El input está encima del botón solo para que el popup quede anclado a él, pero con
// pointer-events:none, así que el clic llega siempre al botón (antes solo respondía
// el borde del input, que es donde el navegador pinta su ícono de calendario).
function abrirSelectorMes() {
    const input = document.getElementById('mesInput');
    if (!input) return;
    if (typeof input.showPicker === 'function') {
        // showPicker() devuelve undefined: hay que separarlo del fallback,
        // si no se ejecutan los dos y el picker se abre y se cierra
        try { input.showPicker(); return; } catch (e) { /* el navegador lo bloqueó */ }
    }
    input.focus();
    input.click();
}

function cambiarMes(val) {
    if (!val) return;
    const [y, m] = val.split('-');
    const last = new Date(+y, +m, 0).getDate();
    const pad  = n => String(n).padStart(2, '0');
    const url  = new URL(window.location.href);
    url.searchParams.set('fecha_desde', `${y}-${m}-01`);
    url.searchParams.set('fecha_hasta', `${y}-${m}-${pad(last)}`);
    // El admin conserva la pestaña Residentes / Celadores (rol_creador)
    Object.entries(SOLICITUDES.paramsMes || {}).forEach(([k, v]) => url.searchParams.set(k, v));
    window.location.href = url.toString();
}

// ── CSV Download ───────────────────────────────────────────────
function descargarCSV() {
    const conAsignado = !!SOLICITUDES.csvAsignado;
    const cols = ['ID','Categoría','Asunto','Residente','Prioridad','Estado']
        .concat(conAsignado ? ['Asignado a'] : [], ['Fecha']);
    const lines = [cols.map(c => `"${c}"`).join(',')];
    allRows.forEach(r => {
        const t = JSON.parse(r.dataset.ticket);
        lines.push([
            t.id,
            `"${t.categoria}"`,
            `"${t.titulo.replaceAll('"','""')}"`,
            `"${t.creador}"`,
            t.prioridad,
            t.estado,
            ...(conAsignado ? [`"${t.asignado}"`] : []),
            t.creado_en
        ].join(','));
    });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' }));
    a.download = SOLICITUDES.csvArchivo || 'solicitudes.csv';
    a.click();
}

// ── Detail Panel ───────────────────────────────────────────────
let activeRow = null;

// Cierra la ventana flotante del detalle y devuelve el scroll al listado.
// Clics del listado y de la ventana flotante. Van aquí y no como onclick en el <tr> o en el
// fondo: no son elementos interactivos nativos. Quien use teclado abre la solicitud con el
// botón «Abrir» de la fila y cierra con Esc o con la X.
document.addEventListener('click', e => {
    if (e.target.id === 'detailOverlay') { cerrarDetalle(); return; }   // clic fuera del recuadro
    const fila = e.target.closest?.('tr.ticket-row');
    // Un clic en un botón, enlace o campo dentro de la fila hace lo suyo, no abre el detalle.
    if (!fila || e.target.closest('button, a, input, select, textarea, label')) return;
    abrirDetalle(JSON.parse(fila.dataset.ticket), fila);
});

function cerrarDetalle() {
    document.getElementById('detailOverlay')?.classList.add('hidden');
    document.body.style.overflow = '';
    if (activeRow) { activeRow.classList.remove('selected'); activeRow = null; }
}
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') cerrarDetalle();
});

// Piezas del panel de detalle que eran idénticas en las tres vistas. Cada abrirDetalle()
// sigue armando su propio panel (cambia mucho por rol) y llama a estas.
const SOL_PRIO_CLASE = { urgente:'bg-red-100 text-red-700', media:'bg-yellow-100 text-yellow-700', baja:'bg-green-100 text-green-700' };
const SOL_PRIO_LABEL = { urgente:'Urgente', media:'Media', baja:'Baja' };

function solFmtFecha(dt) {
    const d = new Date(dt.replace(' ','T'));
    if (Number.isNaN(d.getTime())) return dt;
    const h = d.getHours(), am = h < 12 ? 'a.m.' : 'p.m.';
    const hh = h % 12 || 12, mm = String(d.getMinutes()).padStart(2,'0');
    return `${String(d.getDate()).padStart(2,'0')}/${String(d.getMonth()+1).padStart(2,'0')}/${d.getFullYear()} ${hh}:${mm} ${am}`;
}

function solIconoDoc(ext) {
    return ext === 'pdf'
        ? 'fa-file-pdf text-red-500'
        : 'fa-file-word text-blue-600';
}

/**
 * Sección de documentos del detalle: lista (con botón de borrar si d.borrar) y, si
 * puedeAdjuntar, el formulario para subir otro. Solo cambian los textos por rol:
 *   textos = { titulo, notaIcono, nota, boton }
 */
function solHtmlDocumentos(t, puedeAdjuntar, textos) {
    const docsLista = t.documentos.length
        ? `<div class="space-y-1.5">${t.documentos.map(d => `
            <div class="flex items-center gap-2 bg-slate-50 border border-slate-100 rounded-xl px-3 py-2">
                <i class="fa-solid ${solIconoDoc(d.ext)} text-sm flex-shrink-0"></i>
                <a href="${BASE_URL}routes/tickets.php?action=descargar_documento&id=${d.id}" target="_blank"
                   class="flex-1 min-w-0" title="${d.nombre}">
                    <p class="text-xs font-medium text-slate-700 truncate hover:text-primary">${d.nombre}</p>
                    <p class="text-[10px] text-slate-400">${d.peso} · ${d.autor} · ${d.fecha}</p>
                </a>
                ${d.borrar ? `
                <form method="POST" action="${BASE_URL}routes/tickets.php" class="flex-shrink-0"
                      onsubmit="return confirm('¿Eliminar este documento del proceso?')">
                    <input type="hidden" name="action" value="eliminar_documento">
                    <input type="hidden" name="id"     value="${d.id}">
                    <input type="hidden" name="${CSRF_NAME}" value="${CSRF}">
                    <button type="submit" class="text-slate-300 hover:text-red-500 transition px-1"
                            aria-label="Eliminar documento">
                        <i class="fa-solid fa-trash-can text-xs"></i>
                    </button>
                </form>` : ''}
            </div>`).join('')}</div>`
        : `<p class="text-xs text-slate-400">Aún no hay comprobantes adjuntos.</p>`;

    const docsForm = puedeAdjuntar ? `
        <form method="POST" action="${BASE_URL}routes/tickets.php" enctype="multipart/form-data" class="mt-2">
            <input type="hidden" name="action"    value="subir_documento">
            <input type="hidden" name="ticket_id" value="${t.id}">
            <input type="hidden" name="${CSRF_NAME}" value="${CSRF}">
            <input type="file" name="documento" required aria-label="Documento a adjuntar"
                   accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                   class="w-full text-xs text-slate-500 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0
                          file:text-xs file:font-semibold file:bg-slate-100 file:text-slate-600 hover:file:bg-slate-200
                          border border-slate-200 rounded-xl p-2">
            <button type="submit"
                    class="w-full mt-2 flex items-center justify-center gap-2 border border-slate-200 hover:bg-slate-50 text-slate-600 py-2 rounded-xl text-sm font-medium transition">
                <i class="fa-solid fa-paperclip text-xs"></i> ${textos.boton}
            </button>
        </form>` : '';

    return `
        <div class="border-t border-slate-100 pt-4">
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">
                ${textos.titulo}
            </p>
            <p class="text-[10px] text-slate-400 mb-2 flex items-center gap-1.5">
                <i class="fa-solid ${textos.notaIcono} text-[9px]"></i>
                ${textos.nota}
            </p>
            ${docsLista}
            ${docsForm}
        </div>`;
}

// Muestra la ventana flotante del detalle y devuelve el contenedor que hay que llenar
// (o null si la vista no lo tiene). La ventana bloquea el scroll del fondo mientras está abierta.
function solAbrirVentanaDetalle() {
    const panel   = document.getElementById('detailContent');
    const overlay = document.getElementById('detailOverlay');
    if (!panel || !overlay) return null;
    overlay.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    panel.scrollTop = 0;
    return panel;
}

// Secciones del detalle idénticas en las tres vistas: asunto + prioridad, datos de quien
// radicó (con el «posible implicado», editable por el staff según el caso) y el mensaje
// con su evidencia.
// Pie del detalle: abre el caso completo en una hoja para imprimir o guardar como PDF
// (routes/tickets.php?action=descargar_caso, que revalida el rol y el acceso a la solicitud).
function solHtmlDescargarCaso(t) {
    return `
        <div class="border-t border-slate-100 pt-4 no-print">
            <a href="${BASE_URL}routes/tickets.php?action=descargar_caso&id=${t.id}" target="_blank" rel="noopener"
               class="w-full flex items-center justify-center gap-2 py-2.5 rounded-xl border border-slate-200 text-slate-700 text-sm font-semibold hover:bg-slate-50 transition">
                <i class="fa-solid fa-file-arrow-down text-primary"></i> Descargar caso
            </a>
        </div>`;
}

function solHtmlAsunto(t) {
    return `
        <!-- Asunto -->
        <div>
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">Asunto</p>
            <div class="flex items-start gap-2">
                <p class="font-bold text-dark flex-1 text-sm leading-snug">${t.titulo}</p>
                <span class="${SOL_PRIO_CLASE[t.prioridad]??'bg-slate-100 text-slate-600'} text-xs font-semibold px-2.5 py-1 rounded-full flex-shrink-0">
                    ${SOL_PRIO_LABEL[t.prioridad]??t.prioridad}
                </span>
            </div>
        </div>`;
}

// Antecedentes de quien radicó: solicitudes en total y, si es titular, llamados de atención.
// Los números vienen de habbit_sol_antecedentes() (config/helpers.php).
function solHtmlAntecedentes(t) {
    const nSol = Number(t.creador_solicitudes) || 0;
    const solicitudes = `
                <div class="flex items-start gap-1.5">
                    <i class="fa-solid fa-ticket text-slate-300 text-xs mt-0.5 w-3 text-center"></i>
                    <div>
                        <p class="text-xs font-semibold text-dark leading-tight">${nSol} ${nSol === 1 ? 'solicitud' : 'solicitudes'}</p>
                        <p class="text-[10px] text-slate-400 mt-0.5">Radicadas en total, con esta</p>
                    </div>
                </div>`;
    if (t.creador_rol !== 'titular') return solicitudes;

    const vigentes  = Number(t.creador_llamados) || 0;
    const retirados = (Number(t.creador_llamados_total) || 0) - vigentes;
    const texto = vigentes > 0
        ? `${vigentes} ${vigentes === 1 ? 'llamado vigente' : 'llamados vigentes'}`
        : 'Sin llamados vigentes';
    return `
                <div class="flex items-start gap-1.5">
                    <i class="fa-solid ${vigentes > 0 ? 'fa-triangle-exclamation text-red-400' : 'fa-shield-halved text-green-400'} text-xs mt-0.5 w-3 text-center"></i>
                    <div>
                        <p class="text-xs font-semibold leading-tight ${vigentes > 0 ? 'text-red-600' : 'text-dark'}">${texto}</p>
                        <p class="text-[10px] text-slate-400 mt-0.5">Llamados de atención${retirados > 0 ? ` · ${retirados} ${retirados === 1 ? 'retirado' : 'retirados'}` : ''}</p>
                    </div>
                </div>${solicitudes}`;
}

// «Posible implicado» del detalle. En un reporte del CELADOR quien gestiona el caso lo puede
// corregir, ponerlo si el celador no señaló ninguno, o quitarlo. En una solicitud de titular
// lo pueden corregir Administración y Convivencia (el titular lo elige al radicarla). El
// servidor revalida todo: TicketController::actualizarImplicado().
function solHtmlImplicado(t, puedeEditar) {
    const rol = SOLICITUDES.rol || '';
    const editable = puedeEditar && (
        t.creador_rol === 'celador'
        || (t.creador_rol === 'titular' && (rol === 'administrador' || rol === 'convivencia'))
    );
    if (!t.implicado && !editable) return '';
    return `
                <div class="flex items-start gap-1.5 col-span-2">
                    <i class="fa-solid fa-house-circle-exclamation text-amber-400 text-xs mt-0.5 w-3 text-center"></i>
                    <div class="flex-1 min-w-0">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="text-xs font-semibold leading-tight ${t.implicado ? 'text-dark' : 'text-slate-400'}">${t.implicado || 'Sin señalar'}</p>
                                <p class="text-[10px] text-slate-400 mt-0.5">Posible implicado</p>
                            </div>
                            ${editable ? `
                            <button type="button" onclick="solAlternarImplicado()"
                                    class="no-print flex-shrink-0 text-[11px] font-semibold text-primary hover:underline">
                                <i class="fa-solid ${t.implicado ? 'fa-pen' : 'fa-plus'} text-[10px] mr-0.5"></i>${t.implicado ? 'Editar' : 'Agregar'}
                            </button>` : ''}
                        </div>
                        ${editable ? `
                        <form id="solFormImplicado" method="POST" action="${BASE_URL}routes/tickets.php"
                              data-actual="${Number(t.implicado_id) || ''}" class="hidden mt-2 no-print">
                            <input type="hidden" name="action"    value="actualizar_implicado">
                            <input type="hidden" name="ticket_id" value="${t.id}">
                            <input type="hidden" name="${CSRF_NAME}" value="${CSRF}">
                            <div class="grid grid-cols-2 gap-2">
                                <select id="solImplicadoTorre" aria-label="Torre del posible implicado"
                                        onchange="solFiltrarAptosImplicado()"
                                        class="w-full min-w-0 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40"></select>
                                <select id="solImplicadoApto" name="apartamento_id" aria-label="Apartamento del posible implicado"
                                        class="w-full min-w-0 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40"></select>
                            </div>
                            <div class="flex gap-2 mt-2">
                                <button type="submit"
                                        class="flex-1 py-2 rounded-xl bg-primary hover:bg-blue-500 text-white text-xs font-semibold transition">
                                    <i class="fa-solid fa-floppy-disk mr-1"></i> Guardar
                                </button>
                                <button type="button" onclick="solAlternarImplicado()"
                                        class="px-4 py-2 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-600 text-xs font-medium transition">
                                    Cancelar
                                </button>
                            </div>
                        </form>` : ''}
                    </div>
                </div>`;
}

// Abre o cierra el formulario del «posible implicado». Al abrirlo arma los dos selectores con
// la unidad actual ya elegida (data-actual del formulario; vacío si no hay ninguna).
function solAlternarImplicado() {
    const form = document.getElementById('solFormImplicado');
    if (!form) return;
    const oculto = form.classList.toggle('hidden');
    if (oculto) return;

    const actual   = form.dataset.actual || '';
    const selTorre = document.getElementById('solImplicadoTorre');
    const apto     = APTOS_FILTRO.find(a => String(a.id) === actual);

    // Las torres salen del mismo arreglo del filtro de unidad (ya viene ordenado por torre).
    const torres = new Map(APTOS_FILTRO.map(a => [String(a.torre_id), a.torre]));
    selTorre.innerHTML = '';
    selTorre.appendChild(new Option('Todas las torres', ''));
    torres.forEach((nombre, id) => selTorre.appendChild(new Option(nombre, id)));
    selTorre.value = apto ? String(apto.torre_id) : '';

    solFiltrarAptosImplicado(actual);
}

// El selector de apartamentos se reconstruye según la torre (no se ocultan <option> con CSS).
// Va por id de apartamento: los números se repiten entre torres. La opción vacía quita el
// implicado, que es opcional igual que al crear el reporte.
function solFiltrarAptosImplicado(elegido) {
    const selTorre = document.getElementById('solImplicadoTorre');
    const selApto  = document.getElementById('solImplicadoApto');
    if (!selTorre || !selApto) return;

    const torreId = selTorre.value;
    const previo  = elegido ?? selApto.value;

    selApto.innerHTML = '';
    selApto.appendChild(new Option('Sin posible implicado', ''));
    APTOS_FILTRO
        .filter(a => !torreId || String(a.torre_id) === torreId)
        .forEach(a => selApto.appendChild(new Option(a.torre + ' - Apto ' + a.numero, a.id)));

    if (previo && selApto.querySelector('option[value="' + previo + '"]')) selApto.value = previo;
}

// puedeEditarImplicado: si quien mira puede actuar sobre el caso (el PUEDE_ADJUNTAR de cada vista).
function solHtmlSolicitante(t, puedeEditarImplicado = false) {
    return `
        <!-- Datos del solicitante -->
        <div class="bg-slate-50 rounded-xl p-3 border border-slate-100">
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-2.5">Datos del solicitante</p>
            <div class="grid grid-cols-2 gap-3">
                <div class="flex items-start gap-1.5">
                    <i class="fa-solid fa-user text-slate-300 text-xs mt-0.5 w-3 text-center"></i>
                    <div>
                        <p class="text-xs font-semibold text-dark leading-tight">${t.creador}</p>
                        <p class="text-[10px] text-slate-400 mt-0.5">Solicitante</p>
                    </div>
                </div>
                <div class="flex items-start gap-1.5">
                    <i class="fa-solid fa-tag text-slate-300 text-xs mt-0.5 w-3 text-center"></i>
                    <div>
                        <p class="text-xs font-semibold text-dark leading-tight">${t.categoria}</p>
                        <p class="text-[10px] text-slate-400 mt-0.5">Categoría</p>
                    </div>
                </div>
                <div class="flex items-start gap-1.5 col-span-2">
                    <i class="fa-solid fa-calendar text-slate-300 text-xs mt-0.5 w-3 text-center"></i>
                    <div>
                        <p class="text-xs font-semibold text-dark leading-tight">${solFmtFecha(t.creado_en)}</p>
                        <p class="text-[10px] text-slate-400 mt-0.5">Fecha de creación</p>
                    </div>
                </div>
                ${solHtmlAntecedentes(t)}
                ${solHtmlImplicado(t, puedeEditarImplicado)}
            </div>
        </div>`;
}

function solHtmlMensaje(t, titulo = 'Mensaje del solicitante') {
    const evidHtml = t.evidencia
        ? `<a href="${BASE_URL}${t.evidencia}" target="_blank"
              class="inline-flex items-center gap-1.5 text-xs text-primary hover:underline mt-2 font-medium">
               <i class="fa-solid fa-paperclip"></i> Evidencia adjunta
           </a>` : '';
    return `
        <!-- Mensaje -->
        <div>
            <p class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide mb-1.5">${titulo}</p>
            <p class="text-sm text-slate-600 leading-relaxed whitespace-pre-line">${t.descripcion}</p>
            ${evidHtml}
        </div>`;
}

// Cabecera de la ventana del detalle: título con el número y el botón de cerrar.
function solHtmlCabeceraDetalle(t) {
    return `
    <!-- Panel header -->
    <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
        <p class="font-bold text-dark text-sm">Detalle de la solicitud #${t.id}</p>
        <div class="flex items-center gap-2 text-slate-400">
            <button type="button" class="hover:text-warning transition"><i class="fa-regular fa-star"></i></button>
            <button type="button" onclick="cerrarDetalle()" title="Cerrar"
                    class="hover:text-slate-600 transition text-lg leading-none px-1"><i class="fa-solid fa-xmark"></i></button>
        </div>
    </div>`;
}

// Línea de tiempo «Historial de la solicitud»: la conversación pública + la creación.
function solHtmlHistorial(t) {
    return [
        ...t.comentarios.map(c => `
            <div class="flex gap-2.5">
                <div class="w-2 h-2 rounded-full bg-primary mt-1.5 flex-shrink-0"></div>
                <div>
                    <p class="text-[11px] text-slate-500">
                        ${c.fecha}
                        <span class="font-semibold text-slate-600 ml-0.5">${c.nombre}</span>
                    </p>
                    <p class="text-xs text-slate-600 mt-0.5">${c.comentario}</p>
                </div>
            </div>`),
        `<div class="flex gap-2.5">
            <div class="w-2 h-2 rounded-full bg-slate-300 mt-1.5 flex-shrink-0"></div>
            <p class="text-[11px] text-slate-400">${solFmtFecha(t.creado_en)} — Solicitud creada por ${t.creador}</p>
        </div>`
    ].join('');
}

// ── Filtro de unidad: el selector de apartamentos se reconstruye según la torre.
// Se reconstruye en vez de ocultar <option> con CSS, que varios navegadores ignoran.
function filtrarAptosSolicitudes() {
    const selTorre = document.getElementById(SOLICITUDES.prefijo + 'Torre');
    const selApto  = document.getElementById(SOLICITUDES.prefijo + 'Apto');
    if (!selTorre || !selApto) return;

    const torreId = selTorre.value;
    const previo  = selApto.value || APTO_FILTRO_SEL;

    selApto.innerHTML = '';
    const todos = document.createElement('option');
    todos.value = '';
    todos.textContent = 'Todos';
    selApto.appendChild(todos);

    APTOS_FILTRO
        .filter(a => !torreId || String(a.torre_id) === torreId)
        .forEach(a => {
            const o = document.createElement('option');
            o.value = a.id;
            o.textContent = a.torre + ' - ' + a.numero;
            selApto.appendChild(o);
        });

    if (previo && selApto.querySelector('option[value="' + previo + '"]')) selApto.value = previo;
}
document.addEventListener('DOMContentLoaded', filtrarAptosSolicitudes);
