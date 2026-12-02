# SEO EXPERT

AI-powered SEO analysis, strategy and automation SaaS (Laravel 12). Controlled automation:
rules find facts, AI explains them, humans decide, and nothing changes on a website without approval.

`ANALYZE → RECOMMEND → APPROVE → EXECUTE → VERIFY → MONITOR`

## Requirements
PHP 8.2+ (8.3 recommended), Composer 2, Node 20+, MySQL 8 / MariaDB 10.6+. Redis optional.

## Setup
```bash
composer install
cp .env.example .env && php artisan key:generate   # then set DB_USERNAME / DB_PASSWORD
php artisan migrate --seed
npm install && npm run build
composer dev        # server + queue worker + scheduler + vite
```
Windows notes (PHP/MySQL install, MySQL start script): `docs/ENVIRONMENT.md`.

## Tests and quality
```bash
composer check      # Pint + PHPStan (Larastan) + PHPUnit
```

## Structure and process
- Build plan: `CLAUDE_CODE_IMPLEMENTATION_GUIDE.md`; progress: `PROGRESS.md` (`php tools/progress.php`).
- Docs: `docs/` (ENVIRONMENT, DECISIONS, ARCHITECTURE, TESTING, API, module reports).

## Credits
BS Software Engineering final year project, PMAS-Arid Agriculture University Rawalpindi (UIIT).
Students: Aqeela Irfan (23-ARID-781), Fizzah Fatima (23-ARID-796), Rania Asghar (23-ARID-853).
Supervisor: Muhammad Azhar.
