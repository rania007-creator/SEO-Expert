<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** A deactivated account (users.suspended_at) is signed out on its next request, whatever the session driver. */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user !== null && ($user->suspended_at !== null || $user->approval_status !== 'approved')) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => $user->approval_status === 'pending' ? 'Your registration is waiting for administrator approval.' : 'This account has been deactivated. Contact a platform administrator.']);
        }

        return $next($request);
    }
}
