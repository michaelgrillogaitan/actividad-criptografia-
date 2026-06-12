<?php $pageTitle = 'Acceso denegado'; ?>
<?php include_once __DIR__ . '/../layouts/head.php'; ?>
<div class="min-h-screen flex items-center justify-center">
    <div class="text-center">
        <p class="text-8xl font-black text-slate-100">403</p>
        <h1 class="text-2xl font-bold text-dark -mt-4 mb-2">Acceso denegado</h1>
        <p class="text-slate-500 mb-6">No tienes permisos para ver esta página.</p>
        <a href="<?= BASE_URL ?>" class="bg-primary text-white px-6 py-2.5 rounded-xl hover:bg-blue-500 transition">
            Volver al inicio
        </a>
    </div>
</div>
</body></html>
