<?php
/**
 * Formulario de filtros de las vistas de solicitudes del staff (administrador, contador,
 * convivencia). Antes cada vista tenía su copia; solo cambiaba lo que llega aquí:
 *
 *   string      $filtroPrefijo  → 'tkt' | 'ctk' | 'cvk' — prefijo de los ids (lo usa también
 *                                  filtrarAptosSolicitudes() de assets/js/solicitudes.js)
 *   array       $filtroEstados  → [valor => etiqueta] del <select> de estado
 *   array       $filtroOcultos  → [name => value] de campos ocultos (el admin pasa rol_creador)
 *   string      $filtroLimpiar  → href del botón «Limpiar»
 *   string|null $filtroArchivo  → texto del checkbox de archivadas, o null para no mostrarlo
 *   string      $filtroExportRol → 'administrador' | 'contador' | 'convivencia' para PDF/Excel
 *
 * Además usa las variables que ya tenía cada vista: $fechaDesde, $fechaHasta, $filtros,
 * $categorias, $torresFiltro y, si hay checkbox de archivo, $verArchivadas.
 *
 * En celular es una grilla de 2 columnas; desde sm vuelve el flex-wrap (ver CLAUDE.md,
 * «Filtros responsive en las vistas de solicitudes»).
 */
$fp = $filtroPrefijo;

// Enlaces de exportación con los mismos filtros de la URL. El PDF abre la versión
// imprimible en otra pestaña; el Excel descarga el .xlsx directamente.
$filtroExportRol = $filtroExportRol ?? '';
$exportParams    = $_GET;
unset($exportParams['format'], $exportParams['rol']);
$exportQuery = http_build_query($exportParams);
$exportUrl   = fn(string $formato): string => BASE_URL . 'views/reportes/exportar_solicitudes.php'
    . '?rol=' . urlencode($filtroExportRol)
    . ($exportQuery !== '' ? '&' . $exportQuery : '')
    . '&format=' . $formato;
