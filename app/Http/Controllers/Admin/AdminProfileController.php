<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The Super Admin's own profile: read-only. No password change and no account deletion are offered here. */
class AdminProfileController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('admin.profile', ['account' => $request->user()]);
    }
}
