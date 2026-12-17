<?php

declare(strict_types=1);

namespace App\Services\Competitors;

use App\Models\Competitor;
use App\Models\Project;
use App\Services\Audit\AuditLogger;
use App\Services\Keywords\Providers\KeywordProviderException;
use App\Services\Keywords\Providers\KeywordProviderManager;
use Throwable;

/**
 * One refresh of a project's competitors (guide M7.3 / M7.8): crawl each active competitor, read its keywords when a provider is connected,
 * refresh the suggestions, then re-run the gap analysis. A failure of one competitor (or of the provider) is recorded on it and never stops the others.
 */
class CompetitorRefreshService
{
    public function __construct(
        private CompetitorCrawler $crawler, private CompetitorKeywordService $keywords, private GapAnalysisService $analysis,
        private KeywordProviderManager $providers, private AuditLogger $audit,
    ) {}

    /** @param int|null $only refresh just this competitor (null = every active one) */
    public function run(Project $project, ?int $only = null): void
    {
        $competitors = Competitor::query()->where('project_id', $project->id)->where('status', 'active')->when($only !== null, fn ($q) => $q->where('id', $only))->orderBy('id')->get();
        $provider = $this->providers->forProject($project);
        $country = $this->providers->country($project);

        foreach ($competitors as $competitor) {
            try {
                $this->crawler->crawl($competitor);
                if ($provider !== null) {
                    $this->keywords->refresh($competitor, $provider, $country);
                }
            } catch (KeywordProviderException $e) {
                $competitor->refresh()->forceFill(['note' => trim(($competitor->note ? $competitor->note.' ' : '').__('Keywords could not be read: :why', ['why' => $e->getMessage()]))])->save();
            } catch (Throwable $e) {
                report($e);
                $competitor->refresh()->forceFill(['crawl_status' => 'failed', 'note' => __('The refresh stopped because of an unexpected error. It will be tried again at the next refresh.')])->save();
            }
            $this->audit->logSafely('competitor.crawl_completed', $project, [], ['domain' => $competitor->domain, 'status' => $competitor->crawl_status, 'pages' => $competitor->pages_found], [], $competitor);
        }

        if ($provider !== null && $only === null) {
            try {
                $this->keywords->suggest($project, $provider, $country);
            } catch (KeywordProviderException) {
                // suggestions are optional; the existing ones stay
            }
        }

        $this->analysis->run($project);
    }
}
