<?php
require_once __DIR__ . '/../../config/config.php';
$pageTitle = 'Recuperar contraseña – Habbit';
$error   = $_SESSION['error']   ?? null; unset($_SESSION['error']);
$success = $_SESSION['success'] ?? null; unset($_SESSION['success']);

// Paso 2 si hay un código pendiente y vigente (lo deja routes/recuperar.php en la sesión).
$rec = $_SESSION['_rec'] ?? null;
if ($rec && time() > (int) $rec['expira']) { unset($_SESSION['_rec']); $rec = null; }
$minutosRestantes = $rec ? max(1, (int) ceil(((int) $rec['expira'] - time()) / 60)) : 0;

include_once __DIR__ . '/_cabecera.php';
habbit_vista_cabecera_auth($pageTitle);
?>
    <style>
        /* Lo común está en assets/css/auth.css */
        .logo-icon {
            width: 68px;
            height: 68px;
            background: linear-gradient(135deg, #38b6ff 0%, #1ea0f0 100%);
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 16px;
            box-shadow: 0 8px 20px rgba(56,182,255,0.35);
        }
    </style>
    <?= habbit_css_tailwind() ?>

</head>
<body class="login-bg min-h-screen flex items-center justify-center p-4">

    <div class="w-full max-w-md">
        <div class="card-login p-8">

            <!-- Logo -->
            <div class="logo-icon">
                <i class="fa-solid fa-lock-open text-white text-2xl"></i>
            </div>

            <h2 class="text-2xl font-bold text-dark text-center mb-1"><?= $rec ? 'Elige tu nueva contraseña' : '¿Olvidaste tu contraseña?' ?></h2>
            <p class="text-slate-400 text-sm text-center mb-6">
                <?php if ($rec): ?>
                Escribe el código de 6 dígitos que enviamos a <b><?= htmlspecialchars($rec['correo']) ?></b>
                y tu nueva contraseña. El código vence en <?= $minutosRestantes ?> minuto(s).
                <?php else: ?>
                Ingresa tu correo y te enviaremos un código para cambiarla.
                <?php endif; ?>
            </p>

            <?php if ($error): ?>
            <div class="bg-red-50 border border-red-200 text-red-600 rounded-xl px-4 py-3 mb-5 flex items-center gap-2 text-sm">
                <i class="fa-solid fa-circle-exclamation flex-shrink-0"></i>
                <?= htmlspecialchars($error) ?>
            </div>
            <?php endif; ?>

            <?php if ($success): ?>
            <div class="bg-green-50 border border-green-200 text-green-700 rounded-xl px-4 py-3 mb-5 flex items-center gap-2 text-sm">
                <i class="fa-solid fa-circle-check flex-shrink-0"></i>
                <?= htmlspecialchars($success) ?>
            </div>
            <?php endif; ?>

            <?php if ($rec): ?>
            <!-- Paso 2: código + contraseña nueva. La contraseña no cambia hasta confirmar aquí. -->
            <form method="POST" action="<?= BASE_URL ?>routes/recuperar.php" class="space-y-4">
                <?= Auth::campoCsrf() ?>
                <input type="hidden" name="action" value="confirmar">

                <div>
                    <label for="recuperar-codigo" class="block text-sm font-medium text-slate-700 mb-1.5">Código de verificación</label>
                    <div class="relative">
                        <i class="fa-solid fa-key absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                        <input type="text" id="recuperar-codigo" name="codigo" required inputmode="numeric"
                               pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code"
                               class="input-field tracking-[0.4em] font-mono" placeholder="000000">
                    </div>
                </div>
                <div>
                    <label for="recuperar-nueva" class="block text-sm font-medium text-slate-700 mb-1.5">Nueva contraseña</label>
                    <div class="relative">
                        <i class="fa-solid fa-lock absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                        <input type="password" id="recuperar-nueva" name="password_nueva" required minlength="8"
                               autocomplete="new-password" class="input-field" placeholder="Mínimo 8 caracteres">
                    </div>
                </div>
                <div>
                    <label for="recuperar-confirmar" class="block text-sm font-medium text-slate-700 mb-1.5">Repite la nueva contraseña</label>
                    <div class="relative">
                        <i class="fa-solid fa-lock absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                        <input type="password" id="recuperar-confirmar" name="password_confirmar" required minlength="8"
                               autocomplete="new-password" class="input-field" placeholder="Repite la contraseña">
                    </div>
                </div>

                <button type="submit" class="btn-primary mt-2">
                    <i class="fa-solid fa-check text-sm"></i>
                    Cambiar contraseña
                </button>
            </form>
            <p class="text-center mt-4">
                <a href="<?= BASE_URL ?>routes/recuperar.php?action=cancelar" class="text-xs text-slate-400 hover:text-primary">
                    ¿No te llegó el código? Volver a empezar
                </a>
            </p>
            <?php else: ?>
            <!-- Paso 1: pedir el código -->
            <form method="POST" action="<?= BASE_URL ?>routes/recuperar.php" class="space-y-4">
                <?= Auth::campoCsrf() ?>
                <input type="hidden" name="action" value="solicitar">

                <div>
                    <label for="recuperar-email" class="block text-sm font-medium text-slate-700 mb-1.5">
                        Correo electrónico registrado
                    </label>
                    <div class="relative">
                        <i class="fa-solid fa-envelope absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                        <input type="email" id="recuperar-email" name="email" required
                               class="input-field"
                               placeholder="tu@correo.com">
                    </div>
                </div>

                <button type="submit" class="btn-primary mt-2">
                    <i class="fa-solid fa-paper-plane text-sm"></i>
                    Enviar código
                </button>
            </form>
            <?php endif; ?>

            <div class="mt-6 pt-5 border-t border-slate-100 text-center">
                <a href="<?= BASE_URL ?>views/auth/login.php"
                   class="text-sm text-primary hover:underline flex items-center justify-center gap-2">
                    <i class="fa-solid fa-arrow-left text-xs"></i>
                    Volver al inicio de sesión
                </a>
            </div>

            <p class="text-center text-xs text-slate-400 mt-5">
                © <?= date('Y') ?> Habbit · Todos los derechos reservados
            </p>
        </div>
    </div>

</body>
</html>
