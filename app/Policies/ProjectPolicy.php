<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\User;
use App\Services\Access\PlanLimits;
use App\Services\Access\ProjectAccess;

class ProjectPolicy
{
    public function __construct(private ProjectAccess $access, private PlanLimits $limits) {}

    /**
     * Anyone can start their own first project, but an account that only holds Viewer, Editor or
     * SEO Manager seats on other people's projects (for example an invited viewer) cannot create more.
     */
    public function create(User $user): bool
    {
        $memberships = ProjectUser::query()->where('user_id', $user->getKey());
        $mayCreate = ! (clone $memberships)->exists()
            || (clone $memberships)->where('role', Role::Owner->value)->exists();

        return $mayCreate && $this->limits->allows($user, 'projects');
    }

    public function view(User $user, Project $project): bool
    {
        return $this->access->can($user, $project, 'view');
    }

    public function edit(User $user, Project $project): bool
    {
        return $this->access->can($user, $project, 'edit');
    }

    public function manage(User $user, Project $project): bool
    {
        return $this->access->can($user, $project, 'manage');
    }

    public function approve(User $user, Project $project): bool
    {
        return $this->access->can($user, $project, 'approve');
    }

    public function administer(User $user, Project $project): bool
    {
        return $this->access->can($user, $project, 'administer');
    }

    public function manageMembers(User $user, Project $project): bool
    {
        return $this->access->can($user, $project, 'manageMembers');
    }

    public function viewAuditLog(User $user, Project $project): bool
    {
        return $this->access->can($user, $project, 'viewAuditLog');
    }

    public function update(User $user, Project $project): bool
    {
        return $this->administer($user, $project);
    }

    public function delete(User $user, Project $project): bool
    {
        return $this->administer($user, $project);
    }
}
