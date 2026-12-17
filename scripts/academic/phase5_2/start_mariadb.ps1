$ErrorActionPreference='Stop'
$root=(Resolve-Path (Join-Path $PSScriptRoot '../../..')).Path
$ini=Join-Path $root 'storage/app/academic_historical/fase5_2/mariadb/data/my.ini'
if(-not(Test-Path $ini)){throw 'Independent data directory not initialized'}
# No service registration, no installation changes and no XAMPP system tables.
& C:\xampp\mysql\bin\mysqld.exe "--defaults-file=$ini" --standalone
if($LASTEXITCODE -ne 0){throw 'Independent MariaDB failed; do not launch another copy on this port'}
