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
set "policy="
for /f "usebackq delims=" %%p in (`powershell -NoProfile -Command "$p = Get-ExecutionPolicy -Scope MachinePolicy; if ($p -eq 'Undefined') { $p = Get-ExecutionPolicy -Scope UserPolicy }; $p"`) do set "policy=%%p"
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
