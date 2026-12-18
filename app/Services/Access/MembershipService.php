<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Enums\Role;
use App\Exceptions\LastOwnerException;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class MembershipService
{
    public function __construct(private AuditLogger $audit) {}

    /** @param  array<string, mixed>  $meta  extra audit meta (e.g. by_super_admin for administrative corrections) */
    public function changeRole(Project $project, ProjectUser $membership, Role $newRole, array $meta = []): ProjectUser
    {
        return DB::transaction(function () use ($project, $membership, $newRole, $meta) {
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

            if ($old === Role::Owner && $newRole !== Role::Owner) {
                // projects.owner_id must keep pointing at an Owner.
                $this->transferOwnerPointer($project, $current->user_id, $rows);
            }

            $current->role = $newRole;
            $current->save();

            $this->audit->log('role.changed', $project, ['role' => $old->value], ['role' => $newRole->value],
                ['member_id' => $current->user_id] + $meta, $current);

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

            $this->transferOwnerPointer($project, $current->user_id, $rows);

            $this->audit->log($event, $project, ['role' => $current->role->value], [], ['member_id' => $current->user_id], $current);
            $current->delete();
        });
    }

    public function leave(Project $project, User $user): void
    {
        $membership = ProjectUser::where('project_id', $project->id)->where('user_id', $user->id)->firstOrFail();
        $this->remove($project, $membership, 'member.left');
    }

    /**
     * Keeps projects.owner_id pointing at a current Owner when $leavingUserId stops being one
     * (leaves, is removed, is demoted or deletes their account). Must run inside a transaction
     * that already holds the lock on the project's membership rows ($rows).
     *
     * @param  Collection<int, ProjectUser>  $rows  all membership rows of the project
     *
     * @throws LastOwnerException when no remaining Owner can take over without a domain clash
     */
    public function transferOwnerPointer(Project $project, int $leavingUserId, Collection $rows): void
    {
        $locked = Project::query()->lockForUpdate()->find($project->id);
        if ($locked === null || $locked->owner_id !== $leavingUserId) {
            return;
        }

        $candidates = $rows
            ->filter(fn (ProjectUser $r) => $r->role === Role::Owner && $r->user_id !== $leavingUserId)
            ->pluck('user_id');

        foreach ($candidates as $candidateId) {
            $clash = Project::query()
                ->where('owner_id', $candidateId)->where('domain', $locked->domain)->where('id', '!=', $locked->id)
                ->exists();
            if (! $clash) {
                $locked->forceFill(['owner_id' => $candidateId])->save();
                $project->owner_id = $candidateId;

                return;
            }
        }

        if ($candidates->isEmpty()) {
            return; // nobody to hand over to; the caller's last-owner rules decide what happens next
        }

        throw new LastOwnerException('The remaining Owners already have a project for '.$locked->domain.', so ownership cannot be handed over. Remove or rename that project first.');
    }
}
