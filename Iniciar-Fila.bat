@echo off
cd /d "%~dp0"
if errorlevel 1 exit /b 1
set "PHP_EXE=C:\xamp85\php\php.exe"
if not exist "%PHP_EXE%" set "PHP_EXE=C:\xampp\php\php.exe"
if not exist "%PHP_EXE%" (
    echo PHP nao encontrado em C:\xamp85\php ou C:\xampp\php.
    pause
    exit /b 1
)
"%PHP_EXE%" artisan queue:work --tries=3
echo.
echo Worker da fila encerrado. Veja a mensagem acima.
pause