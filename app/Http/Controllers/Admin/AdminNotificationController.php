<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** In-app notifications of the signed-in Super Admin (the bell and the All notifications page). Every query is scoped to that user. */
class AdminNotificationController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->query('filter') === 'unread' ? 'unread' : 'all';
        $query = $filter === 'unread' ? $request->user()->unreadNotifications() : $request->user()->notifications();

        return view('admin.notifications', ['notifications' => $query->paginate(20)->withQueryString(), 'filter' => $filter]);
    }

    public function read(Request $request, string $id): JsonResponse|RedirectResponse
    {
        $request->user()->notifications()->whereKey($id)->firstOrFail()->markAsRead();

        return $this->done($request);
    }

    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $this->done($request);
    }

    public function destroy(Request $request, string $id): JsonResponse|RedirectResponse
    {
        $request->user()->notifications()->whereKey($id)->firstOrFail()->delete();

        return $this->done($request);
    }

    private function done(Request $request): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['unread' => $request->user()->unreadNotifications()->count()])
            : back()->with('success', 'Notifications updated.');
    }
}
