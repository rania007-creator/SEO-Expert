<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Project;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Blocks features that need a verified website (crawl, integrations, execution). */
class EnsureProjectVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $project = $request->route('project');

        if ($project instanceof Project && ! $project->isVerified()) {
            return response()->view('projects.verification-required', ['project' => $project], 403);
        }

        return $next($request);
    }
}
