{{-- Small "what does this mean?" helper for SEO terms. --}}
@props(['text'])
<span {{ $attributes->merge(['class' => 'relative inline-flex align-middle']) }} x-data="{ open: false }" @mouseleave="open = false">
    <button type="button" class="ms-1 h-4 w-4 rounded-full bg-gray-200 text-gray-600 text-[10px] leading-4 text-center focus:outline-none focus:ring-2 focus:ring-indigo-500"
            @click="open = !open" @focus="open = true" @blur="open = false" aria-label="{{ __('What does this mean?') }}">?</button>
    <span x-show="open" x-cloak role="tooltip" class="absolute left-0 top-5 z-20 w-64 rounded bg-gray-900 p-2 text-xs text-white shadow">{{ $text }}</span>
</span>
