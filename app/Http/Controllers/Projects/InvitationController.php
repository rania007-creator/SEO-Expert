<?php

declare(strict_types=1);

namespace App\Http\Controllers\Projects;

use App\Exceptions\InvitationException;
use App\Http\Controllers\Controller;
use App\Services\Access\InvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Public invitation link (email is not connected, so the Owner shares the link by hand). A guest whose address has
 * no account registers here; anyone with an account signs in and accepts. The token is the only credential and the
 * email address always comes from the invitation, never from the request.
 */
class InvitationController extends Controller
{
    public function __construct(private InvitationService $invitations) {}

    public function show(Request $request, string $token): View
    {
        $invitation = $this->invitations->findByToken($token);
        $usable = $invitation !== null && $invitation->isPending();
        $user = $request->user();

        return view('invitations.show', [
            'token' => $token,
            'invitation' => $usable ? $invitation : null,
            'signedIn' => $user !== null,
            'emailMismatch' => $usable && $user !== null && mb_strtolower($user->email) !== mb_strtolower($invitation->email),
            'needsSignIn' => $usable && $user === null && $this->invitations->accountExists($invitation),
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        try {
            if ($request->user() !== null) {
                $invitation = $this->invitations->accept($token, $request->user());
            } else {
                $data = $request->validate(['password' => ['required', 'confirmed', Password::defaults()]]);
                $user = $this->invitations->acceptAndRegister($token, $data['password']);
                Auth::login($user);
                $request->session()->regenerate();
                $invitation = $this->invitations->findByToken($token);
            }
        } catch (InvitationException $e) {
            return redirect()->route('invitations.show', $token)->with('error', $e->getMessage());
        }

        return redirect()->route('projects.show', $invitation->project_id)->with('success', 'You joined '.$invitation->project->name.'.');
    }
}
