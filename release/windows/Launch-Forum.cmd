@echo off
chcp 65001 >nul
where pwsh.exe >nul 2>&1
if errorlevel 1 (
  echo 請先安裝 PowerShell 7。
  pause
  exit /b 1
)
pwsh.exe -NoProfile -File "%~dp0Launch-Forum.ps1"
pause
