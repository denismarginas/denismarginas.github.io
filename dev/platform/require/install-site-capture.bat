@echo off
setlocal

set "SCRIPT_DIR=%~dp0"
for %%I in ("%SCRIPT_DIR%..\..\..") do set "ROOT_DIR=%%~fI"
set "DEP_DIR=%ROOT_DIR%\dev\dependencies"
set "NODE_DIR=%DEP_DIR%\node"
set "CAPTURE_DIR=%DEP_DIR%\site-capture"
set "NODE_MAJOR=22"

if exist "%CAPTURE_DIR%\node_modules\playwright-core\package.json" (
    echo Site capture is already installed in %CAPTURE_DIR%!
    goto END
)

set "NODE_EXE="
set "NPM_CMD="
if exist "%NODE_DIR%\node.exe" (
    set "NODE_EXE=%NODE_DIR%\node.exe"
    set "NPM_CMD=%NODE_DIR%\npm.cmd"
)
if not defined NODE_EXE (
    for /f "delims=" %%P in ('where node 2^>nul') do if not defined NODE_EXE set "NODE_EXE=%%P"
    for /f "delims=" %%P in ('where npm.cmd 2^>nul') do if not defined NPM_CMD set "NPM_CMD=%%P"
)

if not defined NPM_CMD (
    echo Installing Node.js %NODE_MAJOR% into %NODE_DIR%...
    powershell -NoProfile -ExecutionPolicy Bypass -Command ^
        "$ErrorActionPreference = 'Stop';" ^
        "[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12;" ^
        "$base = 'https://nodejs.org/dist/latest-v%NODE_MAJOR%.x/';" ^
        "$sums = (Invoke-WebRequest -UseBasicParsing -Uri ($base + 'SHASUMS256.txt')).Content;" ^
        "$name = ([regex]::Match($sums, 'node-v[0-9.]+-win-x64\.zip')).Value;" ^
        "if (-not $name) { throw 'Could not find the Node.js zip name.' };" ^
        "$zip = Join-Path $env:TEMP $name;" ^
        "Write-Host ('Downloading ' + $name + '...');" ^
        "Invoke-WebRequest -UseBasicParsing -Uri ($base + $name) -OutFile $zip;" ^
        "$tmp = Join-Path $env:TEMP 'dm-node-extract';" ^
        "if (Test-Path $tmp) { Remove-Item $tmp -Recurse -Force };" ^
        "Expand-Archive -Path $zip -DestinationPath $tmp -Force;" ^
        "$inner = Get-ChildItem $tmp -Directory | Select-Object -First 1;" ^
        "if (Test-Path '%NODE_DIR%') { Remove-Item '%NODE_DIR%' -Recurse -Force };" ^
        "Move-Item $inner.FullName '%NODE_DIR%';" ^
        "Remove-Item $zip, $tmp -Recurse -Force -ErrorAction SilentlyContinue"
    if exist "%NODE_DIR%\node.exe" (
        set "NODE_EXE=%NODE_DIR%\node.exe"
        set "NPM_CMD=%NODE_DIR%\npm.cmd"
    )
)

if not defined NPM_CMD (
    echo Node.js could not be installed.
    goto END
)

echo Installing playwright-core into %CAPTURE_DIR% (it uses Microsoft Edge or Chrome, no browser download)...
if not exist "%CAPTURE_DIR%" mkdir "%CAPTURE_DIR%"
if not exist "%CAPTURE_DIR%\package.json" echo {"name":"site-capture","private":true}> "%CAPTURE_DIR%\package.json"
set "PATH=%NODE_DIR%;%PATH%"
call "%NPM_CMD%" install playwright-core --prefix "%CAPTURE_DIR%" --no-audit --no-fund --loglevel=error

:END
if "%~1" neq "auto" pause
endlocal
