<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\Role;
use App\Exceptions\LastOwnerException;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\User;
use App\Notifications\RegistrationReviewed;
use App\Services\Access\AccountService;
use App\Services\Access\MembershipService;
use App\Services\Audit\AuditLogger;
use App\Support\Clock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Administrative user actions (FR-47). The Super Admin flag is never changed here (decision C6). */
class AdminUserService
{
    public const LOGIN_KEYS_PREFIX = 'admin.login-throttle-keys.';

    public function __construct(
        private AuditLogger $audit,
        private AccountService $accounts,
        private MembershipService $memberships,
    ) {}

    public function deactivate(User $target, User $actor): void
    {
        $this->assertNotSelf($target, $actor, 'deactivate');
        if ($target->isSuspended()) {
            return;
        }
        $target->forceFill(['suspended_at' => Clock::now(), 'remember_token' => null])->save();
        $this->endSessions($target);
        $this->audit->log('admin.user_deactivated', null, ['active' => true], ['active' => false], ['target_user_id' => $target->id, 'target_email' => $target->email], $target, $actor);
    }

    public function activate(User $target, User $actor): void
    {
        if (! $target->isSuspended()) {
            return;
        }
        $target->forceFill(['suspended_at' => null])->save();
        $this->audit->log('admin.user_activated', null, ['active' => false], ['active' => true], ['target_user_id' => $target->id, 'target_email' => $target->email], $target, $actor);
    }

    /**
     * The stricter rule of the guide applies (decision C6): blocked when the user is the last Owner of ANY project.
     *
     * @throws ValidationException
     */
    public function delete(User $target, User $actor): void
    {
        $this->assertNotSelf($target, $actor, 'delete');
        $blocking = $this->lastOwnerProjects($target);
        if ($blocking->isNotEmpty()) {
            throw ValidationException::withMessages(['user' => 'This user is the last Account Owner of: '.$blocking->pluck('name')->implode(', ').'. Promote another Owner or delete the project first.']);
        }

        $meta = ['target_user_id' => $target->id, 'target_email' => $target->email];
        $this->audit->log('admin.user_deleted', null, ['email' => $target->email, 'name' => $target->name], [], $meta, null, $actor);
        try {
            $this->accounts->delete($target);
        } catch (LastOwnerException $e) {
            throw ValidationException::withMessages(['user' => $e->getMessage()]);
        }
    }

    /**
     * Administrative correction of a user's role in ONE project, through the same service as team management so the
     * last-owner rule holds. Audited as role.changed with meta.by_super_admin = true.
     *
     * @throws ValidationException
     */
    public function changeRole(User $target, ProjectUser $membership, Role $newRole, User $actor): ProjectUser
    {
        abort_unless($membership->user_id === $target->id, 404);
        $project = Project::query()->findOrFail($membership->project_id);

        try {
            return $this->memberships->changeRole($project, $membership, $newRole, ['by_super_admin' => true, 'admin_id' => $actor->id]);
        } catch (LastOwnerException $e) {
            throw ValidationException::withMessages(['role' => $e->getMessage()]);
        }
    }

    /** Approves a pending (or previously rejected) registration; the person can sign in afterwards. */
    public function approve(User $target, User $actor): void
    {
        $this->decide($target, $actor, 'approved', 'admin.user_approved', [RegistrationReviewed::class, true]);
    }

    public function reject(User $target, User $actor): void
    {
        $this->decide($target, $actor, 'rejected', 'admin.user_rejected', [RegistrationReviewed::class, false]);
    }

    /** @param  array{0: class-string, 1: bool}  $notify */
    private function decide(User $target, User $actor, string $to, string $event, array $notify): void
    {
        $this->assertNotSelf($target, $actor, $to === 'approved' ? 'approve' : 'reject');
        $from = $target->approval_status;
        if ($from === $to || ($to === 'rejected' && $from !== 'pending')) {
            throw ValidationException::withMessages(['user' => 'Only a pending registration can be rejected, and an approved account is already approved.']);
        }
        $target->forceFill(['approval_status' => $to, 'approval_decided_at' => Clock::now(), 'approval_decided_by' => $actor->id])->save();
        $this->audit->log($event, null, ['approval_status' => $from], ['approval_status' => $to], ['target_user_id' => $target->id, 'target_email' => $target->email], $target, $actor);

        try {
            $target->notify(new $notify[0]($notify[1]));
        } catch (\Throwable $e) {
            report($e); // the decision stands even if the email cannot be sent
        }
    }

    /** Clears the login limiter and failed-attempt counter of the account (A-2). */
    public function unlock(User $target, ?User $actor = null): int
    {
        $email = mb_strtolower($target->email);
        $keys = (array) Cache::get(self::LOGIN_KEYS_PREFIX.sha1($email), []);
        foreach ($keys as $key) {
            RateLimiter::clear($key);
        }
        Cache::forget(self::LOGIN_KEYS_PREFIX.sha1($email));

        return count($keys);
    }

    /** @return Collection<int, Project> */
    public function lastOwnerProjects(User $user): Collection
    {
        $ids = ProjectUser::query()->where('user_id', $user->id)->where('role', Role::Owner->value)->pluck('project_id');

        return Project::query()->whereIn('id', $ids)->get()->filter(
            fn (Project $p) => ProjectUser::query()->where('project_id', $p->id)->where('role', Role::Owner->value)->where('user_id', '!=', $user->id)->doesntExist()
        )->values();
    }

    private function assertNotSelf(User $target, User $actor, string $verb): void
    {
        if ($target->is($actor)) {
            throw ValidationException::withMessages(['user' => "You cannot $verb your own account."]);
        }
    }

    private function endSessions(User $user): void
    {
        if (config('session.driver') === 'database' && Schema::hasTable(config('session.table', 'sessions'))) {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
        // Other session drivers are handled by the EnsureAccountActive middleware on the next request.
    }
}
