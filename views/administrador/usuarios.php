<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/UsuarioModel.php';

Auth::requerir('administrador');

$um           = new UsuarioModel();

// El listado se filtra y se pagina en el servidor (antes llegaban todos los usuarios y se
// filtraba en el navegador: con un conjunto de 1000 la página pesaba 7 MB).
const USUARIOS_POR_PAGINA = 50;
$filtros = [
    'q'      => trim((string) filter_input(INPUT_GET, 'q', FILTER_UNSAFE_RAW)),
    'rol'    => (string) filter_input(INPUT_GET, 'rol', FILTER_SANITIZE_SPECIAL_CHARS),
    'estado' => (string) filter_input(INPUT_GET, 'estado', FILTER_SANITIZE_SPECIAL_CHARS),
];
$listado       = $um->buscarPagina($filtros, (int) filter_input(INPUT_GET, 'pag', FILTER_SANITIZE_NUMBER_INT), USUARIOS_POR_PAGINA);
$usuarios      = $listado['filas'];
$totalUsuarios = $listado['total'];
$paginaActual  = $listado['pagina'];
$totalPaginas  = max(1, (int) ceil($totalUsuarios / USUARIOS_POR_PAGINA));
// Enlace a otra página conservando los filtros
$urlPagina = fn (int $n): string => '?' . http_build_query(array_filter($filtros, fn ($v) => $v !== '') + ['pag' => $n]);
// getTodos() trae u.* y cada fila se vuelca al HTML (json_encode en el botón de editar y en
// la ficha): el hash de la contraseña no tiene por qué salir del servidor.
foreach ($usuarios as &$__u) { unset($__u['password_hash']); }
unset($__u);

