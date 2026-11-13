@echo off
setlocal
set "FORUM_PWSH=%ProgramFiles%\PowerShell\7\pwsh.exe"
if exist "%FORUM_PWSH%" goto launch
where.exe pwsh.exe >nul 2>&1
if errorlevel 1 goto missing
set "FORUM_PWSH=pwsh.exe"

:launch
"%FORUM_PWSH%" -NoLogo -NoProfile -File "%~dp0Launch-Forum.ps1"
set "FORUM_EXIT=%ERRORLEVEL%"
pause
exit /b %FORUM_EXIT%

:missing
echo PowerShell 7 is required. Install it and reopen B2BMarket Forum.
pause
exit /b 1
