<?php
// Se carga con include_once y se llama a habbit_vista_form_usuario() en cada uso: antes era un partial que
// se incluía con include dentro de un bucle (SonarQube pide include_once, y con
// include_once un partial solo se pintaría la primera vez).
if (!function_exists('habbit_vista_form_usuario')) {
    function habbit_vista_form_usuario(string $formModo, array $roles, array $torres, array $apartamentos): void
    {
        $esEditar = ($formModo ?? 'crear') === 'editar';
        $fp = $esEditar ? 'edt' : 'crt';
?>
<div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    <div>
        <label for="<?= $fp ?>_nombre" class="block text-xs font-medium text-slate-600 mb-1">Nombre *</label>
        <input type="text" id="<?= $fp ?>_nombre" name="nombre" required maxlength="80"
               class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
    </div>
    <div>
        <label for="<?= $fp ?>_apellido" class="block text-xs font-medium text-slate-600 mb-1">Apellido *</label>
        <input type="text" id="<?= $fp ?>_apellido" name="apellido" required maxlength="80"
               class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
    </div>
</div>

<div>
    <label for="<?= $fp ?>_documento" class="block text-xs font-medium text-slate-600 mb-1">Documento de identidad <span class="text-red-400 asterisco-doc">*</span></label>
    <input type="text" id="<?= $fp ?>_documento" name="documento_identidad" maxlength="10"
           inputmode="numeric" oninput="this.value=this.value.replaceAll(/\D/g,'').slice(0,10)"
           placeholder="Número de cédula o documento"
           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
</div>

<div>
    <label for="<?= $fp ?>_email" class="block text-xs font-medium text-slate-600 mb-1">Email *</label>
    <input type="email" id="<?= $fp ?>_email" name="email" required maxlength="120"
           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
</div>

<div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    <div>
        <label for="<?= $fp ?>_telefono" class="block text-xs font-medium text-slate-600 mb-1">Teléfono <span class="text-red-400 asterisco-tel">*</span></label>
        <input type="tel" id="<?= $fp ?>_telefono" name="telefono" maxlength="10"
               inputmode="numeric" placeholder="3XXXXXXXXX"
               oninput="this.value=this.value.replaceAll(/\D/g,'').slice(0,10);if(this.value&&this.value[0]!='3')this.value=('3'+this.value).slice(0,10)"
               class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
    </div>
    <div>
        <label for="<?= $fp ?>_rol" class="block text-xs font-medium text-slate-600 mb-1">Rol *</label>
        <select id="<?= $fp ?>_rol" name="rol_id" required onchange="toggleVivienda(this)"
                class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            <?php foreach ($roles as $r): ?>
            <option value="<?= $r['id'] ?>"><?= ucfirst($r['nombre']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
</div>

<div>
    <label for="<?= $fp ?>_password" class="block text-xs font-medium text-slate-600 mb-1">
        Contraseña <?php if ($esEditar): ?><span class="font-normal text-slate-400">(dejar en blanco para no cambiar)</span><?php endif; ?><?php if (!$esEditar): ?><span class="text-red-400">*</span><?php endif; ?>
    </label>
    <input type="password" id="<?= $fp ?>_password" name="password" minlength="8" autocomplete="new-password"
           <?= $esEditar ? '' : 'required' ?>
           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40"
           placeholder="Mínimo 8 caracteres">
</div>

<div>
    <label for="<?= $fp ?>_activo" class="block text-xs font-medium text-slate-600 mb-1">Estado</label>
    <select id="<?= $fp ?>_activo" name="activo"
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
            <label for="<?= $fp ?>_torre" class="block text-xs font-medium text-slate-600 mb-1">Torre *</label>
            <select id="<?= $fp ?>_torre" name="torre_id" onchange="filtrarApartamentos(this)"
                    class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <option value="">— Selecciona torre —</option>
                <?php foreach ($torres as $t): ?>
                <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="<?= $fp ?>_apto" class="block text-xs font-medium text-slate-600 mb-1">Apartamento *</label>
            <select id="<?= $fp ?>_apto" name="apartamento_id" class="select-apartamento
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
            <label for="<?= $fp ?>_vehiculo" class="block text-xs font-medium text-slate-600 mb-1">
                <i class="fa-solid fa-car text-indigo-500 mr-1"></i>Tipo de vehículo
            </label>
            <select id="<?= $fp ?>_vehiculo" name="tipo_vehiculo" onchange="togglePlaca(this)"
                    class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <option value="ninguno">Sin vehículo</option>
                <option value="carro">Solo carro</option>
                <option value="moto">Solo moto</option>
                <option value="ambos">Carro y moto</option>
            </select>
            <p class="text-[10px] text-slate-400 mt-0.5">Determina participación en el sorteo de parqueaderos.</p>
        </div>
        <div>
            <label for="<?= $fp ?>_dia_cobro" class="block text-xs font-medium text-slate-600 mb-1">
                Día de cobro mensual <span class="text-red-400">*</span>
            </label>
            <input type="number" id="<?= $fp ?>_dia_cobro" name="dia_cobro" min="1" max="28"
                   placeholder="Ej: 5"
                   class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            <p class="text-[10px] text-slate-400 mt-0.5">Día del mes en que se genera la factura</p>
        </div>
    </div>
    <div class="mt-3 placa-field" style="display:none">
        <label for="<?= $fp ?>_placa" class="block text-xs font-medium text-slate-600 mb-1">
            <i class="fa-solid fa-hashtag text-slate-400 mr-1"></i>Placa del vehículo
        </label>
        <input type="text" id="<?= $fp ?>_placa" name="placa_vehiculo" maxlength="10" placeholder="Ej: ABC123"
               class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40"
               style="text-transform:uppercase">
        <p class="text-[10px] text-slate-400 mt-0.5">Requerida si tiene vehículo.</p>
    </div>
</div>
<?php
    }
}
