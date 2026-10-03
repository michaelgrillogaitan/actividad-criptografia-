<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/UsuarioModel.php';

Auth::requerir('administrador');

$um           = new UsuarioModel();
$usuarios     = $um->getTodos();
$roles        = $um->getRoles();
$torres       = $um->getTorres();
$apartamentos = $um->getApartamentos();
$pageTitle = 'Usuarios – Habbit';
?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<?php include_once __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Gestión de Usuarios</h1>
            <p class="text-slate-500">Administra los usuarios del sistema.</p>
        </div>
        <div class="flex gap-2">
            <a href="<?= BASE_URL ?>views/administrador/importar_usuarios.php"
               class="border border-slate-200 text-slate-700 hover:bg-slate-50 px-4 py-2.5 rounded-xl text-sm font-medium transition flex items-center gap-2">
                <i class="fa-solid fa-file-import"></i> Importar
            </a>
            <button onclick="toggleModal('modalCrear')"
                    class="bg-primary hover:bg-blue-500 text-white px-4 py-2.5 rounded-xl text-sm font-medium transition shadow-lg shadow-primary/30 flex items-center gap-2">
                <i class="fa-solid fa-user-plus"></i> Nuevo usuario
            </button>
        </div>
    </div>

    <!-- Alertas -->
    <?php foreach (['success' => 'green', 'error' => 'red'] as $key => $color): ?>
    <?php if (!empty($_SESSION[$key])): ?>
    <div class="bg-<?= $color ?>-50 border border-<?= $color ?>-200 text-<?= $color ?>-700 rounded-xl px-4 py-3 mb-5 flex items-center gap-2">
        <i class="fa-solid fa-<?= $color === 'green' ? 'circle-check' : 'circle-exclamation' ?>"></i>
        <?= htmlspecialchars($_SESSION[$key]); unset($_SESSION[$key]); ?>
    </div>
    <?php endif; ?>
    <?php endforeach; ?>

    <!-- Buscador y filtros -->
    <div class="flex flex-wrap gap-3 mb-4 items-center">
        <div class="relative flex-1 min-w-[220px]">
            <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
            <input type="text" id="buscarUsuario" placeholder="Nombre, email, documento, teléfono…"
                   aria-label="Buscar usuario"
                   oninput="filtrarUsuarios()"
                   class="w-full pl-9 pr-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40 bg-white">
        </div>
        <select id="filtroRol" aria-label="Filtrar por rol" onchange="filtrarUsuarios()"
                class="px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40 bg-white">
            <option value="">Todos los roles</option>
            <?php foreach ($roles as $r): ?>
            <option value="<?= htmlspecialchars($r['nombre']) ?>"><?= ucfirst($r['nombre']) ?></option>
            <?php endforeach; ?>
        </select>
        <select id="filtroEstado" aria-label="Filtrar por estado" onchange="filtrarUsuarios()"
                class="px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40 bg-white">
            <option value="">Todos los estados</option>
            <option value="activo">Activo</option>
            <option value="inactivo">Inactivo</option>
        </select>
        <span id="contadorUsuarios" class="text-xs text-slate-400 whitespace-nowrap"></span>
    </div>

    <!-- Tabla -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm" id="tablaUsuarios">
                <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-5 py-3 text-left font-medium">Usuario</th>
                        <th class="px-5 py-3 text-left font-medium">Email</th>
                        <th class="px-5 py-3 text-left font-medium">Rol</th>
                        <th class="px-5 py-3 text-left font-medium">Vivienda</th>
                        <th class="px-5 py-3 text-left font-medium">Teléfono</th>
                        <th class="px-5 py-3 text-center font-medium">Estado</th>
                        <th class="px-5 py-3 text-center font-medium">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    <?php foreach ($usuarios as $u): ?>
                    <tr class="hover:bg-slate-50 transition fila-usuario"
                        data-search="<?= htmlspecialchars(strtolower(
                            $u['nombre'] . ' ' . $u['apellido'] . ' ' .
                            $u['email'] . ' ' .
                            ($u['documento_identidad'] ?? '') . ' ' .
                            ($u['telefono'] ?? '') . ' ' .
                            ($u['torre'] ?? '') . ' ' .
                            ($u['apartamento'] ?? '')
                        )) ?>"
                        data-rol="<?= htmlspecialchars($u['rol']) ?>"
                        data-estado="<?= $u['activo'] ? 'activo' : 'inactivo' ?>">
                        <td class="px-5 py-4">
                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 rounded-full bg-primary/10 flex items-center justify-center text-primary font-bold text-sm flex-shrink-0">
                                    <?= strtoupper(substr($u['nombre'], 0, 1) . substr($u['apellido'], 0, 1)) ?>
                                </div>
                                <div>
                                    <p class="font-medium text-dark"><?= htmlspecialchars($u['nombre'] . ' ' . $u['apellido']) ?></p>
                                    <p class="text-xs text-slate-400">#<?= $u['id'] ?></p>
                                </div>
                            </div>
                        </td>
                        <td class="px-5 py-4 text-slate-600"><?= htmlspecialchars($u['email']) ?></td>
                        <td class="px-5 py-4">
                            <?php
                            $rolColor = match($u['rol']) {
                                'administrador' => 'bg-purple-100 text-purple-700',
                                'titular'       => 'bg-blue-100 text-blue-700',
                                'contador'      => 'bg-green-100 text-green-700',
                                'celador'       => 'bg-orange-100 text-orange-700',
                                default         => 'bg-slate-100 text-slate-600',
                            };
                            ?>
                            <span class="<?= $rolColor ?> text-xs font-medium px-2.5 py-1 rounded-full capitalize">
                                <?= htmlspecialchars($u['rol']) ?>
                            </span>
                        </td>
                        <td class="px-5 py-4">
                            <?php if ($u['rol'] === 'titular' && $u['torre']): ?>
                            <p class="text-xs font-medium text-dark"><?= htmlspecialchars($u['torre'] . ' – Apto ' . $u['apartamento']) ?></p>
                            <p class="text-xs text-slate-400 mt-0.5 flex items-center gap-2">
                                <?php if (!empty($u['tipo_vehiculo']) && $u['tipo_vehiculo'] !== 'ninguno'): ?>
                                <?php $vIcon = match($u['tipo_vehiculo']) { 'moto' => 'fa-motorcycle', 'ambos' => 'fa-car-side', default => 'fa-car' }; ?>
                                <span><i class="fa-solid <?= $vIcon ?> text-indigo-500"></i>
                                    <?= match($u['tipo_vehiculo']) { 'carro' => 'Carro', 'moto' => 'Moto', 'ambos' => 'Carro+Moto', default => '' } ?>
                                    <?php if (!empty($u['placa_vehiculo'])): ?>
                                    <span class="font-mono text-slate-500">(<?= htmlspecialchars($u['placa_vehiculo']) ?>)</span>
                                    <?php endif; ?>
                                </span>
                                <?php endif; ?>
                                <?php if (!empty($u['dia_cobro'])): ?>
                                <span><i class="fa-solid fa-calendar-day text-slate-400"></i> Día <?= (int)$u['dia_cobro'] ?></span>
                                <?php endif; ?>
                            </p>
                            <?php elseif ($u['rol'] === 'titular'): ?>
                            <span class="text-xs text-red-400 italic">Sin asignar</span>
                            <?php else: ?>
                            <span class="text-slate-300 text-xs">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-4 text-slate-500"><?= htmlspecialchars($u['telefono'] ?? '—') ?></td>
                        <td class="px-5 py-4 text-center">
                            <span class="<?= $u['activo'] ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-500' ?> text-xs font-medium px-2.5 py-1 rounded-full">
                                <?= $u['activo'] ? 'Activo' : 'Inactivo' ?>
                            </span>
                        </td>
                        <td class="px-5 py-4">
                            <div class="flex items-center justify-center gap-2">
                                <button onclick="abrirEditar(<?= htmlspecialchars(json_encode($u)) ?>)"
                                        class="p-1.5 rounded-lg text-slate-400 hover:text-primary hover:bg-primary/10 transition" title="Editar">
                                    <i class="fa-solid fa-pen-to-square"></i>
                                </button>
                                <?php if ($u['id'] !== (int)$_SESSION['usuario_id']): ?>
                                <form method="POST" action="<?= BASE_URL ?>routes/usuarios.php"
                                      onsubmit="return confirm('¿Desactivar este usuario?')">
                                    <input type="hidden" name="action" value="desactivar">
                                    <input type="hidden" name="id"     value="<?= $u['id'] ?>">
                                    <?= Auth::campoCsrf() ?>
                                    <button type="submit"
                                            class="p-1.5 rounded-lg text-slate-400 hover:text-amber-500 hover:bg-amber-50 transition" title="Desactivar">
                                        <i class="fa-solid fa-ban"></i>
                                    </button>
                                </form>
                                <form method="POST" action="<?= BASE_URL ?>routes/usuarios.php"
                                      onsubmit="return confirm('⚠️ ¿Eliminar permanentemente a <?= htmlspecialchars(addslashes($u['nombre'] . ' ' . $u['apellido'])) ?>?\n\nEsta acción no se puede deshacer.\nSolo es posible si el usuario no tiene facturas, tickets ni historial.')">
                                    <input type="hidden" name="action" value="eliminar_definitivo">
                                    <input type="hidden" name="id"     value="<?= $u['id'] ?>">
                                    <?= Auth::campoCsrf() ?>
                                    <button type="submit"
                                            class="p-1.5 rounded-lg text-slate-400 hover:text-red-600 hover:bg-red-50 transition" title="Eliminar permanentemente">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<!-- Modal Crear -->
