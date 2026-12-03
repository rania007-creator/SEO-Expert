{{-- Text input. Optional leading icon: <x-text-input icon="mail" ... />; layout classes go on the wrapper. --}}
@props(['disabled' => false, 'icon' => null])
@if ($icon)
    <div {{ $attributes->only('class')->merge(['class' => 'relative']) }}>
        <x-icon :name="$icon" class="pointer-events-none absolute left-3.5 top-1/2 h-5 w-5 -translate-y-1/2 text-muted" />
        <input @disabled($disabled) {{ $attributes->except('class')->merge(['class' => 'input input-with-icon']) }}>
    </div>
@else
    <input @disabled($disabled) {{ $attributes->merge(['class' => 'input']) }}>
@endif
