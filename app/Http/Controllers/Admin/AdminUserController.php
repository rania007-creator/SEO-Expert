<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\ProjectUser;
use App\Models\User;
use App\Services\Admin\AdminUserService;
use App\Support\AdminBack;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Platform user administration (FR-47). Never creates or changes a Super Admin flag; never opens project data. */
class AdminUserController extends Controller
{
    public function __construct(private AdminUserService $users) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = in_array($request->query('status'), ['active', 'inactive', 'deactivated', 'pending', 'rejected'], true) ? (string) $request->query('status') : '';
        $status = $status === 'deactivated' ? 'inactive' : $status;

        $users = User::query()
            ->withCount('projects')
            ->with(['projects' => fn ($q) => $q->select('projects.id', 'projects.name')])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('email', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->when($status === 'active', fn ($q) => $q->where('approval_status', 'approved')->whereNull('suspended_at'))
            ->when($status === 'inactive', fn ($q) => $q->where('approval_status', 'approved')->whereNotNull('suspended_at'))
            ->when($status === 'pending', fn ($q) => $q->where('approval_status', 'pending'))
            ->when($status === 'rejected', fn ($q) => $q->where('approval_status', 'rejected'))
            ->orderByRaw("approval_status = 'pending' desc")
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.users', ['users' => $users, 'search' => $search, 'status' => $status]);
    }

    /** Profile of one account for the Manage modal (HTML fragment). */
    public function profile(User $user): View
    {
        return view('admin.partials.user-profile', [
            'account' => $user->load('subscription.plan', 'subscription.pendingPlan'),
            'memberships' => ProjectUser::query()->with('project:id,name,domain')->where('user_id', $user->id)->get(),
            'approver' => $user->approval_decided_by ? User::query()->find($user->approval_decided_by, ['id', 'name']) : null,
        ]);
    }

    /** The Inactive Accounts list (HTML fragment): deactivated accounts, plus rejected registrations. */
    public function inactive(): View
    {
        return view('admin.partials.inactive-accounts', [
            'accounts' => User::query()->where(fn ($q) => $q->whereNotNull('suspended_at')->orWhere('approval_status', 'rejected'))->orderByDesc('updated_at')->limit(100)->get(),
        ]);
    }

    public function approve(Request $request, User $user): RedirectResponse
    {
        $this->requireConfirmation($request);
        $this->users->approve($user, $request->user());

        return back()->with('success', $user->name.' was approved and can now sign in.');
    }

    public function reject(Request $request, User $user): RedirectResponse
    {
        $this->requireConfirmation($request);
        $this->users->reject($user, $request->user());

        return back()->with('success', $user->name.'\'s registration was rejected.');
    }

    public function show(Request $request, User $user): View
    {
        return view('admin.user', [
            'back' => AdminBack::url($request, 'admin.users'),
            'account' => $user,
            'memberships' => ProjectUser::query()->with('project:id,name,domain')->where('user_id', $user->id)->get(),
            'roles' => Role::cases(),
            'blocking' => $this->users->lastOwnerProjects($user),
        ]);
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        $this->requireConfirmation($request);
        $this->users->deactivate($user, $request->user());

        return back()->with('success', $user->name.' was deactivated and signed out.');
    }

    public function activate(User $user, Request $request): RedirectResponse
    {
        $this->users->activate($user, $request->user());

        return back()->with('success', $user->name.' was activated.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->requireConfirmation($request);
        $name = $user->name;
        $this->users->delete($user, $request->user());

        return redirect()->route('admin.users')->with('success', $name.' was deleted. Audit entries are kept.');
    }

    public function changeRole(Request $request, User $user, ProjectUser $membership): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', Rule::enum(Role::class)]]);
        $this->users->changeRole($user, $membership, Role::from($data['role']), $request->user());

        return back()->with('success', 'The role was updated.');
    }

    public function unlock(User $user): RedirectResponse
    {
        $cleared = $this->users->unlock($user);

        return back()->with('success', $cleared > 0 ? 'Sign-in lock cleared.' : 'No sign-in lock was recorded for this account.');
    }

    /** Destructive actions are refused unless the confirmation step was completed (also for direct requests). */
    private function requireConfirmation(Request $request): void
    {
        $request->validate(['confirmed' => ['accepted']], ['confirmed.accepted' => 'Confirm the action first.']);
    }
}
