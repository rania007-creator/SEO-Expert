<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Services\Access\PlanLimits;
use App\Services\Access\ProjectAccess;

class ProjectPolicy
{
    public function __construct(private ProjectAccess $access, private PlanLimits $limits) {}

    /**
     * Roles are per project (guide section 6.1): any signed-in user may create projects and becomes the
     * Account Owner of each one, whatever role they hold in other people's projects.
     */
    public function create(User $user): bool
    {
        // The Super Admin manages the platform; projects belong to their owners.
        return ! $user->is_super_admin && $this->limits->allows($user, 'projects');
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
