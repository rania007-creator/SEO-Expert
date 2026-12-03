# Runs the test suite with a clean environment.
# Why: variables exported in the shell (DB_DATABASE, APP_ENV, ... copied from .env) override phpunit.xml and
# .env.testing, which makes RefreshDatabase wipe the DEVELOPMENT database. This script removes them first.
# Usage:  powershell -ExecutionPolicy Bypass -File tools/test.ps1 [artisan test arguments]
$names = Get-ChildItem Env: | Where-Object { $_.Name -match '^(APP_|DB_|CACHE_|QUEUE_|MAIL_|SESSION_|LOG_|REDIS_|BCRYPT|BROADCAST|FILESYSTEM|CRAWLER_|LLM_|ADMIN_|VITE_|MEMCACHED|AWS_|PULSE|TELESCOPE|NIGHTWATCH)' } | ForEach-Object Name
foreach ($n in $names) { Remove-Item "Env:$n" }
Set-Location (Split-Path $PSScriptRoot -Parent)
php -d memory_limit=512M artisan test @args
exit $LASTEXITCODE
