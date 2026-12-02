<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Project;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Remembers the last opened project (id only) so the switcher can highlight it. */
class SetCurrentProject
{
    public const SESSION_KEY = 'current_project_id';

    public function handle(Request $request, Closure $next): Response
    {
        $project = $request->route('project');

        if ($project instanceof Project) {
            $request->session()->put(self::SESSION_KEY, $project->getKey());
        }

        return $next($request);
    }
}
