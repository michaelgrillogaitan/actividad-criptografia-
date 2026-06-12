<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../models/UsuarioModel.php';
require_once __DIR__ . '/../models/ParqueaderoModel.php';

Auth::requerir(['titular', 'administrador', 'contador', 'celador']);

$um      = new UsuarioModel();
$userId  = (int) $_SESSION['usuario_id'];
$usuario = $um->getById($userId);
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';

    if ($action === 'datos') {
        $nombre   = trim(filter_input(INPUT_POST, 'nombre',              FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $apellido = trim(filter_input(INPUT_POST, 'apellido',            FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $email    = trim(filter_input(INPUT_POST, 'email',               FILTER_SANITIZE_EMAIL)         ?? '');
        $telefono = trim(filter_input(INPUT_POST, 'telefono',            FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
        $doc      = trim(filter_input(INPUT_POST, 'documento_identidad', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');

        if (!$nombre || !$apellido || !$email || !$doc) {
            $errores[] = 'Todos los campos son obligatorios.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errores[] = 'El correo electrónico no es válido.';
        } else {
            $existente = $um->getByEmail($email);
            if ($existente && (int)$existente['id'] !== $userId) {
                $errores[] = 'Ese correo ya está en uso por otra cuenta.';
            } else {
                $um->actualizarPerfil($userId, compact('nombre', 'apellido', 'email', 'telefono') + ['documento_identidad' => $doc]);
                $_SESSION['usuario_nombre'] = $nombre . ' ' . $apellido;
                $_SESSION['success'] = 'Datos actualizados correctamente.';
                header('Location: ' . BASE_URL . 'views/perfil.php');
                exit;
            }
        }

    } elseif ($action === 'vehiculo') {
        $tipo  = filter_input(INPUT_POST, 'tipo_vehiculo', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'ninguno';
        $placa = filter_input(INPUT_POST, 'placa_vehiculo', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
        $pm    = new ParqueaderoModel();
        $pm->actualizarTipoVehiculo($userId, $tipo);
        $pm->actualizarPlacaVehiculo($userId, $placa ?: null);
        $_SESSION['success'] = 'Información de vehículo actualizada.';
        header('Location: ' . BASE_URL . 'views/perfil.php');
        exit;

    } elseif ($action === 'password') {
        $actual    = $_POST['password_actual']    ?? '';
        $nueva     = $_POST['password_nueva']     ?? '';
        $confirmar = $_POST['password_confirmar'] ?? '';

        if (!$actual || !$nueva || !$confirmar) {
            $errores[] = 'Todos los campos de contraseña son obligatorios.';
        } elseif (!password_verify($actual, $usuario['password_hash'])) {
            $errores[] = 'La contraseña actual no es correcta.';
        } elseif ($nueva !== $confirmar) {
            $errores[] = 'La nueva contraseña y su confirmación no coinciden.';
        } elseif (strlen($nueva) < 8) {
            $errores[] = 'La nueva contraseña debe tener al menos 8 caracteres.';
        } else {
            $um->actualizarPerfil($userId, ['password' => $nueva]);
            $_SESSION['success'] = 'Contraseña actualizada correctamente.';
            header('Location: ' . BASE_URL . 'views/perfil.php');
            exit;
        }
    }

    $usuario = $um->getById($userId);
}

$pageTitle = 'Mi Perfil – Kabash Retail';
?>
<?php include_once __DIR__ . '/layouts/head.php'; ?>
<?php include_once __DIR__ . '/layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">

    <div class="mb-6">
        <h1 class="text-2xl font-bold text-dark">Mi Perfil</h1>
        <p class="text-slate-500">Actualiza tus datos personales y contraseña.</p>
    </div>

    <?php if (!empty($_SESSION['success'])): ?>
    <div class="bg-green-50 border border-green-200 text-green-700 rounded-xl px-4 py-3 mb-5 flex items-center gap-2">
        <i class="fa-solid fa-circle-check"></i>
        <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($errores)): ?>
    <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 mb-5 space-y-1">
        <?php foreach ($errores as $e): ?>
        <p class="flex items-center gap-2"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($e) ?></p>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        <!-- Datos personales -->
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6">
            <div class="flex items-center gap-3 mb-5">
                <div class="w-10 h-10 rounded-xl bg-primary/10 flex items-center justify-center">
                    <i class="fa-solid fa-id-card text-primary"></i>
                </div>
                <div>
                    <h2 class="font-semibold text-dark text-sm">Datos personales</h2>
                    <p class="text-xs text-slate-400">Nombre, correo y documento</p>
                </div>
            </div>

            <form method="POST" class="space-y-4">
                <input type="hidden" name="action" value="datos">
                <?= Auth::campoCsrf() ?>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Nombre *</label>
                        <input type="text" name="nombre" required maxlength="80"
                               value="<?= htmlspecialchars($usuario['nombre']) ?>"
                               class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Apellido *</label>
                        <input type="text" name="apellido" required maxlength="80"
                               value="<?= htmlspecialchars($usuario['apellido']) ?>"
                               class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Correo electrónico *</label>
                    <input type="email" name="email" required maxlength="120"
                           value="<?= htmlspecialchars($usuario['email']) ?>"
                           class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Teléfono</label>
                        <input type="tel" name="telefono" maxlength="20"
                               value="<?= htmlspecialchars($usuario['telefono'] ?? '') ?>"
                               placeholder="Ej: 3001234567"
                               class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Documento de identidad *</label>
                        <input type="text" name="documento_identidad" required maxlength="20"
                               value="<?= htmlspecialchars($usuario['documento_identidad']) ?>"
                               class="w-full px-3 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    </div>
                </div>

                <button type="submit"
                        class="w-full py-2.5 rounded-xl bg-primary hover:bg-blue-500 text-white font-semibold text-sm transition">
                    <i class="fa-solid fa-floppy-disk mr-2"></i>Guardar cambios
                </button>
            </form>
        </div>

        <!-- Cambio de contraseña -->
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6">
            <div class="flex items-center gap-3 mb-5">
                <div class="w-10 h-10 rounded-xl bg-warning/10 flex items-center justify-center">
                    <i class="fa-solid fa-lock text-warning"></i>
                </div>
                <div>
                    <h2 class="font-semibold text-dark text-sm">Cambiar contraseña</h2>
                    <p class="text-xs text-slate-400">Mínimo 8 caracteres</p>
                </div>
            </div>

            <form method="POST" class="space-y-4">
                <input type="hidden" name="action" value="password">
                <?= Auth::campoCsrf() ?>

                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Contraseña actual *</label>
                    <div class="relative">
                        <input type="password" name="password_actual" id="pwActual" required
                               class="w-full px-3 py-2.5 pr-10 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-warning/40">
                        <button type="button" onclick="togglePw('pwActual', this)"
                                class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                            <i class="fa-solid fa-eye text-sm"></i>
                        </button>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Nueva contraseña *</label>
                    <div class="relative">
                        <input type="password" name="password_nueva" id="pwNueva" required minlength="8"
                               class="w-full px-3 py-2.5 pr-10 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-warning/40">
                        <button type="button" onclick="togglePw('pwNueva', this)"
                                class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                            <i class="fa-solid fa-eye text-sm"></i>
                        </button>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Confirmar nueva contraseña *</label>
                    <div class="relative">
                        <input type="password" name="password_confirmar" id="pwConfirmar" required minlength="8"
                               class="w-full px-3 py-2.5 pr-10 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-warning/40">
                        <button type="button" onclick="togglePw('pwConfirmar', this)"
                                class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                            <i class="fa-solid fa-eye text-sm"></i>
                        </button>
                    </div>
                </div>

                <button type="submit"
                        class="w-full py-2.5 rounded-xl bg-warning hover:bg-amber-500 text-white font-semibold text-sm transition">
                    <i class="fa-solid fa-key mr-2"></i>Cambiar contraseña
                </button>
            </form>
        </div>

    </div>

    <!-- ── Apariencia / Tema ───────────────────────────────────────────── -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6 mt-6">
        <div class="flex items-center gap-3 mb-5">
            <div class="w-10 h-10 rounded-xl bg-slate-100 flex items-center justify-center">
                <i class="fa-solid fa-palette text-slate-500"></i>
            </div>
            <div>
                <h2 class="font-semibold text-dark text-sm">Apariencia</h2>
                <p class="text-xs text-slate-400">Elige el tema visual de la plataforma</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4" id="temaGrid">

            <!-- Claro -->
            <button type="button" onclick="elegirTema('claro')" id="tema-claro"
                    class="tema-btn flex flex-col items-center gap-3 border-2 rounded-2xl p-5 cursor-pointer transition text-left">
                <!-- Preview -->
                <div class="w-full rounded-xl overflow-hidden border border-slate-200" style="height:80px;background:#f8fafc">
                    <div class="flex h-full">
                        <div class="w-1/4 h-full" style="background:#E3F0FC"></div>
                        <div class="flex-1 p-2 space-y-1.5">
                            <div class="h-2.5 rounded-full" style="background:#38b6ff;width:60%"></div>
                            <div class="h-2 rounded-full bg-slate-200 w-full"></div>
                            <div class="h-2 rounded-full bg-slate-200" style="width:80%"></div>
                            <div class="mt-2 h-6 rounded-lg" style="background:#38b6ff;width:50%"></div>
                        </div>
                    </div>
                </div>
                <div class="text-center w-full">
                    <p class="text-sm font-bold text-dark">Claro</p>
                    <p class="text-xs text-slate-400 mt-0.5">Tema de día, fondo blanco</p>
                </div>
            </button>

            <!-- Oscuro -->
            <button type="button" onclick="elegirTema('oscuro')" id="tema-oscuro"
                    class="tema-btn flex flex-col items-center gap-3 border-2 rounded-2xl p-5 cursor-pointer transition text-left">
                <!-- Preview -->
                <div class="w-full rounded-xl overflow-hidden border border-slate-700" style="height:80px;background:#0f172a">
                    <div class="flex h-full">
                        <div class="w-1/4 h-full" style="background:#111c2d"></div>
                        <div class="flex-1 p-2 space-y-1.5">
                            <div class="h-2.5 rounded-full" style="background:#38b6ff;width:60%"></div>
                            <div class="h-2 rounded-full" style="background:#1e293b;width:100%"></div>
                            <div class="h-2 rounded-full" style="background:#1e293b;width:80%"></div>
                            <div class="mt-2 h-6 rounded-lg" style="background:#38b6ff;width:50%"></div>
                        </div>
                    </div>
                </div>
                <div class="text-center w-full">
                    <p class="text-sm font-bold text-dark">Oscuro</p>
                    <p class="text-xs text-slate-400 mt-0.5">Tema nocturno, reduce fatiga visual</p>
                </div>
            </button>

            <!-- Horario -->
            <button type="button" onclick="elegirTema('horario')" id="tema-horario"
                    class="tema-btn flex flex-col items-center gap-3 border-2 rounded-2xl p-5 cursor-pointer transition text-left">
                <!-- Preview combinado -->
                <div class="w-full rounded-xl overflow-hidden border border-slate-200" style="height:80px">
                    <div class="flex h-full">
                        <!-- Mitad día -->
                        <div class="flex-1 flex" style="background:#f8fafc">
                            <div class="w-1/3 h-full" style="background:#E3F0FC"></div>
                            <div class="flex-1 p-1.5 space-y-1">
                                <div class="h-2 rounded-full" style="background:#38b6ff;width:70%"></div>
                                <div class="h-1.5 rounded-full bg-slate-200 w-full"></div>
                                <div class="h-4 rounded-lg mt-1" style="background:#38b6ff;width:60%"></div>
                            </div>
                        </div>
                        <!-- Divisor -->
                        <div class="w-px" style="background:linear-gradient(to bottom,#94a3b8,#1e293b)"></div>
                        <!-- Mitad noche -->
                        <div class="flex-1 flex" style="background:#0f172a">
                            <div class="w-1/3 h-full" style="background:#111c2d"></div>
                            <div class="flex-1 p-1.5 space-y-1">
                                <div class="h-2 rounded-full" style="background:#38b6ff;width:70%"></div>
                                <div class="h-1.5 rounded-full" style="background:#1e293b;width:100%"></div>
                                <div class="h-4 rounded-lg mt-1" style="background:#38b6ff;width:60%"></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="text-center w-full">
                    <p class="text-sm font-bold text-dark">Automático</p>
                    <p class="text-xs text-slate-400 mt-0.5">Claro 6am–6pm · Oscuro 6pm–6am</p>
                </div>
            </button>
        </div>

        <!-- Indicador del tema activo -->
        <p class="text-xs text-slate-400 mt-4 text-center" id="temaIndicador"></p>
    </div>

    <?php if (($_SESSION['usuario_rol'] ?? '') === 'titular'): ?>
    <?php $tipoVehiculo = $usuario['tipo_vehiculo'] ?? 'ninguno'; ?>
    <!-- Vehículo (solo titulares) -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6 mt-6">
        <div class="flex items-center gap-3 mb-5">
            <div class="w-10 h-10 rounded-xl bg-indigo-50 flex items-center justify-center">
                <i class="fa-solid fa-car text-indigo-500"></i>
            </div>
            <div>
                <h2 class="font-semibold text-dark text-sm">Mi vehículo</h2>
                <p class="text-xs text-slate-400">Declara si tienes carro, moto o ambos. Esto determina tu participación en el sorteo de parqueaderos.</p>
            </div>
        </div>
        <form method="POST" class="space-y-4">
            <input type="hidden" name="action" value="vehiculo">
            <?= Auth::campoCsrf() ?>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3" id="tipoVehiculoGrid">
                <?php
                $opciones = [
                    'ninguno' => ['label' => 'Sin vehículo', 'icon' => 'fa-ban',        'color' => 'slate'],
                    'carro'   => ['label' => 'Solo carro',   'icon' => 'fa-car',         'color' => 'blue'],
                    'moto'    => ['label' => 'Solo moto',    'icon' => 'fa-motorcycle',  'color' => 'indigo'],
                    'ambos'   => ['label' => 'Carro y moto', 'icon' => 'fa-car-side',    'color' => 'purple'],
                ];
                foreach ($opciones as $val => $op):
                    $activo = $tipoVehiculo === $val;
                ?>
                <label class="flex flex-col items-center gap-2 border-2 rounded-xl px-3 py-4 cursor-pointer transition
                              <?= $activo ? "border-{$op['color']}-500 bg-{$op['color']}-50" : 'border-slate-200 hover:border-slate-300' ?>">
                    <input type="radio" name="tipo_vehiculo" value="<?= $val ?>" <?= $activo ? 'checked' : '' ?>
                           onchange="togglePlacaPerfil(this.value)" class="hidden">
                    <i class="fa-solid <?= $op['icon'] ?> text-xl <?= $activo ? "text-{$op['color']}-500" : 'text-slate-300' ?>"></i>
                    <span class="text-xs font-medium text-center <?= $activo ? "text-{$op['color']}-700" : 'text-slate-500' ?>"><?= $op['label'] ?></span>
                </label>
                <?php endforeach; ?>
            </div>
            <!-- Campo placa -->
            <div id="placaPerfilField" class="<?= $tipoVehiculo === 'ninguno' ? 'hidden' : '' ?>">
                <label class="block text-sm font-medium text-slate-700 mb-1.5">Placa del vehículo</label>
                <input type="text" name="placa_vehiculo" id="placaPerfilInput"
                       value="<?= htmlspecialchars($usuario['placa_vehiculo'] ?? '') ?>"
                       maxlength="10" placeholder="Ej: ABC123"
                       style="text-transform:uppercase"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40 uppercase">
            </div>
            <button type="submit"
                    class="w-full py-2.5 rounded-xl bg-indigo-500 hover:bg-indigo-600 text-white font-semibold text-sm transition">
                <i class="fa-solid fa-floppy-disk mr-2"></i>Guardar vehículo
            </button>
        </form>
    </div>
    <?php endif; ?>

</main>

<script>
// ── Selector de tema ────────────────────────────────────────────────────
var TEMAS = {
    claro:   { label: 'Tema Claro activo', border: 'border-primary', text: 'text-primary', bg: 'bg-primary/5' },
    oscuro:  { label: 'Tema Oscuro activo', border: 'border-slate-600', text: 'text-slate-300', bg: 'bg-slate-800/10' },
    horario: { label: 'Automático activo — cambia a las 6:00 am / 6:00 pm', border: 'border-indigo-400', text: 'text-indigo-500', bg: 'bg-indigo-50/40' },
};

function marcarTema(tema) {
    document.querySelectorAll('.tema-btn').forEach(function(btn) {
        btn.classList.remove('border-primary','border-slate-600','border-indigo-400',
                            'bg-primary\/5','bg-slate-800\/10','bg-indigo-50\/40');
        btn.classList.add('border-slate-200');
    });
    var btn = document.getElementById('tema-' + tema);
    if (!btn) return;
    btn.classList.remove('border-slate-200');
    var cfg = TEMAS[tema];
    btn.classList.add(cfg.border, cfg.bg);
    var ind = document.getElementById('temaIndicador');
    if (ind) ind.textContent = '✓ ' + cfg.label;
}

function elegirTema(tema) {
    window.KabashTema.aplicar(tema);
    marcarTema(tema);
    // Si cambia de horario a otro, limpia el intervalo
    if (tema !== 'horario' && window._temaInterval) {
        clearInterval(window._temaInterval);
        window._temaInterval = null;
    }
    if (tema === 'horario') {
        if (window._temaInterval) clearInterval(window._temaInterval);
        window._temaInterval = setInterval(function() {
            window.KabashTema.aplicar('horario');
        }, 60000);
    }
}

document.addEventListener('DOMContentLoaded', function() {
    var tema = localStorage.getItem('kabash_tema') || 'claro';
    marcarTema(tema);
});

// ── Vehículo ────────────────────────────────────────────────────────────
function togglePlacaPerfil(tipo) {
    const field = document.getElementById('placaPerfilField');
    field.classList.toggle('hidden', tipo === 'ninguno');
    if (tipo === 'ninguno') document.getElementById('placaPerfilInput').value = '';
}

function togglePw(inputId, btn) {
    const input = document.getElementById(inputId);
    const icon  = btn.querySelector('i');
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.replace('fa-eye', 'fa-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.replace('fa-eye-slash', 'fa-eye');
    }
}
</script>

</div></body></html>
