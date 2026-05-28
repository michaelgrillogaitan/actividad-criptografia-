<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/BaseModel.php';

Auth::requerir('administrador');

class ApartamentoModel extends BaseModel {
    public function getTorresConApartamentos(): array {
        $torres = $this->query("SELECT * FROM torres ORDER BY nombre")->fetchAll();
        foreach ($torres as &$t) {
            $t['apartamentos'] = $this->query(
                "SELECT a.*, hp.usuario_id, u.nombre, u.apellido
                 FROM apartamentos a
                 LEFT JOIN historial_propiedad hp ON hp.apartamento_id = a.id AND hp.fecha_fin IS NULL
                 LEFT JOIN usuarios u ON u.id = hp.usuario_id
                 WHERE a.torre_id = ? ORDER BY a.numero",
                [$t['id']]
            )->fetchAll();
        }
        return $torres;
    }
    public function getResidentes(): array {
        return $this->query(
            "SELECT u.id, u.nombre, u.apellido
             FROM usuarios u
             JOIN roles r ON r.id = u.rol_id
             WHERE r.nombre = 'residente' AND u.activo = 1
             ORDER BY u.apellido, u.nombre"
        )->fetchAll();
    }
    public function asignarResidente(int $aptoId, int $usuarioId, string $fechaInicio, int $registradoPor): void {
        $this->query(
            "UPDATE historial_propiedad SET fecha_fin = CURDATE() WHERE apartamento_id = ? AND fecha_fin IS NULL",
            [$aptoId]
        );
        $this->query(
            "INSERT INTO historial_propiedad (usuario_id, apartamento_id, fecha_inicio, registrado_por)
             VALUES (?, ?, ?, ?)",
            [$usuarioId, $aptoId, $fechaInicio, $registradoPor]
        );
    }
    public function desasignarResidente(int $aptoId): void {
        $this->query(
            "UPDATE historial_propiedad SET fecha_fin = CURDATE() WHERE apartamento_id = ? AND fecha_fin IS NULL",
            [$aptoId]
        );
    }
    public function crearTorre(string $nombre, int $pisos, int $aptosPorPiso): void {
        $this->query("INSERT INTO torres (nombre, pisos) VALUES (?, ?)", [$nombre, $pisos]);
        if ($aptosPorPiso < 1) return;
        $torreId = (int) $this->db->lastInsertId();
        for ($piso = 1; $piso <= $pisos; $piso++) {
            for ($apt = 1; $apt <= $aptosPorPiso; $apt++) {
                $numero = $piso . '0' . $apt;
                $this->query(
                    "INSERT IGNORE INTO apartamentos (torre_id, numero) VALUES (?, ?)",
                    [$torreId, $numero]
                );
            }
        }
    }
    public function crearApartamento(int $torreId, string $numero, float $area): void {
        $this->query("INSERT INTO apartamentos (torre_id, numero, area_m2) VALUES (?, ?, ?)",
            [$torreId, $numero, $area]);
    }
}

$am = new ApartamentoModel();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS);

    if ($action === 'crear_torre') {
        $am->crearTorre(
            filter_input(INPUT_POST, 'nombre', FILTER_SANITIZE_SPECIAL_CHARS),
            (int) filter_input(INPUT_POST, 'pisos', FILTER_SANITIZE_NUMBER_INT),
            (int) filter_input(INPUT_POST, 'aptos_por_piso', FILTER_SANITIZE_NUMBER_INT)
        );
    } elseif ($action === 'crear_apto') {
        $am->crearApartamento(
            (int) filter_input(INPUT_POST, 'torre_id', FILTER_SANITIZE_NUMBER_INT),
            filter_input(INPUT_POST, 'numero', FILTER_SANITIZE_SPECIAL_CHARS),
            (float) filter_input(INPUT_POST, 'area', FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION)
        );
    } elseif ($action === 'asignar_residente') {
        $am->asignarResidente(
            (int) filter_input(INPUT_POST, 'apto_id',    FILTER_SANITIZE_NUMBER_INT),
            (int) filter_input(INPUT_POST, 'usuario_id', FILTER_SANITIZE_NUMBER_INT),
            filter_input(INPUT_POST, 'fecha_inicio',  FILTER_SANITIZE_SPECIAL_CHARS),
            (int) ($_SESSION['usuario_id'] ?? 0)
        );
    } elseif ($action === 'desasignar_residente') {
        $am->desasignarResidente(
            (int) filter_input(INPUT_POST, 'apto_id', FILTER_SANITIZE_NUMBER_INT)
        );
    }

    header('Location: apartamentos.php');
    exit;
}

