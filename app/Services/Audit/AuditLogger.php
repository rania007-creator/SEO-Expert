<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\AuditLog;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @param  array<string, mixed>  $meta
     */
    public function log(string $event, ?Model $project = null, array $old = [], array $new = [], array $meta = [], ?Model $subject = null, ?Authenticatable $actor = null): AuditLog
    {
        $user = $actor ?? Auth::user();
        $request = app()->bound('request') ? request() : null;

        if ($user) {
            $meta += ['user_name' => $user->name ?? null];
        }
        if ($project) {
            $meta += ['project_name' => $project->name ?? null];
        }

        return AuditLog::create([
            'event' => $event,
            'project_id' => $project?->getKey(),
            'user_id' => $user?->getAuthIdentifier(),
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'old_values' => $old ?: null,
            'new_values' => $new ?: null,
            'meta' => $meta ?: null,
            'ip' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            'approval_status' => $meta['approval_status'] ?? null,
            'execution_status' => $meta['execution_status'] ?? null,
        ]);
    }
}