?>
    <!-- ═══ FILTERS ═══ -->
    <form method="GET" class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 mb-5 no-print">
        <?php foreach ($filtroOcultos as $nombreOculto => $valorOculto): ?>
        <input type="hidden" name="<?= htmlspecialchars($nombreOculto) ?>" value="<?= htmlspecialchars($valorOculto) ?>">
        <?php endforeach; ?>
        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-3">Rango de fechas</p>
        <div class="grid grid-cols-2 gap-3 sm:flex sm:flex-wrap sm:items-end">
            <!-- Date range -->
            <div class="col-span-2 flex items-end gap-2">
                <div class="flex-1 min-w-0 sm:flex-none">
                    <label for="<?= $fp ?>FechaDesde" class="block text-xs text-slate-500 mb-1">Fecha inicial</label>
                    <input id="<?= $fp ?>FechaDesde" type="date" name="fecha_desde" value="<?= htmlspecialchars($fechaDesde) ?>"
                           class="w-full sm:w-auto min-w-0 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
                <span class="text-slate-300 pb-2">−</span>
                <div class="flex-1 min-w-0 sm:flex-none">
                    <label for="<?= $fp ?>FechaHasta" class="block text-xs text-slate-500 mb-1">Fecha final</label>
                    <input id="<?= $fp ?>FechaHasta" type="date" name="fecha_hasta" value="<?= htmlspecialchars($fechaHasta) ?>"
                           class="w-full sm:w-auto min-w-0 px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>
            </div>
            <!-- Estado -->
            <div class="min-w-0">
                <label for="<?= $fp ?>Estado" class="block text-xs text-slate-500 mb-1">Estado</label>
                <select id="<?= $fp ?>Estado" name="estado" class="w-full sm:w-auto px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">Todos</option>
                    <?php foreach ($filtroEstados as $v => $l): ?>
                    <option value="<?= $v ?>" <?= $filtros['estado'] === $v ? 'selected' : '' ?>><?= htmlspecialchars($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <!-- Prioridad -->
            <div class="min-w-0">
                <label for="<?= $fp ?>Prioridad" class="block text-xs text-slate-500 mb-1">Prioridad</label>
                <select id="<?= $fp ?>Prioridad" name="prioridad" class="w-full sm:w-auto px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">Todas</option>
                    <?php foreach (['urgente'=>'Urgente','media'=>'Media','baja'=>'Baja'] as $v=>$l): ?>
                    <option value="<?= $v ?>" <?= $filtros['prioridad'] === $v ? 'selected' : '' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <!-- Categoría -->
            <div class="col-span-2 min-w-0">
                <label for="<?= $fp ?>Categoria" class="block text-xs text-slate-500 mb-1">Categoría</label>
                <select id="<?= $fp ?>Categoria" name="categoria_id" data-buscador
                        data-buscador-placeholder="Buscar categoría..."
                        class="w-full sm:w-auto sm:max-w-[16rem] truncate px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">Todas</option>
                    <?php foreach ($categorias as $cat): ?>
                    <option value="<?= $cat['id'] ?>" <?= $filtros['categoria_id'] == $cat['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($cat['nombre']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <!-- Torre / Apartamento de quien radicó la solicitud o del «posible implicado» -->
            <div class="min-w-0">
                <label for="<?= $fp ?>Torre" class="block text-xs text-slate-500 mb-1">Torre</label>
                <select id="<?= $fp ?>Torre" name="torre_id" onchange="filtrarAptosSolicitudes()"
                        class="w-full sm:w-auto px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">Todas</option>
                    <?php foreach ($torresFiltro as $tf): ?>
                    <option value="<?= (int) $tf['id'] ?>" <?= (int) $filtros['torre_id'] === (int) $tf['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($tf['nombre']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="min-w-0">
                <label for="<?= $fp ?>Apto" class="block text-xs text-slate-500 mb-1">Apartamento</label>
                <select id="<?= $fp ?>Apto" name="apartamento_id"
                        class="w-full sm:w-auto px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">Todos</option>
                </select>
            </div>
            <!-- Orden del listado: se aplica al elegirlo, sin pulsar «Filtrar» -->
            <div class="col-span-2 min-w-0">
                <label for="<?= $fp ?>Orden" class="block text-xs text-slate-500 mb-1">Ordenar por</label>
                <select id="<?= $fp ?>Orden" name="orden" onchange="this.form.submit()"
                        class="w-full sm:w-auto px-3 py-2 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <?php foreach (['' => 'Urgentes primero', 'recientes' => 'Más recientes', 'antiguas' => 'Más antiguas'] as $v => $l): ?>
                    <option value="<?= $v ?>" <?= ($filtros['orden'] ?? '') === $v ? 'selected' : '' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($filtroArchivo !== null): ?>
            <!-- Archivadas -->
            <div class="col-span-2">
                <span class="block text-xs text-slate-500 mb-1">Archivo</span>
                <label class="flex items-center gap-2 px-3 py-2 border border-slate-200 rounded-xl text-sm cursor-pointer select-none <?= $verArchivadas ? 'bg-slate-100 text-dark font-medium' : 'text-slate-600' ?>">
                    <input type="checkbox" name="archivadas" value="1" <?= $verArchivadas ? 'checked' : '' ?>
                           class="accent-primary">
                    <i class="fa-solid fa-box-archive text-xs"></i> <?= htmlspecialchars($filtroArchivo) ?>
                </label>
            </div>
            <?php endif; ?>
            <!-- Buttons -->
            <button type="submit"
                    class="flex items-center justify-center gap-1.5 bg-primary hover:bg-blue-500 text-white px-4 py-2.5 rounded-xl text-sm font-semibold transition shadow-sm shadow-primary/20">
                <i class="fa-solid fa-filter"></i> Filtrar
            </button>
            <a href="<?= htmlspecialchars($filtroLimpiar) ?>"
               class="flex items-center justify-center gap-1.5 border border-slate-200 text-slate-600 hover:bg-slate-50 px-4 py-2.5 rounded-xl text-sm font-medium transition">
                <i class="fa-solid fa-rotate"></i> Limpiar
            </a>
            <div class="col-span-2 flex flex-wrap gap-2 sm:ml-auto">
                <a href="<?= htmlspecialchars($exportUrl('pdf')) ?>" target="_blank"
                   class="flex items-center justify-center gap-1.5 border border-red-200 bg-red-50 hover:bg-red-100 text-red-700 px-4 py-2.5 rounded-xl text-sm font-medium transition">
                    <i class="fa-solid fa-file-pdf"></i> PDF
                </a>
                <a href="<?= htmlspecialchars($exportUrl('excel')) ?>"
                   class="flex items-center justify-center gap-1.5 border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 px-4 py-2.5 rounded-xl text-sm font-medium transition">
                    <i class="fa-solid fa-file-excel"></i> Excel
                </a>
                <button type="button" onclick="descargarCSV()"
                        class="flex items-center justify-center gap-1.5 border border-slate-200 text-slate-600 hover:bg-slate-50 px-4 py-2.5 rounded-xl text-sm font-medium transition">
                    <i class="fa-solid fa-file-csv"></i> CSV
                </button>
            </div>
        </div>
    </form>
