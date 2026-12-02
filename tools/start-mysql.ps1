# Starts the project-local MySQL 8.4 server (data in .mysql/data). Run from the project root.
$base = 'C:\Program Files\MySQL\MySQL Server 8.4'
$root = Split-Path $PSScriptRoot -Parent
$data = Join-Path $root '.mysql\data'
if (Get-Process mysqld -ErrorAction SilentlyContinue) { Write-Host 'mysqld already running'; exit 0 }
Start-Process -FilePath "$base\bin\mysqld.exe" -ArgumentList "--basedir=`"$base`"", "--datadir=`"$data`"", '--port=3306', '--bind-address=127.0.0.1', '--console' -WindowStyle Hidden -RedirectStandardError (Join-Path $root '.mysql\mysqld.log')
Write-Host 'mysqld started on 127.0.0.1:3306'
