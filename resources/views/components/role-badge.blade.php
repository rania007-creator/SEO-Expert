@props(['role'])
@php
    $color = match ($role) {
        \App\Enums\Role::Owner, \App\Enums\Role::SeoManager => 'info',
        default => 'neutral',
    };
@endphp
<x-badge :color="$color" {{ $attributes }}>{{ $role->label() }}</x-badge>
