<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Enums\Role;
use App\Exceptions\InvitationException;
use App\Mail\ProjectInvitationMail;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectUser;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class InvitationService
{
    public function __construct(private AuditLogger $audit, private PlanLimits $limits) {}

    public function invite(Project $project, string $email, Role $role, User $inviter): ProjectInvitation
    {
        $email = mb_strtolower(trim($email));

        if ($role === Role::Owner) {
            throw new InvitationException('Invite the person with another role, then promote them to Account Owner.');
        }
        if (mb_strtolower($inviter->email) === $email) {
            throw new InvitationException('You cannot invite yourself.');
        }
        $existing = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if ($existing && ProjectUser::where('project_id', $project->id)->where('user_id', $existing->id)->exists()) {
            throw new InvitationException('This person is already a member of the project.');
        }

        if (! $this->limits->allowsAnotherMember($project, $email)) {
            throw new InvitationException($this->limits->teamDenialMessage($project));
        }

        [$invitation, $plain] = DB::transaction(function () use ($project, $email, $role, $inviter) {
            // A new invitation replaces any still-pending one for the same address.
            ProjectInvitation::where('project_id', $project->id)->where('email', $email)->pending()->update(['revoked_at' => Clock::now()]);

            [$invitation, $plain] = $this->issue($project, $email, $role, $inviter);
            // Mail goes out before the transaction commits: if delivery fails, nothing is revoked or stored.
            $this->send($project, $invitation, $plain);

            return [$invitation, $plain];
        });

        $this->audit->log('member.invited', $project, [], ['email' => $email, 'role' => $role->value], subject: $invitation);

        return $invitation;
    }

    public function resend(ProjectInvitation $invitation): ProjectInvitation
    {
        if ($invitation->accepted_at !== null || $invitation->revoked_at !== null) {
            throw new InvitationException('This invitation can no longer be resent.');
        }

        DB::transaction(function () use ($invitation) {
            $plain = Str::random(48);
            $invitation->forceFill([
                'token_hash' => ProjectInvitation::hashToken($plain),
                'expires_at' => Clock::now()->addDays(ProjectInvitation::VALID_DAYS),
            ])->save();

            // If delivery fails the transaction rolls back and the previous link keeps working.
            $this->send($invitation->project, $invitation, $plain);
        });

        return $invitation;
    }

    public function revoke(ProjectInvitation $invitation): void
    {
        if ($invitation->accepted_at !== null) {
            throw new InvitationException('This invitation was already accepted.');
        }
        $invitation->forceFill(['revoked_at' => Clock::now()])->save();
        $this->audit->log('member.invitation_revoked', $invitation->project, ['email' => $invitation->email], [], subject: $invitation);
    }

    public function findByToken(string $plain): ?ProjectInvitation
    {
        return ProjectInvitation::with('project')->where('token_hash', ProjectInvitation::hashToken($plain))->first();
    }

    public function accept(string $plain, User $user): ProjectInvitation
    {
        return DB::transaction(function () use ($plain, $user) {
            $invitation = ProjectInvitation::with('project')
                ->where('token_hash', ProjectInvitation::hashToken($plain))->lockForUpdate()->first();

            if (! $invitation || ! $invitation->isPending()) {
                throw new InvitationException('This invitation link is invalid, expired or already used.');
            }
            if (mb_strtolower($user->email) !== mb_strtolower($invitation->email)) {
                throw new InvitationException('This invitation was sent to a different email address. Sign in with the invited address.');
            }

            ProjectUser::firstOrCreate(
                ['project_id' => $invitation->project_id, 'user_id' => $user->id],
                ['role' => $invitation->role->value, 'invited_by' => $invitation->invited_by],
            );
            $invitation->forceFill(['accepted_at' => Clock::now()])->save();

            $this->audit->log('member.invitation_accepted', $invitation->project, [], ['email' => $invitation->email, 'role' => $invitation->role->value], subject: $invitation);

            return $invitation;
        });
    }

    /** @return array{0: ProjectInvitation, 1: string} */
    private function issue(Project $project, string $email, Role $role, User $inviter): array
    {
        $plain = Str::random(48);
        $invitation = ProjectInvitation::create([
            'project_id' => $project->id,
            'email' => $email,
            'role' => $role->value,
            'token_hash' => ProjectInvitation::hashToken($plain),
            'expires_at' => Clock::now()->addDays(ProjectInvitation::VALID_DAYS),
            'invited_by' => $inviter->id,
        ]);

        return [$invitation, $plain];
    }

    private function send(Project $project, ProjectInvitation $invitation, string $plain): void
    {
        try {
            Mail::to($invitation->email)->send(new ProjectInvitationMail($project, $invitation, route('invitations.show', $plain)));
        } catch (Throwable $e) {
            report($e);

            throw new InvitationException('The invitation email could not be sent. Nothing was changed; please try again later.');
        }
    }
}