// Ficha «Información del usuario» (se abre al hacer clic en una fila): todo lo que hay de
// cada uno, armado aquí una sola vez con consultas agrupadas.
require_once __DIR__ . '/../../models/ParqueaderoModel.php';
$fichaExtra   = $um->getDetallesParaFicha();
$vehiculosMap = (new ParqueaderoModel())->getVehiculosPorUsuario();
$fichas       = [];
foreach ($usuarios as $u) {
    $id  = (int) $u['id'];
    $ant = habbit_sol_antecedentes($id);
    $fichas[$id] = [
        'id'         => $id,
        'nombre'     => $u['nombre'] . ' ' . $u['apellido'],
        'rol'        => $u['rol'],
        'activo'     => (int) $u['activo'] === 1,
        'email'      => $u['email'] ?? '',
        'telefono'   => $u['telefono'] ?? '',
        'documento'  => $u['documento_identidad'] ?? '',
        'creado'     => !empty($u['creado_en']) ? habbit_fecha_es('d \d\e F \d\e Y', $u['creado_en']) : '',
        'notif'      => (int) ($u['notif_noticias'] ?? 1) === 1,
        'unidad'     => !empty($u['torre']) ? $u['torre'] . ' – Apto ' . $u['apartamento'] : '',
        'relacion'   => $u['tipo_relacion'] ?? '',
        'dia_cobro'  => $u['dia_cobro'] ?? null,
        'tipo_vehiculo' => $u['tipo_vehiculo'] ?? 'ninguno',
        'placa'      => $u['placa_vehiculo'] ?? null,
        'vehiculos'  => $vehiculosMap[$id] ?? [],
        'puestos'    => $fichaExtra['puestos'][$id] ?? [],
        'residentes' => $fichaExtra['residentes'][$id] ?? [],
        'cartera'    => $fichaExtra['cartera'][$id] ?? ['pendientes' => 0, 'en_mora' => 0, 'pagadas' => 0, 'deuda' => 0],
        'solicitudes'    => $ant['solicitudes'],
        'llamados'       => $ant['llamados'],
        'llamados_total' => $ant['llamados_total'],
    ];
}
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

    <!-- Buscador y filtros: se aplican en el servidor (el formulario se envía solo al escribir o elegir) -->
    <form method="GET" id="formFiltrosUsuarios" class="flex flex-wrap gap-3 mb-4 items-center">
        <div class="relative flex-1 min-w-[220px]">
            <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
            <input type="search" id="buscarUsuario" name="q" placeholder="Nombre, email, documento, teléfono, torre o apto…"
                   aria-label="Buscar usuario" value="<?= htmlspecialchars($filtros['q']) ?>"
                   class="w-full pl-9 pr-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40 bg-white">
        </div>
        <select id="filtroRol" name="rol" aria-label="Filtrar por rol"
                class="px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40 bg-white">
            <option value="">Todos los roles</option>
            <?php foreach ($roles as $r): ?>
            <option value="<?= htmlspecialchars($r['nombre']) ?>" <?= $filtros['rol'] === $r['nombre'] ? 'selected' : '' ?>><?= ucfirst($r['nombre']) ?></option>
            <?php endforeach; ?>
        </select>
        <select id="filtroEstado" name="estado" aria-label="Filtrar por estado"
                class="px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40 bg-white">
            <option value="">Todos los estados</option>
            <option value="activo"   <?= $filtros['estado'] === 'activo'   ? 'selected' : '' ?>>Activo</option>
            <option value="inactivo" <?= $filtros['estado'] === 'inactivo' ? 'selected' : '' ?>>Inactivo</option>
        </select>
        <span id="contadorUsuarios" class="text-xs text-slate-400 whitespace-nowrap">
            <?= $totalUsuarios ?> usuario<?= $totalUsuarios !== 1 ? 's' : '' ?>
        </span>
    </form>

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
                    <?php // El clic en la fila lo atiende el JS de abajo; con teclado se abre con el botón del nombre. ?>
                    <tr class="hover:bg-slate-50 transition fila-usuario cursor-pointer"
                        data-id="<?= (int) $u['id'] ?>">
                        <td class="px-5 py-4">
                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 rounded-full bg-primary/10 flex items-center justify-center text-primary font-bold text-sm flex-shrink-0">
                                    <?= strtoupper(substr($u['nombre'], 0, 1) . substr($u['apellido'], 0, 1)) ?>
                                </div>
                                <div>
                                    <button type="button" onclick="abrirFichaUsuario(<?= (int) $u['id'] ?>)"
                                            class="font-medium text-dark hover:text-primary text-left transition"
                                            title="Ver toda la información"><?= htmlspecialchars($u['nombre'] . ' ' . $u['apellido']) ?></button>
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
                    <?php if (!$usuarios): ?>
                    <tr><td colspan="7" class="px-5 py-12 text-center text-slate-400">
                        <i class="fa-solid fa-user-slash text-3xl mb-2 block"></i>Ningún usuario coincide con la búsqueda.
                    </td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($totalPaginas > 1):
            $desde = ($paginaActual - 1) * USUARIOS_POR_PAGINA + 1;
            $hasta = min($totalUsuarios, $paginaActual * USUARIOS_POR_PAGINA); ?>
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 border-t border-slate-100 text-xs text-slate-500">
            <span>Mostrando <?= $desde ?>–<?= $hasta ?> de <?= $totalUsuarios ?></span>
            <div class="flex items-center gap-2">
                <?php if ($paginaActual > 1): ?>
                <a href="<?= htmlspecialchars($urlPagina($paginaActual - 1)) ?>" class="px-3 py-1.5 rounded-lg border border-slate-200 hover:bg-slate-50 transition"><i class="fa-solid fa-chevron-left mr-1"></i>Anterior</a>
                <?php endif; ?>
                <span>Página <?= $paginaActual ?> de <?= $totalPaginas ?></span>
                <?php if ($paginaActual < $totalPaginas): ?>
                <a href="<?= htmlspecialchars($urlPagina($paginaActual + 1)) ?>" class="px-3 py-1.5 rounded-lg border border-slate-200 hover:bg-slate-50 transition">Siguiente<i class="fa-solid fa-chevron-right ml-1"></i></a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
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

<!-- Ficha: toda la información de un usuario. La llena abrirFichaUsuario(). -->
<div id="modalFichaUsuario" class="fixed inset-0 bg-black/50 z-50 hidden flex items-start sm:items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl my-auto max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between px-6 py-5 border-b border-slate-100 sticky top-0 bg-white rounded-t-2xl z-10">
            <h3 class="font-bold text-dark text-lg">Información del usuario</h3>
            <button type="button" onclick="cerrarFichaUsuario()" class="text-slate-400 hover:text-slate-600 p-1" aria-label="Cerrar">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <div id="fichaUsuarioContenido" class="px-6 py-5 space-y-5"></div>
    </div>
</div>

<script>
const FICHAS = <?= json_encode($fichas, JSON_UNESCAPED_UNICODE) ?>;