<div id="modalCrear" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg p-6 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">Nuevo usuario</h3>
            <button onclick="toggleModal('modalCrear')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form method="POST" action="<?= BASE_URL ?>routes/usuarios.php" class="space-y-4" data-modo="crear">
            <input type="hidden" name="action" value="crear">
            <?= Auth::campoCsrf() ?>
            <?php include_once __DIR__ . '/partials/form_usuario.php'; habbit_vista_form_usuario('crear', $roles, $torres, $apartamentos); ?>
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="toggleModal('modalCrear')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50 transition">
                    Cancelar
                </button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition">
                    Crear usuario
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Editar -->
<div id="modalEditar" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg p-6 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark text-lg">Editar usuario</h3>
            <button onclick="toggleModal('modalEditar')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form method="POST" action="<?= BASE_URL ?>routes/usuarios.php" class="space-y-4" data-modo="editar">
            <input type="hidden" name="action" value="actualizar">
            <input type="hidden" name="id"     id="editId">
            <?= Auth::campoCsrf() ?>
            <?php include_once __DIR__ . '/partials/form_usuario.php'; habbit_vista_form_usuario('editar', $roles, $torres, $apartamentos); ?>
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="toggleModal('modalEditar')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm hover:bg-slate-50">
                    Cancelar
                </button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white font-semibold text-sm hover:bg-blue-500 transition">
                    Guardar cambios
                </button>
            </div>
        </form>
    </div>
