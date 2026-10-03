<?php
// Pie de la tabla de solicitudes: «Mostrando X de N» + paginación (renderPage() de
// assets/js/common.js) + selector de resultados por página. Espera $tickets.
?>
                <!-- Pagination footer -->
                <div class="px-5 py-3.5 border-t border-slate-100 flex items-center justify-between gap-3 flex-wrap">
                    <p class="text-xs text-slate-400">
                        Mostrando <span id="pageInfo">0–0</span> de <?= count($tickets) ?> solicitudes
                    </p>
                    <div class="flex items-center gap-2">
                        <nav class="flex items-center gap-1" id="paginationNav"></nav>
                        <label for="perPageSelect" class="sr-only">Resultados por página</label>
                        <select id="perPageSelect"
                                aria-label="Resultados por página"
                                class="px-2 py-1.5 border border-slate-200 rounded-lg text-xs focus:outline-none"
                                onchange="renderPage(1)">
                            <option value="10">10 por página</option>
                            <option value="20">20 por página</option>
                            <option value="50">50 por página</option>
                        </select>
                    </div>
                </div>
