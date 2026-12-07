<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Enums\IssueSeverity;
use Generator;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs every registered rule. A rule that throws is logged and recorded in $errors; the other rules still run.
 * Duplicate fingerprints (two rules paths reporting the same thing) are dropped.
 */
class RuleEngine
{
    /** @var list<array{rule: string, error: string}> */
    public array $errors = [];

    public function __construct(private RuleRegistry $registry) {}

    /** @return Generator<int, array{rule: Rule, severity: IssueSeverity, data: IssueData, fingerprint: string}> */
    public function run(CrawlContext $ctx): Generator
    {
        $this->errors = [];
        $seen = [];

        foreach ($this->registry->all() as $rule) {
            try {
                foreach ($rule->evaluate($ctx) as $data) {
                    $fingerprint = $data->fingerprint($rule->code());
                    if (isset($seen[$fingerprint])) {
                        continue;
                    }
                    $seen[$fingerprint] = true;

                    yield ['rule' => $rule, 'severity' => $data->severity ?? $rule->severity(), 'data' => $data, 'fingerprint' => $fingerprint];
                }
            } catch (Throwable $e) {
                // Issues of this rule found before the failure were already yielded; the rest of the rule is skipped.
                report($e);
                Log::warning('Audit rule failed', ['rule' => $rule->code(), 'crawl_id' => $ctx->crawl->id, 'error' => $e->getMessage()]);
                $this->errors[] = ['rule' => $rule->code(), 'error' => 'The rule could not be completed.'];
            }
        }
    }
}