// Ventana con toda la información del usuario. Los bloques de vehículos, parqueadero y
// residentes son los mismos del detalle de apartamento (assets/js/common.js).
function abrirFichaUsuario(id) {
    const u = FICHAS[id];
    if (!u) return;
    const rolClase = { administrador: 'bg-purple-100 text-purple-700', titular: 'bg-blue-100 text-blue-700',
                       contador: 'bg-green-100 text-green-700', celador: 'bg-orange-100 text-orange-700' };
    const iniciales = u.nombre.split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase();
    const titulo = t => `<p class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-2">${t}</p>`;
    const dato   = (icono, etiqueta, valor) => `
            <div class="flex items-start gap-2">
                <i class="fa-solid ${icono} text-slate-300 text-xs mt-1 w-3.5 text-center"></i>
                <div class="min-w-0">
                    <p class="text-sm font-medium text-dark break-words">${valor}</p>
                    <p class="text-[10px] text-slate-400">${etiqueta}</p>
                </div>
            </div>`;
    const esTitular = u.rol === 'titular';
    const relacion  = { propietario: 'Propietario', arrendatario: 'Arrendatario' }[u.relacion] ?? '';

    let html = `
        <div class="flex items-center gap-4">
            <div class="w-14 h-14 rounded-full bg-primary/10 flex items-center justify-center text-primary font-bold text-lg flex-shrink-0">${escHtml(iniciales)}</div>
            <div class="min-w-0">
                <p class="font-bold text-dark text-lg leading-tight">${escHtml(u.nombre)}</p>
                <div class="flex flex-wrap items-center gap-1.5 mt-1">
                    <span class="${rolClase[u.rol] ?? 'bg-slate-100 text-slate-600'} text-xs font-medium px-2.5 py-0.5 rounded-full capitalize">${escHtml(u.rol)}</span>
                    <span class="${u.activo ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-500'} text-xs font-medium px-2.5 py-0.5 rounded-full">${u.activo ? 'Activo' : 'Inactivo'}</span>
                    <span class="text-xs text-slate-400">#${u.id}</span>
                </div>
            </div>
        </div>

        <div>
            ${titulo('Datos de contacto')}
            <div class="bg-slate-50 rounded-xl p-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
                ${dato('fa-envelope', 'Correo', escHtml(u.email || '—'))}
                ${dato('fa-phone', 'Teléfono', escHtml(u.telefono || '—'))}
                ${dato('fa-id-card', 'Documento', escHtml(u.documento || '—'))}
                ${dato('fa-calendar-plus', 'Registrado', escHtml(u.creado || '—'))}
            </div>
        </div>`;

    if (esTitular) {
        const c = u.cartera;
        const debe = c.pendientes + c.en_mora;
        html += `
        <div>
            ${titulo('Vivienda')}
            <div class="bg-slate-50 rounded-xl p-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
                ${dato('fa-building', 'Unidad', u.unidad ? escHtml(u.unidad) : '<span class="text-red-500">Sin asignar</span>')}
                ${dato('fa-key', 'Tipo de relación', escHtml(relacion || '—'))}
                ${dato('fa-calendar-day', 'Día de cobro', u.dia_cobro ? 'Día ' + escHtml(u.dia_cobro) : '—')}
                ${dato('fa-bell', 'Avisos de noticias por correo', u.notif ? 'Activados' : 'Desactivados')}
            </div>
        </div>
        <div>
            ${titulo('Vehículos')}
            <div class="bg-slate-50 rounded-xl px-4 pb-4 pt-2">${htmlVehiculosTitular({ ...u, dia_cobro: null })}</div>
        </div>
        <div>
            ${titulo('Parqueadero asignado')}
            ${htmlParqueaderoApto(u.puestos, true)}
        </div>
        <div>
            ${titulo('Residentes del hogar' + (u.residentes.length ? ' (' + u.residentes.length + ')' : ''))}
            ${htmlResidentesHogar(u.residentes, true)}
        </div>
        <div>
            ${titulo('Cartera')}
            <div class="${debe > 0 ? 'bg-red-50 border border-red-200' : 'bg-green-50 border border-green-200'} rounded-xl p-4 grid grid-cols-2 sm:grid-cols-4 gap-3 text-center">
                <div><p class="text-lg font-black ${debe > 0 ? 'text-red-700' : 'text-green-700'}">${fmt(c.deuda)}</p><p class="text-[10px] text-slate-500">Saldo pendiente</p></div>
                <div><p class="text-lg font-black text-dark">${c.pendientes}</p><p class="text-[10px] text-slate-500">Pendientes</p></div>
                <div><p class="text-lg font-black ${c.en_mora > 0 ? 'text-red-700' : 'text-dark'}">${c.en_mora}</p><p class="text-[10px] text-slate-500">En mora</p></div>
                <div><p class="text-lg font-black text-dark">${c.pagadas}</p><p class="text-[10px] text-slate-500">Pagadas</p></div>
            </div>
        </div>`;
    }

    const retirados = u.llamados_total - u.llamados;
    html += `
        <div>
            ${titulo('Antecedentes')}
            <div class="bg-slate-50 rounded-xl p-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
                ${dato('fa-ticket', 'Solicitudes radicadas en total', u.solicitudes)}
                ${esTitular ? dato(u.llamados > 0 ? 'fa-triangle-exclamation text-red-400' : 'fa-shield-halved text-green-400',
                    'Llamados de atención' + (retirados > 0 ? ' · ' + retirados + ' retirado(s)' : ''),
                    u.llamados > 0 ? `<span class="text-red-600">${u.llamados} vigente(s)</span>` : 'Sin llamados vigentes') : ''}
            </div>
        </div>`;

    document.getElementById('fichaUsuarioContenido').innerHTML = html;
    const modal = document.getElementById('modalFichaUsuario');
    modal.classList.remove('hidden');
    modal.querySelector('.overflow-y-auto').scrollTop = 0;
    document.body.style.overflow = 'hidden';
}
function cerrarFichaUsuario() {
    document.getElementById('modalFichaUsuario').classList.add('hidden');
    document.body.style.overflow = '';
}
// Clic en cualquier parte de la fila (menos en sus botones y formularios), fondo y Esc.
document.addEventListener('click', e => {
    if (e.target.id === 'modalFichaUsuario') { cerrarFichaUsuario(); return; }
    const fila = e.target.closest?.('tr.fila-usuario');
    if (!fila || e.target.closest('button, a, input, select, textarea, label, form')) return;
    abrirFichaUsuario(fila.dataset.id);
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') cerrarFichaUsuario(); });

const roles       = <?= json_encode($roles) ?>;
// [id, torre_id, número] de cada apartamento: con eso filtrarApartamentos() arma el <select>.
const apartamentos = <?= json_encode(array_map(fn ($a) => [(int) $a['id'], (int) $a['torre_id'], $a['numero']], $apartamentos)) ?>;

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

// Rehace las opciones del <select> de apartamentos con los de la torre elegida (se
// reconstruyen en vez de ocultar <option> con CSS, que varios navegadores ignoran).
function filtrarApartamentos(torreSelect) {
    const torreId    = Number(torreSelect.value);
    const aptoSelect = torreSelect.closest('form').querySelector('[name="apartamento_id"]');
    const opciones   = apartamentos.filter(([, torre]) => torre === torreId)
        .map(([id, , numero]) => `<option value="${id}">Apto ${escHtml(numero)}</option>`).join('');
    aptoSelect.innerHTML = `<option value="">${torreId ? '— Selecciona apartamento —' : '— Elige primero la torre —'}</option>` + opciones;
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
    filtrarApartamentos(m.querySelector('[name="torre_id"]'));
    const vehiculoSelect = m.querySelector('[name="tipo_vehiculo"]');
    if (vehiculoSelect) { vehiculoSelect.value = u.tipo_vehiculo ?? 'ninguno'; togglePlaca(vehiculoSelect); }
    const diaInput = m.querySelector('[name="dia_cobro"]');
    if (diaInput) diaInput.value = u.dia_cobro ?? '';
    const placaInput = m.querySelector('[name="placa_vehiculo"]');
    if (placaInput) placaInput.value = u.placa_vehiculo ?? '';
    m.classList.remove('hidden');
}

// Los filtros se aplican en el servidor: al escribir (con una pausa) o al cambiar un
// desplegable se envía el formulario, que vuelve a la página 1.
(function () {
    const form = document.getElementById('formFiltrosUsuarios');
    if (!form) return;
    let espera;
    document.getElementById('buscarUsuario').addEventListener('input', () => {
        clearTimeout(espera);
        espera = setTimeout(() => form.requestSubmit(), 450);
    });
    form.querySelectorAll('select').forEach(sel => sel.addEventListener('change', () => form.requestSubmit()));
})();

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form [name="rol_id"]').forEach(sel => toggleVivienda(sel));
    document.querySelectorAll('form [name="tipo_vehiculo"]').forEach(sel => togglePlaca(sel));
    // Tras buscar, el cursor vuelve al buscador (al final del texto) para seguir escribiendo.
    const buscador = document.getElementById('buscarUsuario');
    if (buscador && buscador.value) { buscador.focus(); buscador.setSelectionRange(buscador.value.length, buscador.value.length); }
});

['modalCrear','modalEditar'].forEach(id => {
    document.getElementById(id).addEventListener('click', function(e) {
        if (e.target === this) this.classList.add('hidden');
    });
});
</script>

</div></body></html>
