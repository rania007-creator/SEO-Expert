# Architecture

Thin controllers, service classes, adapters for every external system (interfaces in `App\Contracts`, fakes bound in the testing environment).

Pipeline: `ANALYZE → RECOMMEND → APPROVE → EXECUTE → VERIFY → MONITOR`.

See CLAUDE_CODE_IMPLEMENTATION_GUIDE.md §4.7 for the folder layout. Cross-cutting pieces so far:
- `App\Support\Clock`, `App\Support\Queues`
- `App\Enums\*` (backed string enums stored as strings)
- `config/seo.php` (thresholds, weights, limits, risk map)
- `App\Services\Audit\AuditLogger` + append-only `AuditLog` model (no foreign keys, update/delete throw)
