<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\AlertSeverity;

/** One active cause found by a rule. `seed` identifies the cause (fingerprint); `occurrence` changes when the same cause happens again. */
final class AlertFinding
{
    /** @param array<string, mixed> $data */
    public function __construct(
        public readonly string $seed,
        public readonly AlertSeverity $severity,
        public readonly string $title,
        public readonly string $message,
        public readonly array $data = [],
        public readonly ?string $occurrence = null,
    ) {}
}
