<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectUser;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;

/**
 * Subscription limits (FR-49). Module A1 enforces three: projects per account, pages per crawl and team members
 * per project. Every other resource name keeps returning true (those limits belong to Extension E3).
 * The plan is the one of the Account Owner; an account without a subscription uses the "free" plan, and when no
 * plan rows exist at all (a database that was never seeded) nothing is limited. A limit of null means unlimited.
 */
class PlanLimits
{
    public const PROJECTS = 'projects';

    public const PAGES_PER_CRAWL = 'pages_per_crawl';

    public const TEAM_MEMBERS = 'team_members';

    /** @return SubscriptionPlan|null null only when no plan rows exist (nothing is limited) */
    public function planFor(User $owner): ?SubscriptionPlan
    {
        $subscription = Subscription::query()->with('plan')->where('user_id', $owner->id)->first();

        return $subscription !== null ? $subscription->plan : SubscriptionPlan::query()->where('slug', 'free')->first();
    }

    /** @return int|null null = unlimited */
    public function limitFor(User $owner, string $key): ?int
    {
        return $this->planFor($owner)?->limit($key);
    }

    public function allows(User $user, string $resource): bool
    {
        return match ($resource) {
            self::PROJECTS => $this->belowLimit($this->limitFor($user, self::PROJECTS), $user->ownedProjects()->count()),
            default => true,
        };
    }

    /** May one more person be invited? Counts accepted members plus pending invitations (A-4). */
    public function allowsAnotherMember(Project $project, ?string $replacingPendingEmail = null): bool
    {
        $owner = $project->owner;
        if ($owner === null) {
            return true;
        }

        return $this->belowLimit($this->limitFor($owner, self::TEAM_MEMBERS), $this->teamSize($project, $replacingPendingEmail));
    }

    public function teamSize(Project $project, ?string $ignoringPendingEmail = null): int
    {
        $members = ProjectUser::query()->where('project_id', $project->id)->count();
        $pending = ProjectInvitation::query()->where('project_id', $project->id)->pending()
            ->when($ignoringPendingEmail !== null, fn ($q) => $q->where('email', '!=', mb_strtolower($ignoringPendingEmail)))
            ->count();

        return $members + $pending;
    }

    /** The largest crawl (in pages) the project's owner's plan allows, or null when unlimited. */
    public function pageCapFor(Project $project): ?int
    {
        return $project->owner ? $this->limitFor($project->owner, self::PAGES_PER_CRAWL) : null;
    }

    /** A message that names the plan, or null when the limit is not reached. */
    public function denialMessage(User $owner, string $resource): ?string
    {
        $limit = $this->limitFor($owner, self::PROJECTS);
        if ($resource !== self::PROJECTS || $limit === null || $owner->ownedProjects()->count() < $limit) {
            return null;
        }

        return 'Your '.($this->planName($owner)).' plan allows '.$limit.' project(s) and you have reached that limit. Ask a platform administrator to change your plan.';
    }

    public function teamDenialMessage(Project $project): string
    {
        $plan = $project->owner ? $this->planFor($project->owner) : null;

        return 'The '.($plan !== null ? $plan->name : 'current').' plan of this project\'s owner allows '.($plan?->limit(self::TEAM_MEMBERS) ?? 0).' team member(s), including pending invitations. Remove a member or invitation, or ask a platform administrator to change the plan.';
    }

    private function belowLimit(?int $limit, int $current): bool
    {
        return $limit === null || $current < $limit;
    }

    private function planName(User $owner): string
    {
        $plan = $this->planFor($owner);

        return $plan !== null ? $plan->name : 'current';
    }
}
