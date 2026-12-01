param(
    [string]$ConfigFile = '',
    [string]$JarFile = '',
    [string]$JavaPath = '',
    [switch]$CheckOnly
)
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot/GameBridge.ps1"
$resolvedConfig = Resolve-NroConfig $ConfigFile
$serverDirectory = Split-Path -Parent $resolvedConfig
if (-not $JarFile) { $JarFile = Join-Path $serverDirectory 'SRC_NRO-power-v2.jar' }
$JarFile = [IO.Path]::GetFullPath($JarFile)
Test-NroOperationsJar $JarFile
$connection = Get-NroConnection $resolvedConfig
$keyFile = Resolve-NroBridgeKey $serverDirectory
if (Test-Path -LiteralPath $keyFile -PathType Leaf) { $null = Read-NroBridgeKey $keyFile }
$bridgePort = 8788
if ($env:NRO_GAME_ADMIN_PORT) {
    if (-not [int]::TryParse($env:NRO_GAME_ADMIN_PORT, [ref]$bridgePort) -or $bridgePort -lt 1024 -or $bridgePort -gt 65535) { throw 'Invalid NRO_GAME_ADMIN_PORT.' }
}
Write-Host "Game directory: $serverDirectory"
Write-Host "JAR (no rebuild): $JarFile"
Write-Host ('JAR SHA256: ' + (Get-FileHash -LiteralPath $JarFile -Algorithm SHA256).Hash)
Write-Host "Game port: $($connection.GamePort); admin API: 127.0.0.1:$bridgePort"
Write-Host 'Operations API classes: OK'
if ($CheckOnly) { Write-Host 'Check complete. No game process started and no key created.'; return }
if (Test-NroLocalPort $connection.GamePort) { throw "Game port $($connection.GamePort) is already in use. Stop the existing game safely before launching the updated JAR." }
if (Test-NroLocalPort $bridgePort) { throw "Admin API port $bridgePort is already in use. Check which game process owns this API before launching another game." }
if (-not (Test-Path -LiteralPath (Join-Path $serverDirectory 'lib') -PathType Container)) { throw 'Game lib folder not found beside Config.properties.' }
if (-not (Test-Path -LiteralPath $keyFile -PathType Leaf)) {
    $bytes = New-Object byte[] 24
    $rng = [Security.Cryptography.RandomNumberGenerator]::Create()
    try { $rng.GetBytes($bytes) } finally { $rng.Dispose() }
    $key = [BitConverter]::ToString($bytes).Replace('-', '').ToLowerInvariant()
    $temporary = $keyFile + '.' + [Guid]::NewGuid().ToString('N') + '.tmp'
    try {
        [IO.File]::WriteAllText($temporary, $key, [Text.Encoding]::ASCII)
        try { [IO.File]::Move($temporary, $keyFile) }
        catch [IO.IOException] { if (-not (Test-Path -LiteralPath $keyFile -PathType Leaf)) { throw } }
    } finally { if (Test-Path -LiteralPath $temporary -PathType Leaf) { Remove-Item -LiteralPath $temporary } }
}
$null = Read-NroBridgeKey $keyFile
if (-not $JavaPath) {
    $command = Get-Command java.exe -CommandType Application -ErrorAction Stop | Select-Object -First 1
    $JavaPath = $command.Source
}
$previousKeyFile = $env:NRO_GAME_ADMIN_KEYFILE
$previousPort = $env:NRO_GAME_ADMIN_PORT
Push-Location -LiteralPath $serverDirectory
try {
    $env:NRO_GAME_ADMIN_KEYFILE = $keyFile
    $env:NRO_GAME_ADMIN_PORT = [string]$bridgePort
    & $JavaPath -server -cp "$JarFile;$serverDirectory/lib/*" server.ServerManager --prepare-database
    if ($LASTEXITCODE -ne 0) { throw "Game process exited with code $LASTEXITCODE. Check its console output above." }
} finally {
    $env:NRO_GAME_ADMIN_KEYFILE = $previousKeyFile
    $env:NRO_GAME_ADMIN_PORT = $previousPort
    Pop-Location
}
