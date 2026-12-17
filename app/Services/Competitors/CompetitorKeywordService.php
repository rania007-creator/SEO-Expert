<?php

declare(strict_types=1);

namespace App\Services\Competitors;

use App\Contracts\KeywordDataProvider;
use App\Models\Competitor;
use App\Models\CompetitorKeyword;
use App\Models\CompetitorSuggestion;
use App\Models\Keyword;
use App\Models\Project;
use App\Services\Keywords\KeywordManager;
use App\Services\Keywords\Providers\KeywordProviderException;
use App\Support\DomainNormalizer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Reads what a competitor ranks for from the connected keyword-data provider (never estimated) and refreshes the competitor suggestions.
 * A provider failure throws KeywordProviderException with a user-safe message; the data that was stored before stays untouched.
 */
class CompetitorKeywordService
{
    /** @throws KeywordProviderException */
    public function refresh(Competitor $competitor, KeywordDataProvider $provider, string $country): int
    {
        $rows = $provider->rankingKeywords($competitor->domain, $country, (int) config('seo.competitors.keyword_limit'));

        $records = [];
        $now = Carbon::now();
        foreach ($rows as $r) {
            $text = KeywordManager::clean((string) $r['keyword']);
            if ($text === '' || mb_strlen($text) > 255) {
                continue;
            }
            $records[KeywordManager::normalize($text)] = [
                'competitor_id' => $competitor->id, 'keyword' => $text, 'normalized' => KeywordManager::normalize($text), 'position' => $r['position'],
                'volume' => $r['volume'], 'url' => isset($r['url']) ? mb_substr((string) $r['url'], 0, 2000) : null, 'fetched_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($competitor, $records) {
            CompetitorKeyword::query()->where('competitor_id', $competitor->id)->delete();
            foreach (array_chunk(array_values($records), 500) as $chunk) {
                CompetitorKeyword::query()->insert($chunk);
            }
        });

        $positions = array_filter(array_column($records, 'position'), fn ($p) => $p !== null);
        $competitor->forceFill([
            'keywords_found' => count($records), 'keywords_fetched_at' => $now,
            'avg_position' => $positions === [] ? null : round(array_sum($positions) / count($positions), 1),
        ])->save();

        return count($records);
    }

    /** Competitors that share keywords with the project, as reported by the provider. Dismissed and accepted ones are remembered. */
    public function suggest(Project $project, KeywordDataProvider $provider, string $country): int
    {
        $found = $provider->competitors($project->domain, $country, (int) config('seo.competitors.suggestions_limit') + 10);
        $existing = Competitor::query()->where('project_id', $project->id)->pluck('domain')->all();
        $own = $project->domain;

        $kept = [];
        foreach ($found as $f) {
            try {
                $d = DomainNormalizer::normalize($f['domain'])['domain'];
            } catch (InvalidArgumentException) {
                continue;
            }
            if ($d === $own || in_array($d, $existing, true) || isset($kept[$d])) {
                continue;
            }
            $kept[$d] = $f;
            if (count($kept) >= (int) config('seo.competitors.suggestions_limit')) {
                break;
            }
        }

        foreach ($kept as $domain => $f) {
            $row = CompetitorSuggestion::query()->firstOrNew(['project_id' => $project->id, 'domain' => $domain]);
            if ($row->exists && $row->status !== 'pending') {
                continue;   // the owner already decided
            }
            $row->fill(['name' => ucfirst(explode('.', $domain)[0]), 'shared_keywords' => $f['shared_keywords'], 'overlap' => $f['overlap'], 'status' => 'pending'])->save();
        }
        CompetitorSuggestion::query()->where('project_id', $project->id)->where('status', 'pending')->whereNotIn('domain', array_keys($kept))->delete();

        return count($kept);
    }

    /** How many of the competitor's keywords the project also ranks for (position at or better than `our_min_position`, with impressions). */
    public function sharedKeywords(Project $project, Competitor $competitor): int
    {
        $ours = Keyword::query()->where('project_id', $project->id)->where('current_impressions', '>', 0)->where('current_position', '<=', (float) config('seo.competitors.our_min_position'))->pluck('normalized')->all();
        if ($ours === []) {
            return 0;
        }
        $count = 0;
        foreach (array_chunk($ours, 1000) as $chunk) {
            $count += CompetitorKeyword::query()->where('competitor_id', $competitor->id)->whereIn('normalized', $chunk)->count();
        }

        return $count;
    }
}