$torres    = $am->getTorresConApartamentos();
$residentes = $am->getResidentes();
$pageTitle = 'Apartamentos – Kabash Retail';
?>
<?php include __DIR__ . '/../layouts/head.php'; ?>
<?php include __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-dark">Torres y Apartamentos</h1>
            <p class="text-slate-500">Mapa físico del conjunto residencial.</p>
        </div>
        <div class="flex gap-2">
            <button onclick="toggleModal('modalTorre')"
                    class="border border-slate-200 text-slate-700 hover:bg-slate-50 px-4 py-2.5 rounded-xl text-sm font-medium transition flex items-center gap-2">
                <i class="fa-solid fa-building-circle-arrow-right"></i> Nueva torre
            </button>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
    <?php foreach ($torres as $torre):
        $ocupados = count(array_filter($torre['apartamentos'], fn($a) => !empty($a['usuario_id'])));
    ?>
    <button onclick="toggleModal('modalTorre_<?= $torre['id'] ?>')"
            class="bg-white rounded-2xl shadow-sm border border-slate-100 p-5 flex items-center justify-between hover:border-primary/40 hover:shadow-md transition text-left w-full group">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-primary/10 flex items-center justify-center group-hover:bg-primary/20 transition">
                <i class="fa-solid fa-building text-primary"></i>
            </div>
            <div>
                <p class="font-bold text-dark"><?= htmlspecialchars($torre['nombre']) ?></p>
                <p class="text-xs text-slate-400"><?= $torre['pisos'] ?> piso(s) · <?= $ocupados ?> ocupados / <?= count($torre['apartamentos']) ?> unidades</p>
            </div>
        </div>
        <span class="bg-primary/10 text-primary text-sm font-bold px-3 py-1.5 rounded-full flex-shrink-0">
            <?= count($torre['apartamentos']) ?>
        </span>
    </button>
    <?php endforeach; ?>
    </div>

    <?php if (empty($torres)): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-12 text-center">
        <i class="fa-solid fa-building text-slate-200 text-6xl mb-4"></i>
        <p class="text-slate-500 font-medium">No hay torres registradas.</p>
        <button onclick="toggleModal('modalTorre')" class="mt-4 text-primary hover:underline text-sm">
            Crear la primera torre →
        </button>
    </div>
    <?php endif; ?>
</main>

<!-- Modal Torre -->
<div id="modalTorre" class="modal-backdrop fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-dark">Nueva torre</h3>
            <button onclick="toggleModal('modalTorre')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <form method="POST" class="space-y-4">
            <input type="hidden" name="action" value="crear_torre">
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1.5">Nombre de la torre *</label>
                <input type="text" name="nombre" required placeholder="Ej: Torre A"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1.5">Número de pisos</label>
                <input type="number" name="pisos" id="torre-pisos" min="1" max="50" value="5" oninput="actualizarPreviewTorre()"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1.5">Apartamentos por piso</label>
                <input type="number" name="aptos_por_piso" id="torre-aptos-piso" min="0" max="20" value="4" oninput="actualizarPreviewTorre()"
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                <p class="text-xs text-slate-400 mt-1">Pon 0 si prefieres crear los apartamentos manualmente.</p>
            </div>
            <div id="torre-preview" class="bg-slate-50 rounded-xl p-3 text-xs text-slate-500 space-y-0.5"></div>
            <div class="flex gap-3">
                <button type="button" onclick="toggleModal('modalTorre')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm">Cancelar</button>
                <button type="submit"
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white text-sm font-semibold hover:bg-blue-500 transition">Crear</button>
            </div>
        </form>
    </div>
</div>

<!-- Modales por torre -->
<?php foreach ($torres as $torre): ?>
<div id="modalTorre_<?= $torre['id'] ?>" class="modal-backdrop fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-3xl p-6 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between mb-5">
            <div>
                <h3 class="font-bold text-dark text-lg">
                    <i class="fa-solid fa-building text-primary mr-2"></i><?= htmlspecialchars($torre['nombre']) ?>
                    <span class="ml-2 bg-primary/10 text-primary text-sm font-bold px-2.5 py-1 rounded-full"><?= count($torre['apartamentos']) ?></span>
                </h3>
                <p class="text-xs text-slate-400"><?= $torre['pisos'] ?> piso(s)</p>
            </div>
            <button onclick="toggleModal('modalTorre_<?= $torre['id'] ?>')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-6 xl:grid-cols-8 gap-2">
            <?php foreach ($torre['apartamentos'] as $a):
                $tieneResidente = !empty($a['usuario_id']);
                $bg = $tieneResidente
                    ? 'bg-primary/10 border-primary/30 hover:bg-primary/20'
                    : 'bg-slate-50 border-slate-200 hover:bg-blue-50 hover:border-primary/30';
                $nombreCompleto = $tieneResidente ? htmlspecialchars($a['nombre'] . ' ' . $a['apellido']) : '';
                $aptoData = json_encode([
                    'id'        => $a['id'],
                    'numero'    => $a['numero'],
                    'torre'     => $torre['nombre'],
                    'usuario_id'=> $a['usuario_id'] ?? '',
                    'nombre'    => $a['nombre'] ?? '',
                    'apellido'  => $a['apellido'] ?? '',
                ]);
            ?>
            <div class="<?= $bg ?> border rounded-xl p-3 text-center cursor-pointer transition"
                 onclick='abrirModalAsignar(<?= $aptoData ?>)'>
                <p class="font-bold text-dark text-sm"><?= htmlspecialchars($a['numero']) ?></p>
                <?php if ($tieneResidente): ?>
                <p class="text-primary text-xs truncate"><?= $nombreCompleto ?></p>
                <?php else: ?>
                <p class="text-slate-400 text-xs">Vacío</p>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <?php if (empty($torre['apartamentos'])): ?>
            <div class="col-span-full text-center py-6 text-slate-400 text-sm">
                <i class="fa-solid fa-door-open text-2xl mb-1 block"></i>Sin apartamentos registrados.
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endforeach; ?>

