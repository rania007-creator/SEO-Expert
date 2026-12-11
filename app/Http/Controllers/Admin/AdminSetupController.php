<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\SetupLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** First-start password setup of a Super Admin through a signed, expiring, single-use link (outside /admin on purpose). */
class AdminSetupController extends Controller
{
    public function __construct(private SetupLinkService $links) {}

    public function show(string $token): View
    {
        abort_if($this->links->find($token) === null, 410, 'This setup link is invalid, expired or already used.');

        return view('admin.setup', ['token' => $token]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        abort_if($this->links->find($token) === null, 410, 'This setup link is invalid, expired or already used.');
        $data = $request->validate(['password' => ['required', 'confirmed', Password::defaults()]]);

        abort_unless($this->links->complete($token, $data['password']), 410, 'This setup link is invalid, expired or already used.');

        return redirect()->route('login')->with('status', 'Password set. Sign in to open the administration area.');
    }
}
