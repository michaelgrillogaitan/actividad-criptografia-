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
