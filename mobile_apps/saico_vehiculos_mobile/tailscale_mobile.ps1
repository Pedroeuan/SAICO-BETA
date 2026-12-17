param(
    [ValidateSet('Check', 'Start', 'Build')]
    [string]$Action = 'Check'
)

$ErrorActionPreference = 'Stop'
# Stable device identity, not the Wi-Fi address. Changing networks needs no rebuild.
$serverIp = '100.124.207.117'
$port = 8000
$apiUrl = "http://${serverIp}:${port}/api/mobile/v1"
$mobileRoot = $PSScriptRoot
$projectRoot = (Resolve-Path (Join-Path $mobileRoot '../..')).Path
$tailscale = Join-Path $env:ProgramFiles 'Tailscale/tailscale.exe'
if (-not (Test-Path $tailscale)) {
    $tailscale = (Get-Command tailscale -ErrorAction Stop).Source
}
$statusText = & $tailscale status --json
if ($LASTEXITCODE -ne 0) { throw 'Cannot read Tailscale status.' }
$status = $statusText | ConvertFrom-Json
if ($status.BackendState -ne 'Running' -or
    -not $status.Self.Online -or
    $status.Self.TailscaleIPs -notcontains $serverIp) {
    throw "Connect this Windows device to Tailscale with its expected IP $serverIp."
}

Push-Location $projectRoot
try {
    # Only local development and loopback MySQL. No migrations or writes.
    $preflight = @'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$connection = config('database.default');
$host = config('database.connections.'.$connection.'.host');
if (!$app->environment('local') || $connection !== 'mysql' ||
    !in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
    fwrite(STDERR, "Refusing non-local environment or non-loopback MySQL.\n");
    exit(1);
}
try {
    Illuminate\Support\Facades\DB::select('SELECT 1 AS connection_ok');
    echo "Local MySQL: OK\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Local MySQL is unavailable. Start MySQL in XAMPP.\n");
    exit(1);
}
'@
    $preflight | & php
    if ($LASTEXITCODE -ne 0) { throw 'Backend preflight failed.' }

    if ($Action -eq 'Start') {
        Write-Host "Starting local Laravel on $apiUrl (Tailscale interface only)."
        Write-Host 'Keep this terminal open; Ctrl+C stops Laravel. No firewall changes are made.'
        & php artisan serve "--host=$serverIp" "--port=$port"
        if ($LASTEXITCODE -ne 0) { throw 'Laravel could not start. Check for an existing listener.' }
    } else {
        $response = & curl.exe --silent --show-error --max-time 15 `
            -H 'Accept: application/json' --write-out "`n%{http_code}" "$apiUrl/auth/me"
        if ($LASTEXITCODE -ne 0) { throw 'API is unreachable. Run this script with -Action Start in another terminal.' }
        $lines = @($response)
        if ($lines[-1] -ne '401') { throw "Expected unauthenticated HTTP 401; got $($lines[-1])." }
        $body = ($lines[0..($lines.Count - 2)] -join "`n") | ConvertFrom-Json
        if (-not $body.message) { throw 'The API did not return an authentication JSON response.' }
        Write-Host "Private API: HTTP 401 JSON OK ($apiUrl)."
        Write-Host 'This verifies Windows -> API, not Android or the tailnet access policy.'

        if ($Action -eq 'Build') {
            $flutterHome = Join-Path $env:USERPROFILE 'development/flutter'
            $javaHome = Join-Path $env:USERPROFILE 'development/jdk17'
            if (Test-Path $javaHome) { $env:JAVA_HOME = $javaHome }
            $flutter = Join-Path $flutterHome 'bin/flutter.bat'
            if (-not (Test-Path $flutter)) { $flutter = (Get-Command flutter -ErrorAction Stop).Source }
            Set-Location $mobileRoot
            & $flutter build apk --debug --no-pub "--dart-define=API_BASE_URL=$apiUrl" '--dart-define=USE_MOCK_DATA=false'
            if ($LASTEXITCODE -ne 0) { throw 'Flutter build failed.' }
            $apk = Join-Path $mobileRoot 'build/app/outputs/flutter-apk/app-debug.apk'
            Write-Host "APK: $apk"
            Get-FileHash $apk -Algorithm SHA256 | Format-List
        }
    }
} finally {
    Pop-Location
}
