@echo off
chcp 65001 >NUL
title CRM Clínica - Resetar demonstracao
echo ============================================================
echo   CRM Clínica - DADOS DE DEMONSTRACAO
echo ============================================================
echo.
echo   ATENCAO: isto APAGA TODOS os dados do CRM neste computador
echo   e recria a demonstracao (agencia + 4 clinicas ficticias),
echo   com datas atualizadas para hoje.
echo.
set /p OK="  Digite SIM para continuar: "
if /I not "%OK%"=="SIM" (
    echo   Cancelado. Nada foi alterado.
    pause
    exit /b
)

REM Sobe o MySQL se ainda nao estiver rodando
tasklist /FI "IMAGENAME eq mysqld.exe" 2>NUL | find /I "mysqld.exe" >NUL
if errorlevel 1 (
    echo   Iniciando MySQL...
    start "MySQL" /min "C:\xampp\mysql_start.bat"
    timeout /t 6 /nobreak >NUL
)

echo.
"C:\xampp\php\php.exe" "%~dp0gerar_demo.php"
echo.
pause