<!-- Modal Asignar Residente -->
<div id="modalAsignar" class="modal-backdrop fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm p-6">
        <div class="flex items-center justify-between mb-5">
            <div>
                <h3 class="font-bold text-dark">Apartamento <span id="ma-numero"></span></h3>
                <p class="text-xs text-slate-400" id="ma-torre"></p>
            </div>
            <button onclick="toggleModal('modalAsignar')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>

        <!-- Residente actual -->
        <div id="ma-residente-actual" class="hidden mb-4 p-3 rounded-xl bg-primary/10 border border-primary/20">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs text-slate-500 mb-0.5">Residente actual</p>
                    <p class="text-sm font-semibold text-dark" id="ma-nombre-actual"></p>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="desasignar_residente">
                    <input type="hidden" name="apto_id" id="ma-apto-id-desasignar">
                    <button type="submit"
                            class="text-xs text-red-500 hover:text-red-700 border border-red-200 hover:bg-red-50 px-2.5 py-1.5 rounded-lg transition">
                        <i class="fa-solid fa-user-minus mr-1"></i>Retirar
                    </button>
                </form>
            </div>
        </div>

        <!-- Formulario asignar -->
        <form method="POST" class="space-y-4">
            <input type="hidden" name="action" value="asignar_residente">
            <input type="hidden" name="apto_id" id="ma-apto-id">
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1.5">Residente *</label>
                <select name="usuario_id" required
                        class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
                    <option value="">— Seleccionar —</option>
                    <?php foreach ($residentes as $r): ?>
                    <option value="<?= $r['id'] ?>">
                        <?= htmlspecialchars($r['apellido'] . ', ' . $r['nombre']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <?php if (empty($residentes)): ?>
                <p class="text-xs text-slate-400 mt-1">No hay residentes registrados aún.</p>
                <?php endif; ?>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1.5">Fecha de inicio *</label>
                <input type="date" name="fecha_inicio" id="ma-fecha-inicio" required
                       class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-primary/40">
            </div>
            <div class="flex gap-3">
                <button type="button" onclick="toggleModal('modalAsignar')"
                        class="flex-1 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm">Cancelar</button>
                <button type="submit" <?= empty($residentes) ? 'disabled' : '' ?>
                        class="flex-1 py-2.5 rounded-xl bg-primary text-white text-sm font-semibold hover:bg-blue-500 transition disabled:opacity-50">
                    <i class="fa-solid fa-user-plus mr-1"></i>Asignar
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleModal(id) {
    document.getElementById(id).classList.toggle('hidden');
    if (id === 'modalTorre') actualizarPreviewTorre();
}

function actualizarPreviewTorre() {
    const pisos     = parseInt(document.getElementById('torre-pisos').value) || 0;
    const porPiso   = parseInt(document.getElementById('torre-aptos-piso').value) || 0;
    const preview   = document.getElementById('torre-preview');
    if (porPiso === 0 || pisos === 0) { preview.innerHTML = ''; return; }
    const total = pisos * porPiso;
    let html = `<p class="font-medium text-slate-600">Se crearán <strong>${total}</strong> apartamento(s):</p>`;
    for (let p = 1; p <= Math.min(pisos, 3); p++) {
        const aptos = Array.from({length: porPiso}, (_, i) => `<span class="inline-block bg-white border border-slate-200 rounded px-1.5 py-0.5 mr-1 mb-1">${p}0${i + 1}</span>`).join('');
        html += `<div><span class="font-medium">Piso ${p}:</span> ${aptos}</div>`;
    }
    if (pisos > 3) html += `<p class="text-slate-400 italic">… hasta piso ${pisos}</p>`;
    preview.innerHTML = html;
}

document.addEventListener('DOMContentLoaded', actualizarPreviewTorre);
document.addEventListener('click', e => {
    if (e.target.classList.contains('modal-backdrop')) toggleModal(e.target.id);
});

function abrirModalAsignar(data) {
    document.getElementById('ma-numero').textContent        = data.numero;
    document.getElementById('ma-torre').textContent         = data.torre;
    document.getElementById('ma-apto-id').value             = data.id;
    document.getElementById('ma-apto-id-desasignar').value  = data.id;

    document.getElementById('ma-fecha-inicio').value = new Date().toISOString().split('T')[0];

    const bloqueActual = document.getElementById('ma-residente-actual');
    if (data.usuario_id) {
        document.getElementById('ma-nombre-actual').textContent = data.nombre + ' ' + data.apellido;
        bloqueActual.classList.remove('hidden');
    } else {
        bloqueActual.classList.add('hidden');
    }

    toggleModal('modalAsignar');
}
</script>

</div></body></html>
