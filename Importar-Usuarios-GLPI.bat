@echo off
cd /d "%~dp0"
if errorlevel 1 exit /b 1
"C:\xamp85\php\php.exe" artisan db:seed --class=ImportGlpiUsersSeeder --force
set IMPORT_RESULT=%ERRORLEVEL%
echo.
if not "%IMPORT_RESULT%"=="0" echo Importacao falhou. Envie uma foto desta janela.
if "%IMPORT_RESULT%"=="0" echo Importacao concluida. Confira a contagem acima.
pause
exit /b %IMPORT_RESULT%
