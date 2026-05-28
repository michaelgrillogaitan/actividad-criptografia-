@echo off
:: Este script debe ejecutarse como Administrador
NET SESSION >nul 2>&1
IF %ERRORLEVEL% NEQ 0 (
    echo Reiniciando como Administrador...
    PowerShell -Command "Start-Process '%~f0' -Verb RunAs"
    exit /b
)

echo 127.0.0.1    kabash.local >> C:\Windows\System32\drivers\etc\hosts
echo.
echo [OK] kabash.local agregado al archivo hosts.
echo Reinicia Apache desde el panel de XAMPP y abre: http://kabash.local
pause
