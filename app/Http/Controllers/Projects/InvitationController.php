<?php

declare(strict_types=1);

namespace App\Http\Controllers\Projects;

use App\Exceptions\InvitationException;
use App\Http\Controllers\Controller;
use App\Services\Access\InvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InvitationController extends Controller
{
    public function __construct(private InvitationService $invitations) {}

    public function show(Request $request, string $token): View
    {
        $invitation = $this->invitations->findByToken($token);
        $usable = $invitation !== null && $invitation->isPending();

        return view('invitations.show', [
            'token' => $token,
            'invitation' => $usable ? $invitation : null,
            'emailMismatch' => $usable && mb_strtolower($request->user()->email) !== mb_strtolower($invitation->email),
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        try {
            $invitation = $this->invitations->accept($token, $request->user());
        } catch (InvitationException $e) {
            return redirect()->route('invitations.show', $token)->with('error', $e->getMessage());
        }

        return redirect()->route('projects.show', $invitation->project_id)->with('success', 'You joined '.$invitation->project->name.'.');
    }
}
