{{-- Centered modal of the administration area. Open with $dispatch('open-modal', 'name'); close with Esc, the X button or the backdrop.
     Slot = body (scrolls when taller than the screen); the optional "footer" slot holds the action buttons. --}}
@props(['name', 'title', 'subtitle' => null, 'maxWidth' => 'max-w-2xl', 'show' => false])
<div x-data="{ show: @js($show) }" x-cloak
     x-on:open-modal.window="if ($event.detail === @js($name)) show = true"
     x-on:close-modal.window="if ($event.detail === @js($name)) show = false"
     x-on:keydown.escape.window="show = false"
     x-show="show" style="display: none;"
     class="fixed inset-0 z-[70] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="dlg-{{ $name }}">
    <div class="absolute inset-0 bg-scrim" @click="show = false" x-show="show" x-transition.opacity></div>
    <div x-show="show" x-transition class="card relative flex max-h-[90vh] w-full {{ $maxWidth }} flex-col overflow-hidden shadow-xl">
        <header class="flex items-start justify-between gap-4 border-b border-line px-6 py-4">
            <div class="min-w-0">
                <h2 id="dlg-{{ $name }}" class="text-lg font-semibold text-ink">{{ $title }}</h2>
                @if ($subtitle)<p class="mt-0.5 text-sm text-muted">{{ $subtitle }}</p>@endif
            </div>
            <button type="button" @click="show = false" class="rounded-lg p-1.5 text-muted transition hover:bg-canvas hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" aria-label="{{ __('Close') }}"><x-icon name="x" class="h-5 w-5" /></button>
        </header>
        <div class="min-h-0 flex-1 overflow-y-auto px-6 py-5 text-sm">{{ $slot }}</div>
        @isset($footer)<footer class="flex flex-wrap items-center justify-end gap-2 border-t border-line bg-canvas px-6 py-4">{{ $footer }}</footer>@endisset
    </div>
</div>
