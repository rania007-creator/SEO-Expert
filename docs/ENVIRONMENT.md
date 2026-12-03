# Environment (recorded 2026-12-02)

| Tool | Version | Notes |
|---|---|---|
| PHP | 8.3.37 NTS (winget `PHP.PHP.NTS.8.3`) | `php.ini` created from `php.ini-development`. `gd`, `intl`, `sodium` are **disabled**: Windows Application Control blocks those DLLs. dompdf works without gd (no raster image embedding); revisit in Module 12. |
| Composer | 2.11.3 | `tools/composer.phar` (git-ignored). Run `php tools/composer.phar <cmd>`. |
| Node / npm | 24.19.0 / 11.17.0 | |
| Git | 2.55.0 | |
| MySQL | 8.4.9 (winget `Oracle.MySQL`) | Binaries only, no Windows service. Data dir is `.mysql/data` (git-ignored); start with `tools/start-mysql.ps1`. `root` has an empty password (local dev only). |
| Redis | not installed | Database drivers are used (`QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `SESSION_DRIVER=database`). Code does not depend on Redis-only features. |

Databases: `seo_expert`, `seo_expert_test` (utf8mb4_unicode_ci).

## Starting the dev stack
1. `powershell -ExecutionPolicy Bypass -File tools/start-mysql.ps1` (the default execution policy blocks unsigned scripts)
2. `php tools/composer.phar dev` (serve + queue worker + scheduler + vite)
