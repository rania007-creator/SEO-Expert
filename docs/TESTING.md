# Testing

- Suites: `Unit`, `Feature`, `Security` (`phpunit.xml`), MySQL database `seo_expert_test`.
- Run: `php artisan test` or `php tools/composer.phar check` (Pint + PHPStan + tests).
- External services are never called in tests; fakes live behind `App\Contracts\*`.
- Test results per module: `docs/module-reports/`.
