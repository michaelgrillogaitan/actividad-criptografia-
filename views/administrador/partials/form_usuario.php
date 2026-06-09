<?php $esEditar = ($formModo ?? 'crear') === 'editar'; ?>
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
        Contraseña <?php if ($esEditar): ?><span class="font-normal text-slate-400">(dejar en blanco para no cambiar)</span><?php endif; ?><?php if (!$esEditar): ?><span class="text-red-400">*</span><?php endif; ?>
    </label>
    <input type="password" name="password" minlength="8" autocomplete="new-password"
           <?= $esEditar ? '' : 'required' ?>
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

<!-- Asignación de vivienda (obligatoria para Titular) -->
<div class="seccion-vivienda border-t border-slate-100 pt-4" style="display:none">
    <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-3">
        Asignación de vivienda <span class="label-vivienda-nota font-normal normal-case text-red-400">* Obligatorio para Titular</span>
    </p>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Torre *</label>
            <select name="torre_id" onchange="filtrarApartamentos(this)"
                    class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <option value="">— Selecciona torre —</option>
                <?php foreach ($torres as $t): ?>
                <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Apartamento *</label>
            <select name="apartamento_id" class="select-apartamento
                    w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <option value="">— Selecciona apartamento —</option>
                <?php foreach ($apartamentos as $a): ?>
                <option value="<?= $a['id'] ?>" data-torre="<?= $a['torre_id'] ?>">
                    Apto <?= htmlspecialchars($a['numero']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div class="mt-3 grid grid-cols-2 gap-3">
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">
                <i class="fa-solid fa-car text-indigo-500 mr-1"></i>Tipo de vehículo
            </label>
            <select name="tipo_vehiculo" onchange="togglePlaca(this)"
                    class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <option value="ninguno">Sin vehículo</option>
                <option value="carro">Solo carro</option>
                <option value="moto">Solo moto</option>
                <option value="ambos">Carro y moto</option>
            </select>
            <p class="text-[10px] text-slate-400 mt-0.5">Determina participación en el sorteo de parqueaderos.</p>
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">
                Día de cobro mensual <span class="text-red-400">*</span>
            </label>
            <input type="number" name="dia_cobro" min="1" max="28"
                   placeholder="Ej: 5"
                   class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            <p class="text-[10px] text-slate-400 mt-0.5">Día del mes en que se genera la factura</p>
        </div>
    </div>
    <div class="mt-3 placa-field" style="display:none">
        <label class="block text-xs font-medium text-slate-600 mb-1">
            <i class="fa-solid fa-hashtag text-slate-400 mr-1"></i>Placa del vehículo
        </label>
        <input type="text" name="placa_vehiculo" maxlength="10" placeholder="Ej: ABC123"
               class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40"
               style="text-transform:uppercase">
        <p class="text-[10px] text-slate-400 mt-0.5">Requerida si tiene vehículo.</p>
    </div>
</div>
