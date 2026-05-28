<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../models/BaseModel.php';

Auth::requerir(['residente','administrador','contador','celador']);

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
    <div class="space-y-4 max-w-2xl">
        <?php foreach ($noticias as $n): ?>
        <article class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
            <?php if (!empty($n['imagen_url'])): ?>
            <img src="<?= BASE_URL ?>uploads/<?= htmlspecialchars($n['imagen_url']) ?>"
                 alt="Imagen del comunicado"
                 class="w-full h-64 object-cover">
            <?php endif; ?>
            <div class="p-6">
                <div class="flex items-center gap-2 text-xs text-slate-400 mb-3">
                    <div class="w-6 h-6 rounded-full bg-primary/15 flex items-center justify-center text-primary font-bold text-xs">
                        <?= strtoupper(substr($n['autor'], 0, 1)) ?>
                    </div>
                    <span><?= htmlspecialchars($n['autor'] . ' ' . $n['autor_apellido']) ?></span>
                    <span>·</span>
                    <time><?= date('d \d\e F, Y', strtotime($n['creado_en'])) ?></time>
                </div>
                <h2 class="text-lg font-bold text-dark mb-2"><?= htmlspecialchars($n['titulo']) ?></h2>
                <p class="text-slate-600 leading-relaxed text-sm"><?= nl2br(htmlspecialchars($n['contenido'])) ?></p>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</main>

</div></body></html>
