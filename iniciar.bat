@echo off
title CRM Clinicas
echo ============================================
echo   Iniciando o SISTEMA DAS CLINICAS...
echo ============================================

REM Sobe o Apache se ainda nao estiver rodando
tasklist /FI "IMAGENAME eq httpd.exe" 2>NUL | find /I "httpd.exe" >NUL
if errorlevel 1 (
    echo Iniciando Apache...
    start "Apache" /min "C:\xampp\apache_start.bat"
)

REM Sobe o MySQL se ainda nao estiver rodando
tasklist /FI "IMAGENAME eq mysqld.exe" 2>NUL | find /I "mysqld.exe" >NUL
if errorlevel 1 (
    echo Iniciando MySQL...
    start "MySQL" /min "C:\xampp\mysql_start.bat"
)

echo Aguardando os servicos subirem...
timeout /t 4 /nobreak >NUL

echo Abrindo o CRM Clínica no navegador...
start "" "http://localhost/crm-clinica/"
exit
