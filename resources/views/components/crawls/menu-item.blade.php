{{-- One entry of a kebab / export menu: a link by default, a submit button with :as="'button'". --}}
@props(['icon' => null, 'danger' => false, 'as' => 'a'])
@php($classes = 'flex w-full items-center gap-2.5 px-3.5 py-2 text-left text-sm transition hover:bg-canvas focus:bg-canvas focus:outline-none '.($danger ? 'text-danger' : 'text-ink'))
@if ($as === 'button')
    <button type="submit" role="menuitem" {{ $attributes->merge(['class' => $classes]) }}>@if ($icon)<x-icon :name="$icon" class="h-4 w-4 shrink-0 {{ $danger ? '' : 'text-muted' }}" />@endif{{ $slot }}</button>
@else
    <a role="menuitem" {{ $attributes->merge(['class' => $classes]) }}>@if ($icon)<x-icon :name="$icon" class="h-4 w-4 shrink-0 {{ $danger ? '' : 'text-muted' }}" />@endif{{ $slot }}</a>
@endif
