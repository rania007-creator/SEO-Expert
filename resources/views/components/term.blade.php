{{-- Small "what does this mean?" helper for SEO terms. --}}
@props(['text'])
<span {{ $attributes->merge(['class' => 'relative inline-flex align-middle']) }} x-data="{ open: false }" @mouseleave="open = false">
    <button type="button" class="ms-1 h-4 w-4 rounded-full bg-line text-ink text-[10px] font-semibold leading-4 text-center focus:outline-none focus:ring-2 focus:ring-action"
            @click="open = !open" @focus="open = true" @blur="open = false" aria-label="{{ __('What does this mean?') }}">?</button>
    <span x-show="open" x-cloak role="tooltip" class="absolute left-0 top-5 z-20 w-64 rounded-lg bg-sidebar p-2.5 text-xs text-on-dark shadow-lg">{{ $text }}</span>
</span>
