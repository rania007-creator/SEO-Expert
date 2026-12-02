{{-- Light/dark switch; state lives in the Alpine "theme" store (resources/js/app.js). --}}
<button type="button" x-data @click="$store.theme.toggle()" {{ $attributes->merge(['class' => 'flex h-10 w-10 items-center justify-center rounded-full border border-line bg-surface text-ink transition hover:bg-canvas focus:outline-none focus-visible:ring-2 focus-visible:ring-action']) }}
        :aria-label="$store.theme.dark ? @js(__('Switch to light theme')) : @js(__('Switch to dark theme'))">
    <span x-show="$store.theme.dark" x-cloak><x-icon name="sun" /></span>
    <span x-show="!$store.theme.dark"><x-icon name="moon" /></span>
</button>
