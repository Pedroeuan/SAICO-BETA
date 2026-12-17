param([ValidateSet('Start','Check')][string]$Action='Check')
$ErrorActionPreference='Stop'
$root=(Resolve-Path (Join-Path $PSScriptRoot '../../..')).Path
$private=Join-Path $root 'storage/app/academic_historical/fase5_2/server_config.private.json'
$config=Get-Content -LiteralPath $private -Raw | ConvertFrom-Json
foreach($property in $config.PSObject.Properties) { [Environment]::SetEnvironmentVariable($property.Name,[string]$property.Value,'Process') }
if($env:DB_PORT -ne '3307' -or $env:DB_DATABASE -ne 'saico_beta_academic_f52') { throw 'Unexpected academic database configuration' }
$tailscale= & 'C:\Program Files\Tailscale\tailscale.exe' status --json | ConvertFrom-Json
if($tailscale.BackendState -ne 'Running' -or $tailscale.Self.TailscaleIPs -notcontains '100.124.207.117') { throw 'Expected Tailscale address is unavailable; no network configuration changed.' }
if($Action -eq 'Start') {
    & C:\xampp\php\php.exe (Join-Path $root 'artisan') serve --host=100.124.207.117 --port=8001
    if($LASTEXITCODE -ne 0){throw 'Academic Laravel failed'}
} else {
    & C:\xampp\php\php.exe (Join-Path $PSScriptRoot 'check_academic.php')
    if($LASTEXITCODE -ne 0){throw 'Academic preflight failed'}
}
