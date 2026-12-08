@echo off
rem P06: Ilektroniko Protokollo THISEAS - a full backup written out as ordinary folders, without the application.
rem Double-click it in the folder "full-backups" (it asks which backup and where), or:
rem   convert-to-folders.cmd <backup name> <folder>      convert-to-folders.cmd -List
rem It runs convert-to-folders.ps1 next to it with Windows PowerShell; exit code as that script (0, 1, 2, 3).
setlocal
rem UTF-8 for the Greek messages; the console's own code page is put back at the end
set "oldcp="
for /f "tokens=2 delims=:" %%a in ('chcp') do set "oldcp=%%a"
if defined oldcp set "oldcp=%oldcp:.=%"
if defined oldcp set "oldcp=%oldcp: =%"
chcp 65001 >nul
rem P06 review: "-ExecutionPolicy Bypass" is only this process's; a policy set by the organisation (Group Policy:
rem MachinePolicy, then UserPolicy) wins over it. AllSigned or Restricted there: the script cannot run, say what can.
rem Read from the registry, where Group Policy writes it (not Get-ExecutionPolicy: started from PowerShell 7, Windows
rem PowerShell inherits PSModulePath and cannot load that command's module; P06, CI's Windows leg).
set "policy="
call :gpo HKLM
if not defined policy call :gpo HKCU
if /i "%policy%"=="AllSigned" goto blocked
if /i "%policy%"=="Restricted" goto blocked
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0convert-to-folders.ps1" %*
set "rc=%errorlevel%"
goto end
:blocked
echo.
echo Σε αυτόν τον υπολογιστή ο οργανισμός δεν επιτρέπει σενάρια PowerShell (πολιτική %policy%),
echo γι' αυτό το convert-to-folders.cmd δεν μπορεί να τρέξει εδώ. Άλλοι τρόποι:
echo   - python convert-to-folders.py   (αν υπάρχει Python σε αυτόν ή σε άλλον υπολογιστή)
echo   - ένας διαχειριστής της εφαρμογής: σελίδα «Αντίγραφα ασφαλείας», «Εξαγωγή σε φακέλους»
echo   - ο υπεύθυνος του διακομιστή: ./ops.sh export-full ^<όνομα^> ^<φάκελος^>
echo   - ή σε άλλον υπολογιστή, χωρίς αυτόν τον περιορισμό. Δείτε το README.txt.
echo.
echo This PC's policy (%policy%, set by the organisation) does not allow PowerShell scripts. Instead:
echo python convert-to-folders.py, the page's «Εξαγωγή σε φακέλους», ./ops.sh export-full, or another PC.
set "rc=1"
:end
rem started without arguments (a double-click): keep the window open to read the result
if "%~1"=="" pause
if defined oldcp chcp %oldcp% >nul 2>nul
exit /b %rc%

rem :gpo HKLM or HKCU: the PowerShell policy Group Policy set there, if any ("Turn on Script Execution": off is
rem EnableScripts 0 = Restricted; on, ExecutionPolicy says which).
:gpo
set "gpkey=%~1\SOFTWARE\Policies\Microsoft\Windows\PowerShell"
for /f "tokens=1,2,*" %%a in ('reg query "%gpkey%" /v EnableScripts 2^>nul') do if /i "%%a"=="EnableScripts" if "%%c"=="0x0" set "policy=Restricted"
if defined policy exit /b 0
for /f "tokens=1,2,*" %%a in ('reg query "%gpkey%" /v ExecutionPolicy 2^>nul') do if /i "%%a"=="ExecutionPolicy" set "policy=%%c"
exit /b 0
