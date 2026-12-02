<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        // Never orphan a project that still has other members: ownership must be transferred first.
        $blocking = Project::query()
            ->whereHas('memberships', fn ($q) => $q->where('user_id', $user->id)->where('role', Role::Owner->value))
            ->whereDoesntHave('memberships', fn ($q) => $q->where('user_id', '!=', $user->id)->where('role', Role::Owner->value))
            ->has('memberships', '>', 1)
            ->exists();
        if ($blocking) {
            return back()->withErrors(['password' => 'You are the only Account Owner of a project with other members. Promote another Owner or delete the project first.'], 'userDeletion');
        }

        // Projects that survive (another Owner exists) are handed to that Owner so the owner_id cascade cannot delete them.
        Project::query()->where('owner_id', $user->id)->get()->each(function (Project $project) use ($user) {
            $next = ProjectUser::query()->where('project_id', $project->id)
                ->where('role', Role::Owner->value)->where('user_id', '!=', $user->id)->orderBy('id')->first();
            if ($next) {
                $project->forceFill(['owner_id' => $next->user_id])->save();
            }
        });

        app(AuditLogger::class)->log('user.deleted', null, [], [], ['email' => $user->email]);

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
