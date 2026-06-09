<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/BaseModel.php';

Auth::requerir(['titular','administrador','contador','celador']);

// Consulta noticias publicadas
class NoticiaModel extends BaseModel {
    public function getPublicadas(): array {
        return $this->query(
            "SELECT n.*, u.nombre AS autor, u.apellido AS autor_apellido
             FROM noticias n JOIN usuarios u ON u.id = n.autor_id
             WHERE n.publicado = 1 ORDER BY n.creado_en DESC LIMIT 30"
        )->fetchAll();
    }
}

$nm       = new NoticiaModel();
$noticias = $nm->getPublicadas();
$pageTitle = 'Noticias – Kabash Retail';

function renderContenidoNoticia(string $texto): string {
    $lines  = explode("\n", $texto);
    $html   = '';
    $inList = false;
    foreach ($lines as $line) {
        $t = trim($line);
        if (str_starts_with($t, '•')) {
            if (!$inList) { $html .= '<ul class="list-disc list-inside space-y-1 mt-2">'; $inList = true; }
            $html .= '<li class="text-slate-600 text-sm">' . htmlspecialchars(ltrim(substr($t, mb_strlen('•')))) . '</li>';
        } else {
            if ($inList) { $html .= '</ul>'; $inList = false; }
            if ($t !== '') $html .= '<p class="text-slate-600 leading-relaxed text-sm">' . htmlspecialchars($t) . '</p>';
        }
    }
    if ($inList) $html .= '</ul>';
    return $html;
}
?>
<?php include __DIR__ . '/../layouts/head.php'; ?>
<?php include __DIR__ . '/../layouts/sidebar.php'; ?>

<main class="p-6 min-h-screen">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-dark">Noticias y Comunicados</h1>
        <p class="text-slate-500">Mantente informado sobre el conjunto.</p>
    </div>

    <?php if (empty($noticias)): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-12 text-center">
        <i class="fa-solid fa-newspaper text-slate-200 text-6xl mb-4"></i>
        <p class="text-slate-500 font-medium">Sin comunicados por el momento</p>
        <p class="text-slate-400 text-sm">La administración publicará noticias aquí.</p>
    </div>
    <?php else: ?>
    <div class="space-y-3 max-w-2xl">
        <?php foreach ($noticias as $i => $n): ?>
        <article class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
            <!-- Cabecera clicable -->
            <button type="button"
                    onclick="toggleNoticia(<?= $i ?>)"
                    class="w-full text-left px-6 py-4 flex items-center justify-between gap-4 hover:bg-slate-50 transition">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-8 h-8 rounded-full bg-primary/15 flex items-center justify-center text-primary font-bold text-sm shrink-0">
                        <?= strtoupper(substr($n['autor'], 0, 1)) ?>
                    </div>
                    <div class="min-w-0">
                        <p class="font-semibold text-dark text-sm truncate"><?= htmlspecialchars($n['titulo']) ?></p>
                        <p class="text-xs text-slate-400">
                            <?= htmlspecialchars($n['autor'] . ' ' . $n['autor_apellido']) ?>
                            · <time><?= date('d \d\e F, Y', strtotime($n['creado_en'])) ?></time>
                        </p>
                    </div>
                </div>
                <i id="ico-<?= $i ?>" class="fa-solid fa-chevron-down text-slate-400 text-xs shrink-0 transition-transform duration-200"></i>
            </button>
            <!-- Cuerpo desplegable -->
            <div id="body-<?= $i ?>" class="hidden">
                <?php if (!empty($n['imagen_url'])): ?>
                <img src="<?= BASE_URL ?>uploads/<?= htmlspecialchars($n['imagen_url']) ?>"
                     alt="Imagen del comunicado"
                     class="w-full max-h-64 object-cover">
                <?php endif; ?>
                <div class="px-6 pb-5 pt-1 space-y-1 border-t border-slate-100">
                    <?= renderContenidoNoticia($n['contenido']) ?>
                </div>
            </div>
        </article>
        <?php endforeach; ?>
    </div>

    <script>
    function toggleNoticia(i) {
        const body = document.getElementById('body-' + i);
        const ico  = document.getElementById('ico-' + i);
        const open = !body.classList.contains('hidden');
        body.classList.toggle('hidden', open);
        ico.style.transform = open ? '' : 'rotate(180deg)';
    }
    </script>
    <?php endif; ?>
</main>

</div></body></html>