</div>

<script>
const roles       = <?= json_encode($roles) ?>;
const apartamentos = <?= json_encode($apartamentos) ?>;

function togglePlaca(select) {
    const form = select.closest('form');
    const placaField = form.querySelector('.placa-field');
    if (!placaField) return;
    const tieneVehiculo = select.value !== 'ninguno';
    placaField.style.display = tieneVehiculo ? '' : 'none';
}

function toggleVivienda(select) {
    const rolNombre = (roles.find(r => r.id == select.value)?.nombre ?? '').toLowerCase();
    const form      = select.closest('form');
    const seccion   = form.querySelector('.seccion-vivienda');
    const esTitular = rolNombre === 'titular' || rolNombre === 'residente';
    const esAdmin   = rolNombre === 'administrador';
    const esEditar  = form.dataset.modo === 'editar';
    seccion.style.display = esTitular ? '' : 'none';
    const aptoSelect = seccion.querySelector('[name="apartamento_id"]');
    const diaInput   = seccion.querySelector('[name="dia_cobro"]');
    aptoSelect.required = esTitular && !esEditar;
    if (diaInput) diaInput.required = esTitular && !esEditar;
    if (!esTitular) {
        seccion.querySelector('[name="torre_id"]').value = '';
        aptoSelect.value = '';
        if (diaInput) diaInput.value = '';
    }
    // Teléfono y documento: obligatorios para todos los roles excepto administrador
    const docInput = form.querySelector('[name="documento_identidad"]');
    const telInput = form.querySelector('[name="telefono"]');
    const docAst   = form.querySelector('.asterisco-doc');
    const telAst   = form.querySelector('.asterisco-tel');
    if (docInput) docInput.required = !esAdmin;
    if (telInput) telInput.required = !esAdmin;
    if (docAst)  docAst.style.display  = esAdmin ? 'none' : '';
    if (telAst)  telAst.style.display  = esAdmin ? 'none' : '';
}

