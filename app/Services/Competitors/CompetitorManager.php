<?php

declare(strict_types=1);

namespace App\Services\Competitors;

use App\Models\Competitor;
use App\Models\CompetitorSuggestion;
use App\Models\Project;
use App\Models\User;
use App\Services\Access\PlanLimits;
use App\Services\Audit\AuditLogger;
use App\Services\Crawler\UrlNormalizer;
use App\Support\DomainNormalizer;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Adding, switching on or off and removing competitors (guide M7.2). Domains go through DomainNormalizer (public names only, www removed);
 * a competitor cannot be the project's own site or a duplicate, and the number is limited by the owner's plan (default 5).
 * Whatever the competitor's name or domain contains is plain text; nothing here fetches anything.
 */
class CompetitorManager
{
    public function __construct(private PlanLimits $limits, private AuditLogger $audit) {}

    /** Competitors the project may have: the plan's "competitors" limit when it has one, else config (null limit in a plan = use the default). */
    public function limit(Project $project): int
    {
        $plan = $project->owner ? $this->limits->limitFor($project->owner, 'competitors') : null;

        return $plan ?? (int) config('seo.competitors.max_per_project');
    }

    public function add(Project $project, User $user, string $input, ?string $name = null, string $source = 'manual'): Competitor
    {
        try {
            $n = DomainNormalizer::normalize($input);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['domain' => $e->getMessage()]);
        }
        $domain = $n['domain'];
        if (UrlNormalizer::siteKey($domain) === UrlNormalizer::siteKey($project->domain)) {
            throw ValidationException::withMessages(['domain' => __('A competitor cannot be your own website.')]);
        }
        if (Competitor::query()->where('project_id', $project->id)->where('domain', $domain)->exists()) {
            throw ValidationException::withMessages(['domain' => __('This competitor is already in the list.')]);
        }
        $limit = $this->limit($project);
        if (Competitor::query()->where('project_id', $project->id)->count() >= $limit) {
            throw ValidationException::withMessages(['domain' => __('Your plan allows :n competitors. Remove one first.', ['n' => $limit])]);
        }

        $name = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $name)));
        $name = $name !== '' ? mb_substr($name, 0, 60) : ucfirst(explode('.', $domain)[0]);
        $competitor = Competitor::create(['project_id' => $project->id, 'domain' => $domain, 'base_url' => $n['base_url'], 'name' => $name, 'source' => $source, 'status' => 'active', 'crawl_status' => 'never']);
        $this->audit->log('competitor.added', $project, [], ['domain' => $domain, 'source' => $source], [], $competitor, $user);

        return $competitor;
    }

    public function accept(Project $project, User $user, CompetitorSuggestion $suggestion): Competitor
    {
        $competitor = $this->add($project, $user, $suggestion->domain, $suggestion->name, 'suggested');
        $suggestion->update(['status' => 'accepted']);

        return $competitor;
    }

    public function dismiss(CompetitorSuggestion $suggestion): void
    {
        $suggestion->update(['status' => 'dismissed']);
    }

    public function setActive(Project $project, User $user, Competitor $competitor, bool $active): void
    {
        $competitor->update(['status' => $active ? 'active' : 'disabled']);
        $this->audit->log($active ? 'competitor.enabled' : 'competitor.disabled', $project, [], ['domain' => $competitor->domain], [], $competitor, $user);
    }

    public function remove(Project $project, User $user, Competitor $competitor): void
    {
        $this->audit->log('competitor.removed', $project, ['domain' => $competitor->domain], [], [], $competitor, $user);
        $competitor->delete();
    }
}
