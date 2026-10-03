<?php
// Contenedor de la ventana flotante del detalle. Lo llena abrirDetalle() de cada vista y lo
// cierra cerrarDetalle() (assets/js/solicitudes.js): X, Esc o clic fuera del recuadro.
?>
        <!-- ── Detalle: ventana flotante ── -->
        <div id="detailOverlay"
             class="hidden fixed inset-0 z-50 bg-slate-900/50 items-start justify-center p-4 sm:p-6 overflow-y-auto"
             onclick="if (event.target === this) cerrarDetalle()">
            <div id="detailContent"
                 class="bg-white rounded-2xl border border-slate-100 shadow-2xl w-full max-w-3xl my-auto overflow-hidden detail-scroll">
            </div>
        </div>
