<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Project;
use App\Services\Access\ProjectAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Defence in depth on top of scoped route binding: non-members always see 404. */
class EnsureProjectMember
{
    public function __construct(private ProjectAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $project = $request->route('project');

        if (! $project instanceof Project || ! $request->user() || ! $this->access->isMember($request->user(), $project)) {
            abort(404);
        }

        return $next($request);
    }
}
