<?php
require_once __DIR__ . '/../../config/config.php';
$pageTitle    = 'Iniciar Sesión – Kabash Retail';
$ocultarFooter = true;
?>
<?php include __DIR__ . '/../layouts/head.php'; ?>

<div class="min-h-screen flex">
    <!-- Panel izquierdo decorativo -->
    <div class="hidden lg:flex w-1/2 bg-dark flex-col justify-center items-center relative overflow-hidden">
        <div class="absolute inset-0 opacity-20"
             style="background: radial-gradient(circle at 60% 40%, #38b6ff 0%, transparent 60%),
                                radial-gradient(circle at 20% 80%, #3bc155 0%, transparent 50%);">
        </div>
        <div class="relative z-10 text-center px-12">
            <div class="w-20 h-20 rounded-2xl bg-primary/20 border border-primary/30 flex items-center justify-center mx-auto mb-6">
                <i class="fa-solid fa-building text-primary text-4xl"></i>
            </div>
            <h1 class="text-white text-4xl font-bold mb-3">Kabash Retail</h1>
            <p class="text-slate-400 text-lg">Plataforma de gestión para conjuntos residenciales</p>

            <div class="grid grid-cols-3 gap-4 mt-12">
                <div class="bg-white/5 rounded-xl p-4 border border-white/10">
                    <i class="fa-solid fa-users text-primary text-2xl mb-2"></i>
                    <p class="text-white text-sm font-medium">Residentes</p>
                </div>
                <div class="bg-white/5 rounded-xl p-4 border border-white/10">
                    <i class="fa-solid fa-file-invoice-dollar text-success text-2xl mb-2"></i>
                    <p class="text-white text-sm font-medium">Pagos</p>
                </div>
                <div class="bg-white/5 rounded-xl p-4 border border-white/10">
                    <i class="fa-solid fa-ticket text-warning text-2xl mb-2"></i>
                    <p class="text-white text-sm font-medium">Tickets</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Formulario -->
    <div class="flex-1 flex items-center justify-center p-8 bg-slate-50">
        <div class="w-full max-w-md">
            <div class="lg:hidden flex items-center gap-3 mb-8">
                <div class="w-10 h-10 rounded-xl bg-primary flex items-center justify-center">
                    <i class="fa-solid fa-building text-white"></i>
                </div>
                <span class="text-xl font-bold text-dark">Kabash Retail</span>
            </div>

            <h2 class="text-3xl font-bold text-dark mb-2">Bienvenido</h2>
            <p class="text-slate-500 mb-8">Ingresa tus credenciales para continuar</p>

            <?php if (!empty($error)): ?>
            <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 mb-6 flex items-center gap-3">
                <i class="fa-solid fa-circle-exclamation"></i>
                <?= htmlspecialchars($error) ?>
            </div>
            <?php endif; ?>

            <form method="POST" action="<?= BASE_URL ?>routes/auth.php" class="space-y-5">
                <input type="hidden" name="action" value="login">
                <?= Auth::campoCsrf() ?>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">
                        Correo electrónico
                    </label>
                    <div class="relative">
                        <i class="fa-solid fa-envelope absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
                        <input type="email" name="email" required
                               class="w-full pl-10 pr-4 py-3 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary bg-white transition"
                               placeholder="admin@kabash.com"
                               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">
                        Contraseña
                    </label>
                    <div class="relative">
                        <i class="fa-solid fa-lock absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
                        <input type="password" name="password" id="password" required
                               class="w-full pl-10 pr-12 py-3 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary bg-white transition"
                               placeholder="••••••••">
                        <button type="button" onclick="togglePass()"
                                class="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                            <i id="eyeIcon" class="fa-solid fa-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit"
                        class="w-full bg-primary hover:bg-blue-500 text-white font-semibold py-3 rounded-xl transition-colors shadow-lg shadow-primary/30">
                    Ingresar al sistema
                </button>
            </form>

            <p class="text-center text-sm text-slate-400 mt-8">
                © <?= date('Y') ?> Kabash Retail · Todos los derechos reservados
            </p>
        </div>
    </div>
</div>

<script>
function togglePass() {
    const inp  = document.getElementById('password');
    const icon = document.getElementById('eyeIcon');
    inp.type   = inp.type === 'password' ? 'text' : 'password';
    icon.classList.toggle('fa-eye');
    icon.classList.toggle('fa-eye-slash');
}
</script>
</body>
</html>
