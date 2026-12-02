@props(['active'])

@php
$classes = ($active ?? false)
            ? 'block w-full border-l-4 border-action bg-canvas ps-3 pe-4 py-2 text-start text-base font-medium text-ink focus:outline-none'
            : 'block w-full border-l-4 border-transparent ps-3 pe-4 py-2 text-start text-base font-medium text-muted hover:bg-canvas hover:text-ink focus:outline-none';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
