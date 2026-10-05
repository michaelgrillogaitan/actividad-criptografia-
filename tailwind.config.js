// Configuración de Tailwind para COMPILAR assets/css/tailwind.css (ver «Tailwind compilado» en CLAUDE.md).
// La app ya no carga Tailwind desde cdn.tailwindcss.com: los estilos salen de ese archivo.
// Tras agregar o cambiar clases en una vista o en un .js hay que volver a compilar: compilar_css.bat
/** @type {import('tailwindcss').Config} */
module.exports = {
    // Dónde buscar las clases que usa la app.
    content: [
        './index.php',
        './views/**/*.php',
        './controllers/**/*.php',
        './config/helpers.php',
        './routes/**/*.php',
        './assets/js/**/*.js',
    ],
    darkMode: 'class',
    theme: {
        extend: {
            colors: {
                primary: '#38b6ff',
                success: '#3bc155',
                danger:  '#ef4444',
                warning: '#f59e0b',
                dark:    '#1e293b',
            },
        },
    },
    // Clases que el código arma por partes (bg-<?= $color ?>-50) y que por eso no aparecen
    // completas en ningún archivo: el compilador no las ve y hay que nombrarlas aquí.
    safelist: [
        // Avisos de éxito / error de usuarios, parqueaderos y mis_residentes ($color = green | red)
        'bg-green-50', 'border-green-200', 'text-green-700',
        'bg-red-50',   'border-red-200',   'text-red-700',
        // Tarjetas de sorteo de parqueaderos ($cfg['color'] = blue | indigo)
        'text-blue-500',   'bg-blue-50',   'text-blue-600',   'bg-blue-500',   'hover:bg-blue-600',
        'text-indigo-500', 'bg-indigo-50', 'text-indigo-600', 'bg-indigo-500', 'hover:bg-indigo-600',
    ],
};
