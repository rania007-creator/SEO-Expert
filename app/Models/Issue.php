<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\IssueGroup;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One problem found by one rule in one crawl. Evidence holds text taken from the crawled site: always escape it.
 *
 * @property int $id
 * @property int $crawl_id
 * @property int $project_id
 * @property int|null $page_id
 * @property string $rule_code
 * @property IssueGroup $group
 * @property IssueSeverity $severity
 * @property array<string, mixed>|null $evidence
 * @property IssueStatus $status
 * @property bool $is_regression
 * @property string|null $ignore_reason
 * @property int|null $ignored_by
 * @property Carbon|null $ignored_at
 * @property Carbon|null $first_seen_at
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $fixed_at
 * @property string $fingerprint
 */
class Issue extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'group' => IssueGroup::class,
            'severity' => IssueSeverity::class,
            'status' => IssueStatus::class,
            'evidence' => 'array',
            'is_regression' => 'boolean',
            'ignored_at' => 'datetime',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'fixed_at' => 'datetime',
        ];
    }

    /** sha1(rule_code|page_url_hash|discriminator): stable across crawls, so the lifecycle can be followed. */
    public static function fingerprint(string $ruleCode, string $pageUrlHash, string $discriminator = ''): string
    {
        return sha1($ruleCode.'|'.$pageUrlHash.'|'.$discriminator);
    }

    /** @return BelongsTo<Crawl, $this> */
    public function crawl(): BelongsTo
    {
        return $this->belongsTo(Crawl::class);
    }

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /** @return BelongsTo<User, $this> */
    public function ignoredByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ignored_by');
    }

    /** @param Builder<Issue> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', IssueStatus::Open->value);
    }

    /** @param Builder<Issue> $query */
    public function scopeForProject(Builder $query, Project|int $project): void
    {
        $query->where('project_id', $project instanceof Project ? $project->id : $project);
    }

    /** @param Builder<Issue> $query */
    public function scopeSeverity(Builder $query, IssueSeverity|string $severity): void
    {
        $query->where('severity', $severity instanceof IssueSeverity ? $severity->value : $severity);
    }
}
