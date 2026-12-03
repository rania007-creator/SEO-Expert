<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Enums\Role;
use App\Exceptions\LastOwnerException;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class AccountService
{
    public function __construct(private AuditLogger $audit, private MembershipService $memberships) {}

    /**
     * Deletes an account without ever orphaning or cascade-deleting a project that other people still use.
     * Everything runs in one transaction with the projects' membership rows locked.
     *
     * @throws LastOwnerException when the user is the only Owner of a project that has other members
     */
    public function delete(User $user): void
    {
        DB::transaction(function () use ($user) {
            $projectIds = ProjectUser::query()->where('user_id', $user->id)->where('role', Role::Owner->value)->pluck('project_id')
                ->merge(Project::query()->where('owner_id', $user->id)->pluck('id'))
                ->unique()->sort()->values(); // fixed order avoids lock-order deadlocks between concurrent deletions

            foreach ($projectIds as $projectId) {
                $project = Project::query()->find($projectId);
                if ($project === null) {
                    continue;
                }

                $rows = ProjectUser::query()->where('project_id', $projectId)->lockForUpdate()->get();
                $others = $rows->where('user_id', '!=', $user->id);

                if ($others->isEmpty()) {
                    // The user is the only member: the project goes with the account.
                    $this->audit->log('project.deleted', $project, ['name' => $project->name, 'domain' => $project->domain], ['reason' => 'owner account deleted'], subject: $project);
                    $project->delete();

                    continue;
                }

                if ($others->where('role', Role::Owner)->isEmpty()) {
                    throw new LastOwnerException('You are the only Account Owner of "'.$project->name.'", which has other members. Promote another Owner or delete the project first.');
                }

                $this->memberships->transferOwnerPointer($project, $user->id, $rows);
            }

            $this->audit->log('user.deleted', null, [], [], ['email' => $user->email], actor: $user);
            // Delete by query on purpose: Model::delete() flags the instance as non-existent and the guard's
            // later logout() would then save() it again, which re-inserts the account.
            User::query()->whereKey($user->getKey())->delete();
        });
    }
}
