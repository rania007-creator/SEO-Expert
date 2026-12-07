<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Enums\IssueGroup;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Models\Issue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** The filters of the issue lists and exports. One place, so the screen, the CSV and the JSON show the same rows. */
class IssueFilter
{
    /** @return array{q: string, severity: string, group: string, status: string, rule: string, change: string} */
    public static function filters(Request $request): array
    {
        $in = fn (string $key, array $allowed) => in_array($request->query($key), $allowed, true) ? (string) $request->query($key) : '';
        $rule = strtoupper((string) $request->query('rule', ''));

        return [
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 200),
            'severity' => $in('severity', IssueSeverity::values()),
            'group' => $in('group', IssueGroup::values()),
            'status' => $in('status', IssueStatus::values()),
            'rule' => preg_match('/^[A-Z0-9_]{1,64}$/', $rule) ? $rule : '',
            'change' => $in('change', ['new', 'regressed']),
        ];
    }

    /**
     * @param  Builder<Issue>  $query
     * @param  array<string, string>  $filters
     * @return Builder<Issue>
     */
    public static function apply(Builder $query, array $filters): Builder
    {
        $like = fn (string $v) => '%'.addcslashes($v, '%_\\').'%';

        return $query
            ->when($filters['q'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(evidence, '$.url')) LIKE ?", [$like($filters['q'])])
                ->orWhere('rule_code', 'like', $like(strtoupper(str_replace(' ', '_', $filters['q'])))))
            )
            ->when($filters['severity'] !== '', fn ($q) => $q->where('severity', $filters['severity']))
            ->when($filters['group'] !== '', fn ($q) => $q->where('group', $filters['group']))
            ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['rule'] !== '', fn ($q) => $q->where('rule_code', $filters['rule']))
            ->when($filters['change'] === 'new', fn ($q) => $q->whereColumn('first_seen_at', 'last_seen_at')->where('is_regression', false))
            ->when($filters['change'] === 'regressed', fn ($q) => $q->where('is_regression', true));
    }
}
