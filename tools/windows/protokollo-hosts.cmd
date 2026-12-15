@echo off
rem P20: Theseus and Ariadne by name on this PC (theseus.protokollo.local, ariadne.protokollo.local).
rem Double-click it: it asks for administrator rights, then for the server's fixed IP address. Or:
rem   protokollo-hosts.cmd -ServerAddress 192.168.1.10      protokollo-hosts.cmd -Remove
rem It runs protokollo-hosts.ps1 next to it with Windows PowerShell; exit code as that script (0, 1).
setlocal
rem not an administrator yet: start this file again with administrator rights (Windows asks), and stop here
net session >nul 2>&1
if errorlevel 1 goto elevate
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0protokollo-hosts.ps1" %*
set "rc=%errorlevel%"
rem started without arguments (a double-click): keep the window open to read the result
if "%~1"=="" pause
exit /b %rc%

:elevate
if "%~1"=="" (
  powershell -NoProfile -Command "Start-Process -FilePath '%~f0' -Verb RunAs"
) else (
  powershell -NoProfile -Command "Start-Process -FilePath '%~f0' -ArgumentList '%*' -Verb RunAs"
)
exit /b 0
