$ErrorActionPreference='Stop'
$root=(Resolve-Path (Join-Path $PSScriptRoot '../../..')).Path
& (Join-Path $PSScriptRoot 'serve_academic.ps1') -Action Check
if($LASTEXITCODE -ne 0){throw 'Academic preflight failed'}
$url='http://100.124.207.117:8001/api/mobile/v1'
$response=& curl.exe --silent --show-error --max-time 15 -H 'Accept: application/json' --write-out "`n%{http_code}" "$url/auth/me"
if($LASTEXITCODE -ne 0 -or @($response)[-1] -ne '401'){throw 'Academic HTTP must return 401 without authentication'}
$env:JAVA_HOME=Join-Path $env:USERPROFILE 'development/jdk17'
$flutter=Join-Path $env:USERPROFILE 'development/flutter/bin/flutter.bat'
Push-Location (Join-Path $root 'mobile_apps/saico_vehiculos_mobile')
try {
    & $flutter build apk --debug --no-pub "--dart-define=API_BASE_URL=$url" '--dart-define=USE_MOCK_DATA=false'
    if($LASTEXITCODE -ne 0){throw 'Academic APK build failed'}
    Copy-Item 'build/app/outputs/flutter-apk/app-debug.apk' 'build/app/outputs/flutter-apk/app-fase5-2-debug.apk'
    Get-FileHash 'build/app/outputs/flutter-apk/app-fase5-2-debug.apk' -Algorithm SHA256 | Format-List
} finally { Pop-Location }
