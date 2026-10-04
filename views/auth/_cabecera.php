<?php
/**
 * Inicio del documento de las pantallas de acceso (login, recuperar, verificar_2fa):
 * doctype, metas, favicon, Tailwind con su config, Font Awesome y assets/css/auth.css.
 *
 * Deja el <head> ABIERTO: la vista agrega su <style> propio (si lo tiene) y lo cierra.
 * $conCsrf pinta el <meta name="csrf-token"> que usan login y recuperar.
 */
if (!function_exists('habbit_vista_cabecera_auth')) {
    function habbit_vista_cabecera_auth(string $pageTitle, bool $conCsrf = true): void
    { ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php if ($conCsrf): ?>
    <meta name="csrf-token" content="<?= Auth::generarCsrf() ?>">
<?php endif; ?>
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
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/auth.css?v=1">
<?php }
}
