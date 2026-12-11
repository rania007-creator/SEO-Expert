<x-admin-layout>
    <x-slot name="header"><x-page-header :title="__('All notifications')" :subtitle="__('Registration requests, platform alerts and system updates')" icon="bell">
        <form method="POST" action="{{ route('admin.notifications.read-all') }}">@csrf<button class="btn-secondary">{{ __('Mark all as read') }}</button></form>
    </x-page-header></x-slot>
    <div class="mx-auto max-w-4xl space-y-5 px-4 py-6 sm:px-6 lg:px-8" x-data="{ detail: null }">
        <nav class="flex gap-2" aria-label="{{ __('Filter') }}">
            @foreach (['all' => 'All', 'unread' => 'Unread'] as $v => $l)
                <a href="{{ route('admin.notifications', $v === 'all' ? [] : ['filter' => $v]) }}" @if ($filter === $v) aria-current="page" @endif class="rounded-xl px-3.5 py-2 text-sm font-medium transition {{ $filter === $v ? 'bg-action text-white' : 'border border-line bg-surface text-ink hover:bg-canvas' }}">{{ __($l) }}</a>
            @endforeach
        </nav>
        <ul class="space-y-3">
            @forelse ($notifications as $n)
                @php($d = $n->data)
                <li class="rounded-xl border p-4 {{ $n->read_at ? 'border-line bg-surface' : 'border-action/40 bg-action/5' }}">
                    <div class="flex items-start justify-between gap-4">
                        <button type="button" class="min-w-0 flex-1 text-left" @click="detail = @js(['title' => $d['title'] ?? __('Notification'), 'message' => $d['message'] ?? '', 'url' => $d['url'] ?? null, 'at' => $n->created_at->format('d-M-Y, g:i a')])">
                            <span class="flex items-center gap-2"><span class="font-semibold text-ink">{{ $d['title'] ?? __('Notification') }}</span>@unless ($n->read_at)<x-badge color="info">{{ __('Unread') }}</x-badge>@endunless</span>
                            <span class="mt-1 block text-sm text-muted">{{ $d['message'] ?? '' }}</span>
                            <span class="mt-1.5 block text-xs text-muted">{{ $n->created_at->format('d-M-Y, g:i a') }}</span>
                        </button>
                        <div class="flex shrink-0 flex-wrap justify-end gap-2">
                            @if (! empty($d['url']))<a href="{{ $d['url'] }}" class="btn-secondary">{{ __('Open') }}</a>@endif
                            @unless ($n->read_at)<form method="POST" action="{{ route('admin.notifications.read', $n->id) }}">@csrf<button class="btn-secondary">{{ __('Mark read') }}</button></form>@endunless
                            <form method="POST" action="{{ route('admin.notifications.destroy', $n->id) }}">@csrf @method('DELETE')<button class="btn-secondary" aria-label="{{ __('Delete notification') }}"><x-icon name="x" class="h-4 w-4" /></button></form>
                        </div>
                    </div>
                </li>
            @empty
                <li class="card p-10 text-center text-muted">{{ __('No notifications.') }}</li>
            @endforelse
        </ul>
        {{ $notifications->links() }}

        <div x-show="detail" x-cloak style="display: none;" class="fixed inset-0 z-[70] flex items-center justify-center p-4" role="dialog" aria-modal="true" @keydown.escape.window="detail = null">
            <div class="absolute inset-0 bg-scrim" @click="detail = null"></div>
            <div class="card relative w-full max-w-lg shadow-xl">
                <div class="flex items-start justify-between gap-4 border-b border-line px-6 py-4"><div><h2 class="text-lg font-semibold text-ink" x-text="detail?.title"></h2><p class="text-xs text-muted" x-text="detail?.at"></p></div><button type="button" @click="detail = null" class="rounded-lg p-1.5 text-muted hover:bg-canvas hover:text-ink" aria-label="{{ __('Close') }}"><x-icon name="x" class="h-5 w-5" /></button></div>
                <p class="px-6 py-5 text-sm text-ink" x-text="detail?.message"></p>
                <div class="flex justify-end gap-2 border-t border-line bg-canvas px-6 py-4"><button type="button" class="btn-secondary" @click="detail = null">{{ __('Close') }}</button><a x-show="detail?.url" :href="detail?.url" class="btn-primary">{{ __('Review') }}</a></div>
            </div>
        </div>
    </div>
</x-admin-layout>
