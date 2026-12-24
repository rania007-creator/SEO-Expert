<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

/** Module 11: the signed-in user's own in-app notifications (alerts and action notices); the bell in the header links here. */
class NotificationsController extends Controller
{
    public function index(Request $request): View
    {
        $items = $request->user()->notifications()->latest()->paginate(25);

        return view('notifications.index', ['items' => $items, 'link' => fn (DatabaseNotification $n) => $this->link($n)]);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', __('All notifications are marked as read.'));
    }

    /** Only links into this application are used (never a URL from elsewhere). */
    private function link(DatabaseNotification $n): ?string
    {
        $d = (array) $n->data;
        $url = (string) ($d['url'] ?? '');
        if ($url !== '' && str_starts_with($url, url('/').'/')) {
            return $url;
        }
        if (isset($d['action_id'], $d['project_id'])) {
            return route('actions.index', ['project' => (int) $d['project_id'], 'open' => (int) $d['action_id']]);
        }

        return null;
    }
}
