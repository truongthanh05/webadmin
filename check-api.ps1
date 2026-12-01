param([string]$ConfigFile = '', [string]$JarFile = '')
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot/GameBridge.ps1"
$resolvedConfig = Resolve-NroConfig $ConfigFile
$serverDirectory = Split-Path -Parent $resolvedConfig
$connection = Get-NroConnection $resolvedConfig
$port = if ($env:NRO_GAME_ADMIN_PORT) { [int]$env:NRO_GAME_ADMIN_PORT } else { 8788 }
$keyFile = Resolve-NroBridgeKey $serverDirectory
$key = Read-NroBridgeKey $keyFile
$headers = @{ 'X-Nro-Panel-Key' = $key; 'X-Nro-Database' = $connection.Database; 'X-Nro-Game-Port' = [string]$connection.GamePort }
Write-Host "Config: $resolvedConfig"
Write-Host "Database: $($connection.Database); game port: $($connection.GamePort)"
Write-Host "Internal key file: $keyFile (value hidden)"
try {
    $reply = Invoke-WebRequest -UseBasicParsing -Uri "http://127.0.0.1:$port/capabilities" -Headers $headers -TimeoutSec 5
} catch {
    $status = 0
    if ($null -ne $_.Exception.Response) { $status = [int]$_.Exception.Response.StatusCode }
    if ($status -eq 403) { throw 'API replied 403: key, database name or game port does not match the running game process.' }
    if ($status -eq 404) { throw 'The running game has an old bridge without /capabilities. Update the JAR/source actually used by its launcher.' }
    throw "Cannot reach admin API on 127.0.0.1:$port. Look for 'NRO admin bridge listening' in the game console."
}
$capabilities = $reply.Content | ConvertFrom-Json
if (-not $capabilities.operationsVersion -or [int]$capabilities.operationsVersion -lt 1) {
    throw 'API authentication succeeded, but the RUNNING JAR has no new operations API. run-power-v2.bat rebuilds old source if SRC_NRO/src was not updated.'
}
Write-Host "RUNNING operations API: OK (version $($capabilities.operationsVersion))" -ForegroundColor Green
if ($JarFile) { Test-NroOperationsJar ([IO.Path]::GetFullPath($JarFile)); Write-Host 'Selected JAR file: OK' }
