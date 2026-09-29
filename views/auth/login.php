<?php
require_once __DIR__ . '/../../config/config.php';
$pageTitle    = 'Iniciar Sesión – Habbit';
$ocultarFooter = true;
$success = $_SESSION['success'] ?? null; unset($_SESSION['success']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= Auth::generarCsrf() ?>">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/logos/FAVICON.png?v=3">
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

        .login-bg {
            background: linear-gradient(135deg, #e8f4fd 0%, #f0f8ff 40%, #e8f6f0 100%);
        }

        /* Decorative leaves */
        .leaf-top-right {
            position: fixed;
            top: -20px;
            right: -20px;
            width: 280px;
            opacity: 0.85;
            pointer-events: none;
            z-index: 0;
        }
        .leaf-bottom-left {
            position: fixed;
            bottom: -30px;
            left: 30%;
            width: 220px;
            opacity: 0.7;
            pointer-events: none;
            z-index: 0;
        }

        .card-login {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(56, 182, 255, 0.15), 0 4px 20px rgba(0,0,0,0.08);
        }

        .feature-card {
            background: white;
            border-radius: 14px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .feature-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.12);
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
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 16px;
        }
        .logo-icon img { width: 100%; height: 100%; object-fit: contain; }

        /* Building illustration colors */
        .building-illustration {
            background: linear-gradient(180deg, #dbeeff 0%, #c8ecff 100%);
            border-radius: 20px;
            padding: 24px;
            position: relative;
            overflow: hidden;
        }

        .protect-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: rgba(56,182,255,0.12);
            border: 1.5px solid rgba(56,182,255,0.3);
            border-radius: 999px;
            padding: 6px 14px;
            font-size: 12px;
            color: #1ea0f0;
            font-weight: 500;
        }
    </style>
</head>
<body class="login-bg min-h-screen">

    <!-- Decorative leaves (SVG) -->
    <svg class="leaf-top-right" viewBox="0 0 280 260" fill="none" xmlns="http://www.w3.org/2000/svg">
        <ellipse cx="200" cy="60" rx="80" ry="30" fill="#3bc155" opacity="0.6" transform="rotate(-40 200 60)"/>
        <ellipse cx="230" cy="30" rx="60" ry="22" fill="#5dd470" opacity="0.5" transform="rotate(-55 230 30)"/>
        <ellipse cx="175" cy="90" rx="70" ry="25" fill="#3bc155" opacity="0.4" transform="rotate(-25 175 90)"/>
        <ellipse cx="250" cy="80" rx="50" ry="18" fill="#2da84a" opacity="0.5" transform="rotate(-70 250 80)"/>
        <ellipse cx="210" cy="110" rx="55" ry="20" fill="#4dbe62" opacity="0.35" transform="rotate(-15 210 110)"/>
        <line x1="200" y1="60" x2="195" y2="200" stroke="#2da84a" stroke-width="2.5" opacity="0.4"/>
        <line x1="230" y1="30" x2="195" y2="200" stroke="#2da84a" stroke-width="2" opacity="0.3"/>
        <line x1="175" y1="90" x2="195" y2="200" stroke="#2da84a" stroke-width="2" opacity="0.3"/>
    </svg>

    <svg class="leaf-bottom-left" viewBox="0 0 220 180" fill="none" xmlns="http://www.w3.org/2000/svg">
        <ellipse cx="60" cy="120" rx="70" ry="25" fill="#3bc155" opacity="0.5" transform="rotate(30 60 120)"/>
        <ellipse cx="100" cy="140" rx="55" ry="20" fill="#5dd470" opacity="0.4" transform="rotate(50 100 140)"/>
        <ellipse cx="40" cy="100" rx="60" ry="22" fill="#3bc155" opacity="0.35" transform="rotate(15 40 100)"/>
        <line x1="60" y1="120" x2="110" y2="30" stroke="#2da84a" stroke-width="2" opacity="0.35"/>
        <line x1="100" y1="140" x2="110" y2="30" stroke="#2da84a" stroke-width="1.5" opacity="0.25"/>
    </svg>

    <div class="min-h-screen flex items-center justify-center p-4 relative z-10">
        <div class="w-full max-w-6xl flex gap-8 items-center">

            <!-- ───── Panel izquierdo ───── -->
            <div class="hidden lg:flex flex-col flex-1 gap-6">

                <!-- Logo y título -->
                <div class="flex items-center gap-3">
                    <img src="<?= BASE_URL ?>assets/logos/FAVICON.png" alt="Habbit" class="w-11 h-11 rounded-xl shadow-md">
                    <div>
                        <p class="font-bold text-dark text-lg leading-tight">Habbit</p>
                        <p class="text-xs text-slate-500">Plataforma para conjuntos residenciales</p>
                    </div>
                </div>

                <!-- Headline -->
                <div>
                    <h1 class="text-4xl font-bold text-dark leading-tight mb-3">
                        Tu conjunto,<br>
                        <span class="text-primary">siempre en orden</span>
                    </h1>
                    <p class="text-slate-500 text-base leading-relaxed max-w-sm">
                        Gestiona pagos, solicitudes, comunicaciones y más,<br>
                        de forma fácil, segura y desde un solo lugar.
                    </p>
                </div>

                <!-- Ilustración edificio -->
                <div class="building-illustration overflow-hidden">
                    <video class="w-full h-full object-cover rounded-2xl" autoplay muted loop playsinline>
                        <source src="<?= BASE_URL ?>assets/img/loop.mp4" type="video/mp4">
                    </video>
                </div>

                <!-- Feature cards -->
                <div class="grid grid-cols-4 gap-3">
                    <div class="feature-card p-3 text-center">
                        <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center mx-auto mb-2">
                            <i class="fa-solid fa-users text-primary text-base"></i>
                        </div>
                        <p class="text-xs font-semibold text-dark mb-1">Para residentes</p>
                        <p class="text-xs text-slate-400 leading-tight">Consulta tus pagos, envía solicitudes y mantente informado.</p>
                    </div>
                    <div class="feature-card p-3 text-center">
                        <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center mx-auto mb-2">
                            <i class="fa-solid fa-dollar-sign text-success text-base"></i>
                        </div>
                        <p class="text-xs font-semibold text-dark mb-1">Para administración</p>
                        <p class="text-xs text-slate-400 leading-tight">Control total del conjunto en tiempo real.</p>
                    </div>
                    <div class="feature-card p-3 text-center">
                        <div class="w-10 h-10 rounded-full bg-yellow-100 flex items-center justify-center mx-auto mb-2">
                            <i class="fa-solid fa-ticket text-warning text-base"></i>
                        </div>
                        <p class="text-xs font-semibold text-dark mb-1">Solicitudes y PQRS</p>
                        <p class="text-xs text-slate-400 leading-tight">Reporta, da seguimiento y recibe respuesta rápida.</p>
                    </div>
                    <div class="feature-card p-3 text-center">
                        <div class="w-10 h-10 rounded-full bg-purple-100 flex items-center justify-center mx-auto mb-2">
                            <i class="fa-solid fa-bullhorn text-purple-500 text-base"></i>
                        </div>
                        <p class="text-xs font-semibold text-dark mb-1">Comunicaciones</p>
                        <p class="text-xs text-slate-400 leading-tight">Entérate de avisos y novedades importantes.</p>
                    </div>
                </div>

                <!-- Protect badge -->
                <div>
                    <span class="protect-badge">
                        <i class="fa-solid fa-shield-halved"></i>
                        Tus datos están protegidos · Plataforma segura y confiable
                    </span>
                </div>
            </div>

            <!-- ───── Panel derecho (formulario) ───── -->
            <div class="w-full lg:w-auto lg:min-w-[400px] flex justify-center">
                <div class="card-login w-full max-w-md p-8">

                    <!-- Logo icon -->
                    <div class="logo-icon">
                        <img src="<?= BASE_URL ?>assets/logos/FAVICON.png" alt="Habbit">
                    </div>

                    <h2 class="text-2xl font-bold text-dark text-center mb-1">¡Bienvenido de nuevo!</h2>
                    <p class="text-slate-400 text-sm text-center mb-6">Ingresa a tu cuenta para continuar</p>

                    <?php if (!empty($success)): ?>
                    <div class="bg-green-50 border border-green-200 text-green-700 rounded-xl px-4 py-3 mb-5 flex items-center gap-2 text-sm">
                        <i class="fa-solid fa-circle-check flex-shrink-0"></i>
                        <?= htmlspecialchars($success) ?>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($error)): ?>
                    <div class="bg-red-50 border border-red-200 text-red-600 rounded-xl px-4 py-3 mb-5 flex items-center gap-2 text-sm">
                        <i class="fa-solid fa-circle-exclamation flex-shrink-0"></i>
                        <?= htmlspecialchars($error) ?>
                    </div>
                    <?php endif; ?>

                    <form method="POST" action="<?= BASE_URL ?>routes/auth.php" class="space-y-4">
                        <input type="hidden" name="action" value="login">
                        <?= Auth::campoCsrf() ?>

                        <!-- Email -->
                        <div>
                            <label for="login-email" class="block text-sm font-medium text-slate-700 mb-1.5">
                                Correo electrónico
                            </label>
                            <div class="relative">
                                <i class="fa-solid fa-envelope absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                                <input type="email" id="login-email" name="email" required
                                       class="input-field"
                                       placeholder="tu@correo.com"
                                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                            </div>
                        </div>

                        <!-- Password -->
                        <div>
                            <label for="password" class="block text-sm font-medium text-slate-700 mb-1.5">
                                Contraseña
                            </label>
                            <div class="relative">
                                <i class="fa-solid fa-lock absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                                <input type="password" name="password" id="password" required
                                       class="input-field pr-12"
                                       placeholder="Ingresa tu contraseña">
                                <button type="button" onclick="togglePass()"
                                        class="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 transition-colors">
                                    <i id="eyeIcon" class="fa-solid fa-eye text-sm"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Remember me + Forgot password -->
                        <div class="flex items-center justify-between">
                            <label class="flex items-center gap-2 cursor-pointer select-none">
                                <input type="checkbox" name="remember" class="w-4 h-4 rounded border-slate-300 text-primary accent-primary cursor-pointer">
                                <span class="text-sm text-slate-600">Recordarme</span>
                            </label>
                            <a href="<?= BASE_URL ?>views/auth/recuperar.php" class="text-sm text-primary hover:underline font-medium">¿Olvidaste tu contraseña?</a>
                        </div>

                        <!-- Submit -->
                        <button type="submit" class="btn-primary mt-2">
                            Ingresar al sistema
                            <i class="fa-solid fa-arrow-right text-sm"></i>
                        </button>
                    </form>

                    <!-- Help -->
                    <div class="mt-6 pt-5 border-t border-slate-100 text-center">
                        <p class="text-sm text-slate-500 mb-2">¿Necesitas ayuda?</p>
                        <a href="#" class="text-sm text-primary hover:underline flex items-center justify-center gap-2">
                            <i class="fa-solid fa-headset"></i>
                            Contacta a la administración del conjunto
                        </a>
                    </div>

                    <!-- Footer -->
                    <p class="text-center text-xs text-slate-400 mt-5">
                        © <?= date('Y') ?> Habbit · Todos los derechos reservados
                    </p>
                </div>
            </div>

        </div>
    </div>

    <!-- Pantalla de carga al iniciar sesión -->
    <div id="loadingScreen" class="fixed inset-0 z-[9999] hidden items-center justify-center bg-[#f2f2f2]"
         style="background-color:#f2f2f2">
        <img id="loadingGif" src="<?= BASE_URL ?>assets/img/loading.gif.gif" alt="Cargando..."
             class="max-w-full max-h-full object-contain rounded-2xl">
    </div>

    <script>
    function togglePass() {
        const inp  = document.getElementById('password');
        const icon = document.getElementById('eyeIcon');
        inp.type   = inp.type === 'password' ? 'text' : 'password';
        icon.classList.toggle('fa-eye');
        icon.classList.toggle('fa-eye-slash');
    }

    (function() {
        const form = document.querySelector('form[action*="auth.php"]');
        const overlay = document.getElementById('loadingScreen');
        const gif = document.getElementById('loadingGif');
        const gifSrc = gif.getAttribute('src');
        const DURACION = 4300; // ms: una vuelta completa de loading.gif.gif (104 fotogramas)
        let listo = false;

        form.addEventListener('submit', function(e) {
            if (listo) return; // segundo submit (ya se mostro la animacion): dejarlo pasar
            e.preventDefault();

            overlay.classList.remove('hidden');
            overlay.classList.add('flex');

            // Un GIF no tiene evento 'ended': se reinicia reasignando el src (ya esta en cache,
            // no se vuelve a descargar) y se deja correr una vuelta con un temporizador.
            gif.removeAttribute('src');
            gif.setAttribute('src', gifSrc);

            setTimeout(function() {
                listo = true;
                form.submit();
            }, DURACION);
        });
    })();
    </script>
</body>
</html>
