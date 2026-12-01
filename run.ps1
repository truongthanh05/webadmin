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
$keyFolder = if ($env:NRO_ADMIN_KEY_DIR) { $env:NRO_ADMIN_KEY_DIR } else { $PSScriptRoot }
if (-not (Test-Path -LiteralPath $keyFolder -PathType Container)) { New-Item -ItemType Directory -Path $keyFolder | Out-Null }
$keyFiles = @((Join-Path $keyFolder '.panel-key-1'), (Join-Path $keyFolder '.panel-key-2'))
foreach ($keyFile in $keyFiles) {
    if (-not (Test-Path -LiteralPath $keyFile)) {
        $bytes = New-Object byte[] 24
        $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
        try { $rng.GetBytes($bytes) } finally { $rng.Dispose() }
        $generated = [BitConverter]::ToString($bytes).Replace('-', '').ToLowerInvariant()
        $temporary = $keyFile + '.' + [Guid]::NewGuid().ToString('N') + '.tmp'
        try {
            [System.IO.File]::WriteAllText($temporary, $generated)
            try { [System.IO.File]::Move($temporary, $keyFile) }
            catch [System.IO.IOException] { if (-not (Test-Path -LiteralPath $keyFile -PathType Leaf)) { throw } }
        } finally { if (Test-Path -LiteralPath $temporary -PathType Leaf) { Remove-Item -LiteralPath $temporary } }
    }
}
$first = (Get-Content -LiteralPath $keyFiles[0] -Raw).Trim()
$second = (Get-Content -LiteralPath $keyFiles[1] -Raw).Trim()
if ($first -cnotmatch '^[0-9a-f]{48}$' -or $second -cnotmatch '^[0-9a-f]{48}$' -or $first -ceq $second) {
    throw 'Invalid or duplicate user keys. Check webadmin_update/.panel-key-1 and .panel-key-2.'
}
if ($InitializeKey) { return $keyFiles }
if ($PublicUrl) {
    $parsed = $null
    if (-not [Uri]::TryCreate($PublicUrl, [UriKind]::Absolute, [ref]$parsed) -or $parsed.Scheme -ne 'https' -or
        $parsed.AbsolutePath -ne '/' -or $parsed.Query -or $parsed.Fragment -or $parsed.UserInfo) {
        throw 'PublicUrl must be an HTTPS origin, such as https://your-domain.ngrok-free.app, without a path or query.'
    }
    $PublicUrl = $parsed.GetLeftPart([UriPartial]::Authority).TrimEnd('/')
}
Write-Host "NRO Admin Update  http://127.0.0.1:$Port" -ForegroundColor Cyan
Write-Host ('USER 1 KEY: ' + $first)
Write-Host ('USER 2 KEY: ' + $second)
Write-Host 'One key per person. Each key permits only one active browser session.'
if ($PublicUrl) { Write-Host ('Public URL: ' + $PublicUrl) }
if ($ShowKeys) { return }
$php = Get-Command php -CommandType Application -ErrorAction SilentlyContinue | Select-Object -First 1
if (-not $php) { throw 'PHP 8.1+ (pdo_mysql, mbstring) must be on PATH. Use the Laragon terminal.' }
$resolvedConfig = & $php.Source -r 'try { require $argv[1]; echo PanelPaths::configFile(); } catch (Throwable $error) { fwrite(STDERR, $error->getMessage()); exit(1); }' "$PSScriptRoot/PanelPaths.php"
if ($LASTEXITCODE -ne 0) { throw 'Cannot locate database config. Start with -ConfigFile pointing to the actual Config.properties file.' }
Write-Host ('Database config: ' + $resolvedConfig)
$env:NRO_PANEL_PORT = [string]$Port
$env:NRO_ADMIN_PUBLIC_URL = $PublicUrl
& $php.Source -d display_errors=0 -S "127.0.0.1:$Port" -t "$PSScriptRoot/public" "$PSScriptRoot/router.php"
exit $LASTEXITCODE
