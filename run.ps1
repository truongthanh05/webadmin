param(
    [ValidateRange(1024, 65535)][int]$Port = 8790,
    [string]$PublicUrl = '',
    [string]$ConfigFile = '',
    [switch]$InitializeKey,
    [switch]$ShowKeys
)
$ErrorActionPreference = 'Stop'
if ($ConfigFile) {
    if (Test-Path -LiteralPath $ConfigFile -PathType Container) { $ConfigFile = Join-Path $ConfigFile 'Config.properties' }
    if (-not (Test-Path -LiteralPath $ConfigFile -PathType Leaf)) { throw "Config.properties not found: $ConfigFile" }
    $env:NRO_ADMIN_CONFIG = (Resolve-Path -LiteralPath $ConfigFile).Path
}
if ($PublicUrl) {
    $parsed = $null
    if (-not [Uri]::TryCreate($PublicUrl, [UriKind]::Absolute, [ref]$parsed) -or $parsed.Scheme -ne 'https' -or
        $parsed.AbsolutePath -ne '/' -or $parsed.Query -or $parsed.Fragment -or $parsed.UserInfo) {
        throw 'PublicUrl must be an HTTPS origin, such as https://your-domain.ngrok-free.app, without a path or query.'
    }
    $PublicUrl = $parsed.GetLeftPart([UriPartial]::Authority).TrimEnd('/')
}
if (-not $ShowKeys -and -not $InitializeKey) {
    $php = Get-Command php -CommandType Application -ErrorAction SilentlyContinue | Select-Object -First 1
    if (-not $php) { throw 'PHP 8.1+ (pdo_mysql, mbstring) must be on PATH. Use the Laragon terminal.' }
    $resolvedConfig = & $php.Source -r 'try { require $argv[1]; echo PanelPaths::configFile(); } catch (Throwable $error) { fwrite(STDERR, $error->getMessage()); exit(1); }' "$PSScriptRoot/PanelPaths.php"
    if ($LASTEXITCODE -ne 0) { throw 'Cannot locate database config. Start with -ConfigFile pointing to the actual Config.properties file.' }
    # A second launch must not replace keys while the existing panel is using them.
    $probe = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, $Port)
    try { $probe.Start() } finally { $probe.Stop() }
}
$keyFolder = if ($env:NRO_ADMIN_KEY_DIR) { $env:NRO_ADMIN_KEY_DIR } else { $PSScriptRoot }
if (-not (Test-Path -LiteralPath $keyFolder -PathType Container)) { New-Item -ItemType Directory -Path $keyFolder | Out-Null }
$keyFiles = @((Join-Path $keyFolder '.panel-key-1'), (Join-Path $keyFolder '.panel-key-2'))
$launchLock = $null
try {
    if (-not $ShowKeys) {
        try {
            $launchLock = [System.IO.File]::Open((Join-Path $keyFolder '.panel-key.startup.lock'),
                [System.IO.FileMode]::OpenOrCreate, [System.IO.FileAccess]::ReadWrite, [System.IO.FileShare]::None)
        } catch [System.IO.IOException] {
            throw 'Another panel is using these key files. Stop it before starting a new panel.'
        }
        $previous = @($keyFiles | Where-Object { Test-Path -LiteralPath $_ -PathType Leaf } |
            ForEach-Object { ([System.IO.File]::ReadAllText($_)).Trim() })
        $newKeys = @()
        $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
        try {
            foreach ($keyFile in $keyFiles) {
                do {
                    $bytes = New-Object byte[] 24
                    $rng.GetBytes($bytes)
                    $generated = [BitConverter]::ToString($bytes).Replace('-', '').ToLowerInvariant()
                } while ($previous -ccontains $generated -or $newKeys -ccontains $generated)
                $newKeys += $generated
            }
        } finally { $rng.Dispose() }
        for ($index = 0; $index -lt $keyFiles.Count; $index++) {
            $keyFile = $keyFiles[$index]
            $temporary = $keyFile + '.' + [Guid]::NewGuid().ToString('N') + '.tmp'
            try {
                [System.IO.File]::WriteAllText($temporary, $newKeys[$index])
                if (Test-Path -LiteralPath $keyFile -PathType Leaf) {
                    [System.IO.File]::Replace($temporary, $keyFile, [NullString]::Value)
                } else {
                    [System.IO.File]::Move($temporary, $keyFile)
                }
            } finally { if (Test-Path -LiteralPath $temporary -PathType Leaf) { Remove-Item -LiteralPath $temporary } }
        }
    }
    $first = (Get-Content -LiteralPath $keyFiles[0] -Raw).Trim()
    $second = (Get-Content -LiteralPath $keyFiles[1] -Raw).Trim()
    if ($first -cnotmatch '^[0-9a-f]{48}$' -or $second -cnotmatch '^[0-9a-f]{48}$' -or $first -ceq $second) {
        throw 'Invalid or duplicate user keys. Start the panel again to generate two new keys.'
    }
    if ($InitializeKey) { return $keyFiles }
    Write-Host "NRO Admin Update  http://127.0.0.1:$Port" -ForegroundColor Cyan
    Write-Host ('USER 1 KEY: ' + $first)
    Write-Host ('USER 2 KEY: ' + $second)
    if (-not $ShowKeys) { Write-Host 'Two new random keys on every startup. Previous keys and sessions are no longer valid.' }
    Write-Host 'One key per person. Each key permits only one active browser session.'
    if ($PublicUrl) { Write-Host ('Public URL: ' + $PublicUrl) }
    if ($ShowKeys) { return }
    Write-Host ('Database config: ' + $resolvedConfig)
    $env:NRO_PANEL_PORT = [string]$Port
    $env:NRO_ADMIN_PUBLIC_URL = $PublicUrl
    & $php.Source -d display_errors=0 -S "127.0.0.1:$Port" -t "$PSScriptRoot/public" "$PSScriptRoot/router.php"
    $panelExitCode = $LASTEXITCODE
} finally { if ($null -ne $launchLock) { $launchLock.Dispose() } }
exit $panelExitCode
