<?php

declare(strict_types=1);

namespace App\Http\Controllers\Projects;

use App\Enums\Role;
use App\Exceptions\InvitationException;
use App\Exceptions\LastOwnerException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetCurrentProject;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectUser;
use App\Services\Access\InvitationService;
use App\Services\Access\MembershipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TeamController extends Controller
{
    public function __construct(private InvitationService $invitations, private MembershipService $memberships) {}

    /**
     * Sidebar "Team" entry (always visible). Team management is per project and Owner-only, so this sends the
     * user to the team of the project they have open (or their only owned project), lets them pick one when they
     * own several, and explains how to get started when they own none.
     */
    public function overview(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $owned = Project::query()->visibleTo($user)
            ->whereIn('projects.id', ProjectUser::query()->where('user_id', $user->id)->where('role', Role::Owner->value)->select('project_id'))
            ->orderBy('name')->get(['projects.id', 'projects.name', 'projects.domain']);

        $currentId = $request->session()->get(SetCurrentProject::SESSION_KEY);
        $target = $owned->firstWhere('id', $currentId) ?? ($owned->count() === 1 ? $owned->first() : null);
        if ($target) {
            return redirect()->route('projects.team', $target);
        }

        return view('projects.team-overview', ['owned' => $owned]);
    }

    public function index(Project $project): View
    {
        $this->authorize('manageMembers', $project);

        return view('projects.team', [
            'project' => $project,
            'members' => $project->memberships()->with('user')->orderBy('created_at')->get(),
            'pending' => $project->invitations()->pending()->orderByDesc('created_at')->get(),
            'roles' => Role::cases(),
            'inviteRoles' => array_filter(Role::cases(), fn (Role $r) => $r !== Role::Owner),
        ]);
    }

    public function invite(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manageMembers', $project);

        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(Role::class)],
        ]);

        try {
            $invitation = $this->invitations->invite($project, $data['email'], Role::from($data['role']), $request->user());
        } catch (InvitationException $e) {
            return back()->withInput()->withErrors(['email' => $e->getMessage()]);
        }

        return $this->withLink($invitation, 'Invitation created for '.$invitation->email.'.');
    }

    public function resend(Project $project, ProjectInvitation $invitation): RedirectResponse
    {
        $this->authorize('manageMembers', $project);
        abort_unless($invitation->project_id === $project->id, 404);

        try {
            $this->invitations->resend($invitation);
        } catch (InvitationException $e) {
            return back()->with('error', $e->getMessage());
        }

        return $this->withLink($invitation, 'A new invitation link was generated.');
    }

    public function revoke(Project $project, ProjectInvitation $invitation): RedirectResponse
    {
        $this->authorize('manageMembers', $project);
        abort_unless($invitation->project_id === $project->id, 404);

        try {
            $this->invitations->revoke($invitation);
        } catch (InvitationException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Invitation revoked.');
    }

    public function updateRole(Request $request, Project $project, int $member): RedirectResponse
    {
        $this->authorize('manageMembers', $project);
        $membership = $this->membership($project, $member);

        $data = $request->validate(['role' => ['required', Rule::enum(Role::class)]]);

        try {
            $this->memberships->changeRole($project, $membership, Role::from($data['role']));
        } catch (LastOwnerException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Role updated.');
    }

    public function remove(Project $project, int $member): RedirectResponse
    {
        $this->authorize('manageMembers', $project);
        $membership = $this->membership($project, $member);

        try {
            $this->memberships->remove($project, $membership);
        } catch (LastOwnerException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Member removed.');
    }

    public function leave(Request $request, Project $project): RedirectResponse
    {
        try {
            $this->memberships->leave($project, $request->user());
        } catch (LastOwnerException $e) {
            return back()->with('error', $e->getMessage());
        }

        $request->session()->forget('current_project_id');

        return redirect()->route('projects.index')->with('success', 'You left the project.');
    }

    /** Flashes the one-time link for the modal on the team page (shown once, to this Owner only; only its hash is stored). */
    private function withLink(ProjectInvitation $invitation, string $message): RedirectResponse
    {
        return back()->with('success', $message)->with('invitation_link', [
            'url' => route('invitations.show', $invitation->plainToken),
            'email' => $invitation->email,
            'role' => $invitation->role->label(),
            'expires' => $invitation->expires_at->format('Y-m-d'),
        ]);
    }

    /** Membership rows are looked up inside the project so ids from other projects return 404. */
    private function membership(Project $project, int $id): ProjectUser
    {
        return ProjectUser::query()->where('project_id', $project->id)->findOrFail($id);
    }
}
