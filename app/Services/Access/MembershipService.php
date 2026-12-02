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

class MembershipService
{
    public function __construct(private AuditLogger $audit) {}

    public function changeRole(Project $project, ProjectUser $membership, Role $newRole): ProjectUser
    {
        return DB::transaction(function () use ($project, $membership, $newRole) {
            // Lock the membership rows of this project so two concurrent demotions cannot remove the last owner.
            $rows = ProjectUser::where('project_id', $project->id)->lockForUpdate()->get();
            $current = $rows->firstWhere('id', $membership->id);
            abort_if($current === null, 404);

            $old = $current->role;
            if ($old === $newRole) {
                return $current;
            }
            if ($old === Role::Owner && $rows->where('role', Role::Owner)->count() <= 1) {
                throw new LastOwnerException('The last Account Owner cannot be demoted. Promote another member to Owner first.');
            }

            $current->role = $newRole;
            $current->save();

            $this->audit->log('role.changed', $project, ['role' => $old->value], ['role' => $newRole->value],
                ['member_id' => $current->user_id], $current);

            return $current;
        });
    }

    public function remove(Project $project, ProjectUser $membership, string $event = 'member.removed'): void
    {
        DB::transaction(function () use ($project, $membership, $event) {
            $rows = ProjectUser::where('project_id', $project->id)->lockForUpdate()->get();
            $current = $rows->firstWhere('id', $membership->id);
            abort_if($current === null, 404);

            if ($current->role === Role::Owner && $rows->where('role', Role::Owner)->count() <= 1) {
                throw new LastOwnerException('The last Account Owner cannot be removed. Promote another member to Owner first.');
            }

            $this->audit->log($event, $project, ['role' => $current->role->value], [], ['member_id' => $current->user_id], $current);
            $current->delete();
        });
    }

    public function leave(Project $project, User $user): void
    {
        $membership = ProjectUser::where('project_id', $project->id)->where('user_id', $user->id)->firstOrFail();
        $this->remove($project, $membership, 'member.left');
    }
}
