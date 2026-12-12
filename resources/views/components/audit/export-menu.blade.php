{{-- "Export" dropdown: CSV plus PDF (or JSON where still used). --}}
@props(['csv', 'json' => null, 'pdf' => null])
<div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
    <button type="button" class="btn-secondary" @click="open = ! open" :aria-expanded="open" aria-haspopup="menu">
        <x-icon name="upload" class="h-5 w-5" />{{ __('Export') }}<x-icon name="chevron-down" class="h-4 w-4 text-muted" />
    </button>
    <div x-show="open" x-cloak x-transition.opacity.duration.100ms role="menu" @click="open = false"
         class="absolute end-0 z-50 mt-2 w-48 rounded-xl border border-line bg-surface py-1 shadow-lg" style="display: none;">
        <x-crawls.menu-item :href="$csv" icon="table">{{ __('Export CSV') }}</x-crawls.menu-item>
        @if ($json)<x-crawls.menu-item :href="$json" icon="document">{{ __('Export JSON') }}</x-crawls.menu-item>@endif
        @if ($pdf)<x-crawls.menu-item :href="$pdf" icon="document">{{ __('Export PDF') }}</x-crawls.menu-item>@endif
    </div>
</div>
