@echo off
rem ============================================================
rem  Double-click: fill the registration form from data.json in this folder.
rem  First run installs Bun + playwright-core (internet needed once).
rem  Bun can't install (old Windows / blocked by IT)? Node.js works too.
rem  ASCII only on purpose - Thai text lives in autofill.js.
rem ============================================================
setlocal
chcp 65001 >nul
title Luilaykhao - autofill
cd /d "%~dp0"

if exist "%~dp0autofill.js" goto have_script
echo [X] autofill.js is missing. Unzip the whole ZIP first, then run this file again.
pause
exit /b 1

:have_script
set "TOOLS=%LOCALAPPDATA%\luilaykhao-autofill"
if "%LOCALAPPDATA%"=="" set "TOOLS=%USERPROFILE%\luilaykhao-autofill"
set "RUNTIME="
set "BUN=%USERPROFILE%\.bun\bin\bun.exe"
where bun >nul 2>nul && set "BUN=bun"
if "%BUN%"=="bun" set "RUNTIME=bun"
if not defined RUNTIME if exist "%BUN%" set "RUNTIME=bun"
rem Node.js 18+ already on the machine works the same (older Node lacks fetch)
if not defined RUNTIME (where node >nul 2>nul && node -e "process.exit(+process.versions.node.split('.')[0]>=18?0:1)" && set "RUNTIME=node")
if defined RUNTIME goto have_runtime

echo Installing Bun - first time only, please wait...
rem TLS 1.2 forced: Windows PowerShell 5.1 on older Windows 10 can't reach bun.sh without it
powershell -NoProfile -ExecutionPolicy Bypass -Command "[Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor 3072; irm https://bun.sh/install.ps1 | iex"
if exist "%BUN%" set "RUNTIME=bun"
if defined RUNTIME goto have_runtime
echo.
echo [X] Could not install Bun. Check the internet connection and try again.
echo     Or install Node.js LTS from https://nodejs.org then run this file again.
pause
exit /b 1

:have_runtime
if exist "%TOOLS%\node_modules\playwright-core\package.json" goto have_pw
echo Installing playwright-core - first time only, please wait...
if not exist "%TOOLS%" mkdir "%TOOLS%"
pushd "%TOOLS%"
if not exist package.json (echo {"private": true}) > package.json
if "%RUNTIME%"=="node" (
  call npm install playwright-core --no-audit --no-fund --loglevel=error
) else (
  "%BUN%" add playwright-core
)
popd
if exist "%TOOLS%\node_modules\playwright-core\package.json" goto have_pw
echo.
echo [X] Could not install playwright-core. Check the internet connection and try again.
pause
exit /b 1

:have_pw
rem Run the newest script from this folder, with the shared playwright-core
copy /y "%~dp0autofill.js" "%TOOLS%\autofill.js" >nul
if "%RUNTIME%"=="node" (
  node "%TOOLS%\autofill.js"
) else (
  "%BUN%" "%TOOLS%\autofill.js"
)
if errorlevel 1 pause
exit /b 0
