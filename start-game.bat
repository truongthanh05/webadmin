@echo off
setlocal
pushd "%~dp0" || exit /b 1
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0start-game.ps1" %*
set "GAME_EXIT=%ERRORLEVEL%"
popd
if not "%GAME_EXIT%"=="0" pause
exit /b %GAME_EXIT%