function filtrarApartamentos(torreSelect) {
    const torreId   = torreSelect.value;
    const aptoSelect = torreSelect.closest('form').querySelector('[name="apartamento_id"]');
    aptoSelect.querySelectorAll('option[data-torre]').forEach(opt => {
        opt.style.display = (!torreId || opt.dataset.torre === torreId) ? '' : 'none';
    });
    aptoSelect.value = '';
}

function abrirEditar(u) {
    const m = document.getElementById('modalEditar');
    m.querySelector('#editId').value                         = u.id;
    m.querySelector('[name="nombre"]').value                 = u.nombre;
    m.querySelector('[name="apellido"]').value               = u.apellido;
    m.querySelector('[name="email"]').value                  = u.email;
    m.querySelector('[name="telefono"]').value               = u.telefono ?? '';
    m.querySelector('[name="documento_identidad"]').value    = u.documento_identidad ?? '';
    const rolSelect = m.querySelector('[name="rol_id"]');
    rolSelect.value                                          = u.rol_id;
    toggleVivienda(rolSelect);
    m.querySelector('[name="activo"]').value                 = u.activo;
    m.querySelector('[name="password"]').value               = '';
    m.querySelector('[name="torre_id"]').value               = '';
    m.querySelector('[name="apartamento_id"]').value         = '';
    const vehiculoSelect = m.querySelector('[name="tipo_vehiculo"]');
    if (vehiculoSelect) { vehiculoSelect.value = u.tipo_vehiculo ?? 'ninguno'; togglePlaca(vehiculoSelect); }
    const diaInput = m.querySelector('[name="dia_cobro"]');
    if (diaInput) diaInput.value = u.dia_cobro ?? '';
    const placaInput = m.querySelector('[name="placa_vehiculo"]');
    if (placaInput) placaInput.value = u.placa_vehiculo ?? '';
    m.classList.remove('hidden');
}

function filtrarUsuarios() {
    const texto  = (document.getElementById('buscarUsuario')?.value ?? '').toLowerCase().trim();
    const rol    = document.getElementById('filtroRol')?.value ?? '';
    const estado = document.getElementById('filtroEstado')?.value ?? '';
    const filas  = document.querySelectorAll('.fila-usuario');
    let visibles = 0;

    filas.forEach(tr => {
        const coincideTexto  = !texto  || tr.dataset.search.includes(texto);
        const coincideRol    = !rol    || tr.dataset.rol    === rol;
        const coincideEstado = !estado || tr.dataset.estado === estado;
        const mostrar = coincideTexto && coincideRol && coincideEstado;
        tr.style.display = mostrar ? '' : 'none';
        if (mostrar) visibles++;
    });

    const total = filas.length;
    const contador = document.getElementById('contadorUsuarios');
    contador.textContent = visibles === total
        ? `${total} usuario${total !== 1 ? 's' : ''}`
        : `${visibles} de ${total} usuario${total !== 1 ? 's' : ''}`;
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form [name="rol_id"]').forEach(sel => toggleVivienda(sel));
    document.querySelectorAll('form [name="tipo_vehiculo"]').forEach(sel => togglePlaca(sel));
    filtrarUsuarios();
});

['modalCrear','modalEditar'].forEach(id => {
    document.getElementById(id).addEventListener('click', function(e) {
        if (e.target === this) this.classList.add('hidden');
    });
});
</script>

</div></body></html>
