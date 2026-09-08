<?php
require_once __DIR__ . '/../../config/config.php';
$pageTitle = 'Recuperar contraseña – Habbit';
$error   = $_SESSION['error']   ?? null; unset($_SESSION['error']);
$success = $_SESSION['success'] ?? null; unset($_SESSION['success']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= Auth::generarCsrf() ?>">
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
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" integrity="sha512-Avb2QiuDEEvB4bZJYdft2mNjVShBftLdPG8FJ0V7irTLQ8Uo0qcPxh4Plq7G5tGm0rU+1SPhVotteLpBERwTkw==" crossorigin="anonymous" referrerpolicy="no-referrer">
    <style>
        body { font-family: 'Segoe UI', system-ui, sans-serif; }
        .login-bg { background: linear-gradient(135deg, #e8f4fd 0%, #f0f8ff 40%, #e8f6f0 100%); }
        .card-login {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(56, 182, 255, 0.15), 0 4px 20px rgba(0,0,0,0.08);
        }
        .input-field {
            width: 100%;
            padding: 12px 12px 12px 42px;
            border: 1.5px solid #e2e8f0;
            border-radius: 12px;
            font-size: 14px;
            transition: border-color 0.2s, box-shadow 0.2s;
            outline: none;
            background: #fafbfc;
        }
        .input-field:focus {
            border-color: #38b6ff;
            box-shadow: 0 0 0 3px rgba(56,182,255,0.15);
            background: white;
        }
        .input-field::placeholder { color: #b0bec5; }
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
        .btn-primary:active { transform: translateY(0); }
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
</head>
<body class="login-bg min-h-screen flex items-center justify-center p-4">

    <div class="w-full max-w-md">
        <div class="card-login p-8">

            <!-- Logo -->
            <div class="logo-icon">
                <i class="fa-solid fa-lock-open text-white text-2xl"></i>
            </div>

            <h2 class="text-2xl font-bold text-dark text-center mb-1">¿Olvidaste tu contraseña?</h2>
            <p class="text-slate-400 text-sm text-center mb-6">
                Ingresa tu correo y te enviaremos una contraseña temporal.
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

            <form method="POST" action="<?= BASE_URL ?>routes/recuperar.php" class="space-y-4">
                <?= Auth::campoCsrf() ?>

                <div>
                    <label for="recuperar-email" class="block text-sm font-medium text-slate-700 mb-1.5">
                        Correo electrónico registrado
                    </label>
                    <div class="relative">
                        <i class="fa-solid fa-envelope absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                        <input type="email" id="recuperar-email" name="email" required autofocus
                               class="input-field"
                               placeholder="tu@correo.com"
                               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                    </div>
                </div>

                <button type="submit" class="btn-primary mt-2">
                    <i class="fa-solid fa-paper-plane text-sm"></i>
                    Enviar contraseña temporal
                </button>
            </form>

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
