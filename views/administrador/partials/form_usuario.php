<?php /* Formulario compartido para crear/editar usuario */ ?>
<div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    <div>
        <label class="block text-xs font-medium text-slate-600 mb-1">Nombre *</label>
        <input type="text" name="nombre" required maxlength="80"
               class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 mb-1">Apellido *</label>
        <input type="text" name="apellido" required maxlength="80"
               class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
    </div>
</div>

<div>
    <label class="block text-xs font-medium text-slate-600 mb-1">Documento de identidad *</label>
    <input type="text" name="documento_identidad" required maxlength="20"
           placeholder="Número de cédula o documento"
           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
</div>

<div>
    <label class="block text-xs font-medium text-slate-600 mb-1">Email *</label>
    <input type="email" name="email" required maxlength="120"
           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
</div>

<div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    <div>
        <label class="block text-xs font-medium text-slate-600 mb-1">Teléfono</label>
        <input type="tel" name="telefono" maxlength="20"
               class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 mb-1">Rol *</label>
        <select name="rol_id" required onchange="toggleVivienda(this)"
                class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            <?php foreach ($roles as $r): ?>
            <option value="<?= $r['id'] ?>"><?= ucfirst($r['nombre']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
</div>

<div>
    <label class="block text-xs font-medium text-slate-600 mb-1">
        Contraseña <span class="font-normal text-slate-400">(dejar en blanco para no cambiar)</span>
    </label>
    <input type="password" name="password" minlength="8" autocomplete="new-password"
           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40"
           placeholder="Mínimo 8 caracteres">
</div>

<div>
    <label class="block text-xs font-medium text-slate-600 mb-1">Estado</label>
    <select name="activo"
            class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
        <option value="1">Activo</option>
        <option value="0">Inactivo</option>
    </select>
</div>

<!-- Asignación de vivienda -->
<div class="seccion-vivienda border-t border-slate-100 pt-4" style="display:none">
    <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-3">
        Asignación de vivienda <span class="font-normal normal-case text-slate-400">(opcional)</span>
    </p>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Torre</label>
            <select name="torre_id" onchange="filtrarApartamentos(this)"
                    class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <option value="">— Selecciona torre —</option>
                <?php foreach ($torres as $t): ?>
                <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Apartamento</label>
            <select name="apartamento_id"
                    class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <option value="">— Sin asignar —</option>
                <?php foreach ($apartamentos as $a): ?>
                <option value="<?= $a['id'] ?>" data-torre="<?= $a['torre_id'] ?>">
                    Apto <?= htmlspecialchars($a['numero']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
</div>
