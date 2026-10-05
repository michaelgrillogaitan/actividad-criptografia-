@echo off
rem Vuelve a generar assets/css/tailwind.css con las clases que usa la app hoy.
rem Hay que correrlo despues de agregar o cambiar clases de Tailwind en una vista o en un .js.
rem Necesita Node.js instalado. Ver "Tailwind compilado" en CLAUDE.md.
cd /d "%~dp0"
call npx --yes tailwindcss@3.4.17 -c tailwind.config.js -i assets/css/tailwind.entrada.css -o assets/css/tailwind.css --minify
echo.
echo Listo: assets/css/tailwind.css actualizado. Recuerda copiarlo tambien a la copia de despliegue.
pause
