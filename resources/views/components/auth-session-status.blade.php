@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'alert font-medium']) }} style="--badge-color: var(--color-success)">
        {{ $status }}
    </div>
@endif
