<?php

declare(strict_types=1);

namespace App\Services\Actions;

use App\Enums\Role;
use App\Models\Action;
use App\Models\ProjectUser;
use App\Models\User;
use App\Notifications\ActionNotification;

/**
 * In-app notifications (database channel only: a plain insert, so there is nothing to queue and no mail provider is needed).
 * New pending approvals go to the project's owners and SEO managers, the people who may decide, except the person who just caused it.
 */
class ActionNotifier
{
    public function pendingApproval(Action $action, ?User $by): void
    {
        $ids = ProjectUser::query()->where('project_id', $action->project_id)->whereIn('role', [Role::Owner->value, Role::SeoManager->value])->pluck('user_id');
        foreach (User::query()->whereIn('id', $ids)->get() as $user) {
            if ($by !== null && $user->id === $by->id) {
                continue;
            }
            // One unread notice per action and person: a reopened or edited action does not pile up repeats.
            $already = $user->unreadNotifications()->where('data->type', 'action.pending_approval')->where('data->action_id', $action->id)->exists();
            if (! $already) {
                $user->notify(new ActionNotification($action, 'pending_approval', __('":t" is waiting for your approval.', ['t' => $action->title])));
            }
        }
    }
}
