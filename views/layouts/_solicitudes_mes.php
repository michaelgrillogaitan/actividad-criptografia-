<?php
// Selector de mes + «Generar reporte» del encabezado de las vistas de solicitudes.
// Espera $mesLabel y $fechaDesde. abrirSelectorMes() y cambiarMes() están en
// assets/js/solicitudes.js (ver CLAUDE.md sobre el pointer-events-none del input).
?>
            <!-- Month picker -->
            <div class="relative">
                <button type="button" onclick="abrirSelectorMes()" aria-label="Seleccionar mes del reporte"
                        class="flex items-center gap-2 bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-semibold text-dark cursor-pointer select-none">
                    <i class="fa-solid fa-calendar-days text-primary"></i>
                    <span><?= htmlspecialchars($mesLabel) ?></span>
                    <i class="fa-solid fa-chevron-down text-slate-400 text-xs"></i>
                </button>
                <label for="mesInput" class="sr-only">Mes del reporte</label>
                <input type="month" id="mesInput" tabindex="-1" aria-hidden="true"
                       value="<?= date('Y-m', strtotime($fechaDesde)) ?>"
                       class="absolute inset-0 w-full h-full opacity-0 pointer-events-none"
                       onchange="cambiarMes(this.value)">
            </div>
            <!-- Generar reporte: PDF imprimible con los filtros y el mes actuales -->
            <?php
            $pdfParams = $_GET;
            unset($pdfParams['format'], $pdfParams['rol']);
            $pdfQuery = http_build_query($pdfParams);
            $pdfUrl   = BASE_URL . 'views/reportes/exportar_solicitudes.php?rol=' . urlencode($filtroExportRol)
                      . ($pdfQuery !== '' ? '&' . $pdfQuery : '') . '&format=pdf';
            ?>
            <a href="<?= htmlspecialchars($pdfUrl) ?>" target="_blank"
                    class="flex items-center gap-2 bg-primary hover:bg-blue-500 text-white px-4 py-2.5 rounded-xl text-sm font-semibold transition shadow-lg shadow-primary/30">
                <i class="fa-solid fa-chart-bar"></i> Generar reporte
            </a>
