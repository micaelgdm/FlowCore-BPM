@echo off
cd /d "%~dp0"
if errorlevel 1 exit /b 1
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0engine-poc\start.ps1"
echo.
echo Flowable encerrado. Veja a mensagem acima.
pause
