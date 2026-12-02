<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\Role;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\User;

/** Factory helpers: users with a role in a project, verified projects, etc. */
trait CreatesProjects
{
    protected function createProject(?User $owner = null, bool $verified = true, array $attributes = []): Project
    {
        $factory = Project::factory()->ownedBy($owner ?? User::factory()->create());

        return ($verified ? $factory->verified() : $factory)->create($attributes);
    }

    /** A user who is a member of $project with the given role (Owner = the project's owner). */
    protected function userWithRole(Project $project, Role $role): User
    {
        if ($role === Role::Owner) {
            return $project->owner;
        }

        $user = User::factory()->create();
        ProjectUser::create(['project_id' => $project->id, 'user_id' => $user->id, 'role' => $role->value]);

        return $user;
    }

    /** @return array{0: Project, 1: User} */
    protected function projectWithRole(Role $role, bool $verified = true): array
    {
        $project = $this->createProject(verified: $verified);

        return [$project, $this->userWithRole($project, $role)];
    }

    protected function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_super_admin' => true])->save();

        return $user;
    }
}
