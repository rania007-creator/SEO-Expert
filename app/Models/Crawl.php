<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AnalysisStatus;
use App\Enums\CrawlStatus;
use App\Enums\CrawlTrigger;
use Database\Factories\CrawlFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $project_id
 * @property int|null $started_by
 * @property CrawlStatus $status
 * @property CrawlTrigger $trigger
 * @property int|null $active_project_id
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $archived_at
 * @property int $pages_found
 * @property int $pages_crawled
 * @property int $queue_size
 * @property int $errors_count
 * @property int $progress_pct
 * @property array<string, mixed>|null $config_snapshot
 * @property list<string>|null $warnings
 * @property string|null $error_message
 * @property array<string, mixed>|null $site_facts
 * @property AnalysisStatus|null $analysis_status
 * @property string|null $analysis_error
 * @property Carbon|null $analyzed_at
 * @property list<array{rule: string, error: string}>|null $rule_errors
 */
class Crawl extends Model
{
    /** @use HasFactory<CrawlFactory> */
    use HasFactory;

    /** Nothing is mass-assigned from requests; services set these explicitly. */
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => CrawlStatus::class,
            'trigger' => CrawlTrigger::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'archived_at' => 'datetime',
            'config_snapshot' => 'array',
            'warnings' => 'array',
            'site_facts' => 'array',
            'analysis_status' => AnalysisStatus::class,
            'analyzed_at' => 'datetime',
            'rule_errors' => 'array',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /** @return HasMany<Page, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }

    /** @return HasMany<SitemapEntry, $this> */
    public function sitemapEntries(): HasMany
    {
        return $this->hasMany(SitemapEntry::class);
    }

    /** @return HasMany<Issue, $this> */
    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    /** @return HasOne<CrawlScore, $this> */
    public function score(): HasOne
    {
        return $this->hasOne(CrawlScore::class);
    }

    public function siteFact(string $key, mixed $default = null): mixed
    {
        return ($this->site_facts ?? [])[$key] ?? $default;
    }

    public function config(string $key, mixed $default = null): mixed
    {
        return ($this->config_snapshot ?? [])[$key] ?? $default;
    }

    public function durationSeconds(): ?int
    {
        if (! $this->started_at) {
            return null;
        }

        return (int) $this->started_at->diffInSeconds($this->finished_at ?? now(), true);
    }

    public function addWarning(string $warning): void
    {
        $warnings = $this->warnings ?? [];
        if (! in_array($warning, $warnings, true) && count($warnings) < 50) {
            $warnings[] = $warning;
            $this->warnings = $warnings;
        }
    }
}
