<?php

declare(strict_types=1);

namespace App\Services\Keywords;

use App\Enums\SearchIntent;
use App\Models\Keyword;
use App\Models\Project;
use App\Services\Audit\AuditLogger;
use App\Services\Content\IntentClassifier;
use App\Services\Google\MetricNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Manual keyword management (M6.2, M6.6): add, bulk import, edit (tracking, tags, intent, target URL) and delete.
 * Validation of user input happens in the form requests / CsvKeywordParser; this class trusts its inputs and keeps the data consistent
 * (normalised text, unique per project, figures and history computed right away from the imported search data).
 */
class KeywordManager
{
    public function __construct(
        private IntentClassifier $classifier, private KeywordSyncService $sync, private RankingSnapshotService $snapshots, private AuditLogger $audit,
    ) {}

    public static function normalize(string $keyword): string
    {
        return MetricNormalizer::query($keyword);
    }

    /** Text as stored for display: trimmed, whitespace collapsed, case kept (the 255 character limit is validated by the callers). */
    public static function clean(string $keyword): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_scrub($keyword, 'UTF-8')));
    }

    /** @param list<string> $tags @return list<string> */
    public static function tags(array $tags): array
    {
        $out = [];
        foreach ($tags as $t) {
            $t = mb_substr(mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $t))), 0, 30);
            if ($t !== '' && ! in_array($t, $out, true)) {
                $out[] = $t;
            }
        }

        return array_slice($out, 0, (int) config('seo.keywords.max_tags'));
    }

    /** @param array{keyword: string, url?: string|null, tags?: list<string>, tracked?: bool} $data */
    public function add(Project $project, array $data, string $source = 'manual'): Keyword
    {
        $keyword = DB::transaction(function () use ($project, $data, $source) {
            $text = self::clean($data['keyword']);
            $k = Keyword::create([
                'project_id' => $project->id, 'keyword' => $text, 'normalized' => self::normalize($text),
                'intent' => $this->classifier->classify($text, IntentClassifier::contextFor($project))?->value, 'source' => $source,
                'target_url' => ($data['url'] ?? null) ?: null, 'is_tracked' => (bool) ($data['tracked'] ?? true), 'tags' => self::tags($data['tags'] ?? []),
            ]);
            $this->audit->log('keyword.added', $project, [], ['keyword' => $k->keyword, 'source' => $source, 'tracked' => $k->is_tracked], [], $k);

            return $k;
        });
        $this->hydrate($project, [$keyword]);

        return $keyword->refresh();
    }

    /**
     * Bulk import: rows are ['keyword', 'url', 'tags'] already validated. Existing keywords are merged (a URL and tags are added, nothing is overwritten with an empty value).
     *
     * @param  list<array{keyword: string, url: string|null, tags: list<string>}>  $rows
     * @return array{created: int, merged: int}
     */
    public function import(Project $project, array $rows): array
    {
        $created = $merged = 0;
        $new = [];
        $room = max(0, (int) config('seo.keywords.max_per_project') - Keyword::query()->where('project_id', $project->id)->count());
        DB::transaction(function () use ($project, $rows, &$created, &$merged, &$new, $room) {
            $context = IntentClassifier::contextFor($project);
            foreach ($rows as $row) {
                $text = self::clean($row['keyword']);
                $normalized = self::normalize($text);
                $existing = Keyword::query()->where('project_id', $project->id)->where('normalized', $normalized)->first();
                if ($existing !== null) {
                    $existing->forceFill([
                        'target_url' => $existing->target_url ?: ($row['url'] ?: null),
                        'tags' => self::tags(array_merge($existing->tags ?? [], $row['tags'])),
                    ]);
                    if ($existing->isDirty()) {
                        $existing->save();
                        $merged++;
                    }

                    continue;
                }
                if ($created >= $room) {
                    break;
                }
                $new[] = Keyword::create([
                    'project_id' => $project->id, 'keyword' => $text, 'normalized' => $normalized, 'intent' => $this->classifier->classify($text, $context)?->value,
                    'source' => 'import', 'target_url' => $row['url'] ?: null, 'is_tracked' => true, 'tags' => self::tags($row['tags']),
                ]);
                $created++;
            }
            $this->audit->log('keyword.imported', $project, [], ['created' => $created, 'merged' => $merged], ['rows' => count($rows)]);
        });
        $this->hydrate($project, $new);

        return ['created' => $created, 'merged' => $merged];
    }

    /** @param array{intent?: string|null, is_tracked?: bool, tags?: list<string>, target_url?: string|null} $changes */
    public function update(Project $project, Keyword $keyword, array $changes): Keyword
    {
        $old = $keyword->only(['intent', 'intent_manual', 'is_tracked', 'tags', 'target_url']);
        $wasTracked = $keyword->is_tracked;

        if (array_key_exists('intent', $changes)) {
            if ($changes['intent'] === null || $changes['intent'] === '') {
                // Back to the automatic suggestion.
                $keyword->intent_manual = false;
                $keyword->intent = $this->classifier->classify($keyword->keyword, IntentClassifier::contextFor($project))?->value;
            } else {
                $keyword->intent = SearchIntent::from($changes['intent'])->value;
                $keyword->intent_manual = true;
            }
        }
        if (array_key_exists('is_tracked', $changes)) {
            $keyword->is_tracked = (bool) $changes['is_tracked'];
        }
        if (array_key_exists('tags', $changes)) {
            $keyword->tags = self::tags($changes['tags']);
        }
        if (array_key_exists('target_url', $changes)) {
            $keyword->target_url = $changes['target_url'] ?: null;
        }
        if ($keyword->isDirty()) {
            $keyword->save();
            $this->audit->log('keyword.updated', $project, $old, $keyword->only(array_keys($old)), [], $keyword);
        }
        if (! $wasTracked && $keyword->is_tracked) {
            $this->hydrate($project, [$keyword], false);
        }

        return $keyword;
    }

    public function delete(Project $project, Keyword $keyword): void
    {
        $this->audit->log('keyword.deleted', $project, ['keyword' => $keyword->keyword, 'source' => $keyword->source], [], [], $keyword);
        $keyword->delete();   // rankings and opportunities cascade
    }

    /** Computes the figures (and, for tracked keywords, the history) of new keywords from the data that is already imported. @param list<Keyword> $keywords */
    private function hydrate(Project $project, array $keywords, bool $metrics = true): void
    {
        if ($keywords === []) {
            return;
        }
        if ($metrics) {
            $this->sync->refreshMetrics($project, array_map(fn (Keyword $k) => $k->id, $keywords));
        }
        $w = $this->sync->windows($project);
        if ($w !== null) {
            $tracked = array_values(array_filter(array_map(fn (Keyword $k) => $k->fresh(), $keywords), fn (?Keyword $k) => $k !== null && $k->is_tracked));
            $from = CarbonImmutable::parse($w['current']['to'])->subDays((int) config('seo.keywords.history_days') - 1)->toDateString();
            $this->snapshots->snapshot($project, $tracked, $from, $w['current']['to']);
        }
    }
}
