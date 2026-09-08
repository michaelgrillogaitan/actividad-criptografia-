<?php
require_once __DIR__ . '/../../config/config.php';

// Solo accesible si hay una sesión 2FA pendiente
if (empty($_SESSION['_2fa_usuario_id'])) {
    header('Location: ' . BASE_URL . 'views/auth/login.php');
    exit;
}

$error   = $_SESSION['_2fa_error']   ?? ($error   ?? ''); unset($_SESSION['_2fa_error']);
$success = $_SESSION['_2fa_success'] ?? ($success ?? ''); unset($_SESSION['_2fa_success']);

// Mostrar email parcialmente oculto: t***@gmail.com
$emailCompleto = $_SESSION['_2fa_email'] ?? '';
$partes        = explode('@', $emailCompleto);
$usuario2fa    = $partes[0] ?? '';
$dominio2fa    = $partes[1] ?? '';
$emailOculto   = substr($usuario2fa, 0, 2) . str_repeat('*', max(strlen($usuario2fa) - 2, 3)) . '@' . $dominio2fa;

// Tiempo restante
$segsRestantes = max(0, (int)($_SESSION['_2fa_expira'] ?? 0) - time());

$pageTitle = 'Verificación de acceso – Habbit';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/logos/FAVICON.png?v=2">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#38b6ff',
                        success: '#3bc155',
                        danger:  '#ef4444',
                        warning: '#f59e0b',
                        dark:    '#1e293b',
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"
          integrity="sha512-Avb2QiuDEEvB4bZJYdft2mNjVShBftLdPG8FJ0V7irTLQ8Uo0qcPxh4Plq7G5tGm0rU+1SPhVotteLpBERwTkw=="
          crossorigin="anonymous" referrerpolicy="no-referrer">
    <style>
        body { font-family: 'Segoe UI', system-ui, sans-serif; }
        .login-bg { background: linear-gradient(135deg, #e8f4fd 0%, #f0f8ff 40%, #e8f6f0 100%); }
        .card-login {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(56,182,255,0.15), 0 4px 20px rgba(0,0,0,0.08);
        }
        .btn-primary {
            background: linear-gradient(135deg, #38b6ff 0%, #1ea0f0 100%);
            color: white;
            width: 100%;
            padding: 13px;
            border-radius: 12px;
            font-weight: 600;
            font-size: 15px;
            border: none;
            cursor: pointer;
            transition: opacity 0.2s, transform 0.1s;
            box-shadow: 0 4px 15px rgba(56,182,255,0.4);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .btn-primary:hover { opacity: 0.92; transform: translateY(-1px); }
        .digit-input {
            width: 100%;
            padding: 16px 12px;
            border: 2px solid #e2e8f0;
            border-radius: 14px;
            font-size: 32px;
            font-weight: 900;
            letter-spacing: 0.4em;
            text-align: center;
            font-family: monospace;
            color: #1e293b;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
            background: #fafbfc;
        }
        .digit-input:focus {
            border-color: #38b6ff;
            box-shadow: 0 0 0 4px rgba(56,182,255,0.15);
            background: white;
        }
        .leaf-top-right {
            position: fixed; top: -20px; right: -20px;
            width: 220px; opacity: 0.7; pointer-events: none; z-index: 0;
        }
    </style>
</head>
<body class="login-bg min-h-screen">

    <svg class="leaf-top-right" viewBox="0 0 280 260" fill="none" xmlns="http://www.w3.org/2000/svg">
        <ellipse cx="200" cy="60" rx="80" ry="30" fill="#3bc155" opacity="0.6" transform="rotate(-40 200 60)"/>
        <ellipse cx="230" cy="30" rx="60" ry="22" fill="#5dd470" opacity="0.5" transform="rotate(-55 230 30)"/>
        <ellipse cx="175" cy="90" rx="70" ry="25" fill="#3bc155" opacity="0.4" transform="rotate(-25 175 90)"/>
        <line x1="200" y1="60" x2="195" y2="200" stroke="#2da84a" stroke-width="2.5" opacity="0.4"/>
    </svg>

    <div class="min-h-screen flex items-center justify-center p-4 relative z-10">
        <div class="w-full max-w-md">
            <div class="card-login p-8">

                <!-- Ícono escudo -->
                <div class="w-16 h-16 mx-auto mb-5 rounded-2xl bg-gradient-to-br from-primary to-blue-600
                            flex items-center justify-center shadow-lg shadow-primary/30">
                    <i class="fa-solid fa-shield-halved text-white text-2xl"></i>
                </div>

                <h2 class="text-2xl font-bold text-dark text-center mb-1">Verificación en 2 pasos</h2>
                <p class="text-slate-400 text-sm text-center mb-2">
                    Enviamos un código de 6 dígitos a
                </p>
                <p class="text-center font-semibold text-dark text-sm mb-6">
                    <i class="fa-solid fa-envelope text-primary mr-1"></i>
                    <?= htmlspecialchars($emailOculto) ?>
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

                <form method="POST" action="<?= BASE_URL ?>routes/auth.php" id="form2fa">
                    <input type="hidden" name="action" value="verificar_2fa">
                    <?= Auth::campoCsrf() ?>

                    <div class="mb-5">
                        <label for="codigoInput" class="block text-sm font-medium text-slate-600 mb-2 text-center">
                            Ingresa el código de verificación
                        </label>
                        <input type="text" name="codigo" id="codigoInput"
                               class="digit-input" maxlength="6" pattern="[0-9]{6}"
                               inputmode="numeric" autocomplete="one-time-code"
                               placeholder="000000" autofocus required>
                    </div>

                    <!-- Temporizador -->
                    <div class="flex items-center justify-center gap-1.5 mb-5 text-sm text-slate-400">
                        <i class="fa-regular fa-clock"></i>
                        <span>Expira en <span id="timer" class="font-semibold text-dark"><?= gmdate('i:s', $segsRestantes) ?></span></span>
                    </div>

                    <button type="submit" class="btn-primary">
                        <i class="fa-solid fa-check-circle"></i>
                        Verificar y acceder
                    </button>
                </form>

                <!-- Reenviar -->
                <form method="POST" action="<?= BASE_URL ?>routes/auth.php" class="mt-4 text-center">
                    <input type="hidden" name="action" value="reenviar_2fa">
                    <?= Auth::campoCsrf() ?>
                    <button type="submit" class="text-sm text-primary hover:underline font-medium">
                        <i class="fa-solid fa-rotate-right mr-1"></i>
                        ¿No llegó? Reenviar código
                    </button>
                </form>

                <!-- Cancelar -->
                <div class="mt-3 text-center">
                    <a href="<?= BASE_URL ?>routes/auth.php?action=cancelar_2fa"
                       class="text-sm text-slate-400 hover:text-slate-600 transition">
                        <i class="fa-solid fa-arrow-left mr-1"></i> Volver al inicio de sesión
                    </a>
                </div>

                <p class="text-center text-xs text-slate-300 mt-6">
                    © <?= date('Y') ?> Habbit · Verificación de seguridad
                </p>
            </div>
        </div>
    </div>

    <script>
    // Auto-submit al completar 6 dígitos
    document.getElementById('codigoInput').addEventListener('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 6);
        if (this.value.length === 6) {
            document.getElementById('form2fa').submit();
        }
    });

    // Temporizador regresivo
    let secs = <?= $segsRestantes ?>;
    const timerEl = document.getElementById('timer');
    const interval = setInterval(function () {
        if (secs <= 0) {
            clearInterval(interval);
            timerEl.textContent = '00:00';
            timerEl.classList.add('text-red-500');
            return;
        }
        secs--;
        const m = String(Math.floor(secs / 60)).padStart(2, '0');
        const s = String(secs % 60).padStart(2, '0');
        timerEl.textContent = m + ':' + s;
        if (secs <= 60) timerEl.classList.add('text-warning');
        if (secs <= 30) { timerEl.classList.remove('text-warning'); timerEl.classList.add('text-red-500'); }
    }, 1000);
    </script>
</body>
</html>
