<?php

declare(strict_types=1);

namespace App\Jobs\Execution;

use App\Models\Action;
use App\Models\User;
use App\Notifications\ActionNotification;
use App\Services\Execution\RollbackService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Rolls back one completed website change (queue `execution`, one try: a rollback is never repeated automatically). */
class RollbackWebsiteChangeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public int $actionId, public ?int $userId, public bool $force = false)
    {
        $this->onQueue('execution');
    }

    public function handle(RollbackService $rollbacks): void
    {
        $action = Action::query()->with('project')->find($this->actionId);
        if ($action === null) {
            return;
        }
        $user = $this->userId ? User::query()->find($this->userId) : null;
        $result = $rollbacks->rollback($action, $user, $this->force);
        $user?->notify(new ActionNotification($action, $result->ok() ? 'rolled_back' : 'rollback_failed', $result->ok()
            ? __('":t" was rolled back on the website.', ['t' => $action->title])
            : __('Rollback of ":t" failed: :m', ['t' => $action->title, 'm' => $result->message])));
    }
}
