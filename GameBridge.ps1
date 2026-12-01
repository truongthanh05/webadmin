# Shared local configuration helpers. Never print the internal bridge key or DB password.
function Resolve-NroConfig([string]$ConfigFile) {
    if (-not $ConfigFile) { $ConfigFile = $env:NRO_ADMIN_CONFIG }
    if (-not $ConfigFile) {
        $parent = Split-Path -Parent $PSScriptRoot
        $candidates = @('C:/NROServer/site/NRONG_source/SRC_NRO/Config.properties',
            "$parent/SRC_NRO/Config.properties", "$parent/NRONG_source/SRC_NRO/Config.properties",
            "$parent/site/NRONG_source/SRC_NRO/Config.properties")
        foreach ($candidate in $candidates) { if (Test-Path -LiteralPath $candidate -PathType Leaf) { $ConfigFile = $candidate; break } }
    }
    if ($ConfigFile -and (Test-Path -LiteralPath $ConfigFile -PathType Container)) { $ConfigFile = Join-Path $ConfigFile 'Config.properties' }
    if (-not $ConfigFile -or -not (Test-Path -LiteralPath $ConfigFile -PathType Leaf)) {
        throw 'Config.properties not found. Pass -ConfigFile with the actual full path on this VPS.'
    }
    return (Resolve-Path -LiteralPath $ConfigFile).Path
}

function Test-NroLocalPort([int]$Port) {
    $client = [Net.Sockets.TcpClient]::new()
    try {
        $task = $client.ConnectAsync('127.0.0.1', $Port)
        return $task.Wait(300) -and $client.Connected
    } catch { return $false }
    finally { $client.Dispose() }
}

function Get-NroConnection([string]$ConfigFile) {
    $values = @{}
    foreach ($line in [IO.File]::ReadAllLines($ConfigFile)) {
        if ($line -match '^\s*(database\.name|server\.port)\s*=\s*([^#\s]+)\s*$') { $values[$Matches[1]] = $Matches[2] }
    }
    $gamePort = 0
    if (-not $values['database.name'] -or -not [int]::TryParse($values['server.port'], [ref]$gamePort) -or $gamePort -lt 1 -or $gamePort -gt 65535) {
        throw 'The selected Config.properties must contain database.name and server.port.'
    }
    return [pscustomobject]@{ Database = $values['database.name']; GamePort = $gamePort }
}

function Resolve-NroBridgeKey([string]$ServerDirectory) {
    if ($env:NRO_GAME_ADMIN_KEYFILE) { return [IO.Path]::GetFullPath($env:NRO_GAME_ADMIN_KEYFILE) }
    $legacy = Join-Path (Split-Path -Parent $ServerDirectory) 'web/.panel-key'
    if (Test-Path -LiteralPath $legacy -PathType Leaf) { return [IO.Path]::GetFullPath($legacy) }
    return Join-Path $ServerDirectory '.admin-bridge.key'
}

function Read-NroBridgeKey([string]$KeyFile) {
    if (-not (Test-Path -LiteralPath $KeyFile -PathType Leaf)) { throw 'Internal API key file is missing. Start game with start-game.bat first.' }
    $key = [IO.File]::ReadAllText($KeyFile).Trim()
    if ($key -cnotmatch '^[0-9a-f]{48}$') { throw 'Invalid internal API key file. Do not replace it with a web login key.' }
    return $key
}

function Test-NroOperationsJar([string]$JarFile) {
    if (-not (Test-Path -LiteralPath $JarFile -PathType Leaf)) {
        throw "JAR not found: $JarFile. Copy server/SRC_NRO-power-v2.jar from the update ZIP into the game's SRC_NRO folder, or pass -JarFile."
    }
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $archive = [IO.Compression.ZipFile]::OpenRead($JarFile)
    try {
        foreach ($name in @('AdminControl', 'AdminMobs', 'AdminGiftcodes')) {
            if ($null -eq $archive.GetEntry("server/$name.class")) { throw 'This JAR lacks the new admin operations API. Select the JAR from ADMIN_OPERATIONS update ZIP.' }
        }
        $entry = $archive.GetEntry('server/AdminPanelBridge.class')
        if ($null -eq $entry) { throw 'This JAR has no admin bridge.' }
        $reader = [IO.StreamReader]::new($entry.Open(), [Text.Encoding]::UTF8)
        try { $content = $reader.ReadToEnd() } finally { $reader.Dispose() }
        if (-not $content.Contains('GET /admin/mobs') -or -not $content.Contains('operationsVersion')) {
            throw 'This JAR has an old AdminPanelBridge. Select the JAR from ADMIN_OPERATIONS update ZIP.'
        }
    } finally { $archive.Dispose() }
}
