@echo off
setlocal
pushd "%~dp0" || exit /b 1
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0run.ps1" %*
set "PANEL_EXIT=%ERRORLEVEL%"
popd
if not "%PANEL_EXIT%"=="0" pause
exit /b %PANEL_EXIT%
