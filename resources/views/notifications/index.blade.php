{{-- Module 11: the signed-in user's own notifications (alerts and Action Center notices). --}}
<x-app-layout>
    <x-slot name="header"><x-page-header :title="__('Notifications')" icon="bell">
        <form method="POST" action="{{ route('notifications.read') }}">@csrf<button type="submit" class="btn-secondary"><x-icon name="check" class="h-5 w-5" />{{ __('Mark all as read') }}</button></form>
    </x-page-header></x-slot>

    <div class="mx-auto max-w-3xl space-y-3 px-4 py-6 sm:px-6 lg:px-8">
        @forelse ($items as $n)
            @php($url = $link($n))
            <div @class(['card flex items-start justify-between gap-3 p-4', 'ring-1 ring-action' => $n->read_at === null])>
                <div class="min-w-0">
                    <p class="break-words text-sm text-ink">@if ($n->read_at === null)<span class="sr-only">{{ __('Unread:') }}</span>@endif{{ (string) ($n->data['message'] ?? __('Notification')) }}</p>
                    <p class="mt-0.5 text-xs text-muted">{{ $n->created_at->diffForHumans() }}</p>
                </div>
                @if ($url)<a href="{{ $url }}" class="btn-secondary shrink-0">{{ __('Open') }}</a>@endif
            </div>
        @empty
            <x-crawls.panel tone="neutral" icon="bell" :title="__('No notifications')" :subtitle="__('Alerts and Action Center notices for your projects appear here.')" />
        @endforelse
        {{ $items->links() }}
    </div>
</x-app-layout>
