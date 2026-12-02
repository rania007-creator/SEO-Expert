@props(['role'])
@php
    $classes = match ($role) {
        \App\Enums\Role::Owner => 'bg-indigo-100 text-indigo-800',
        \App\Enums\Role::SeoManager => 'bg-blue-100 text-blue-800',
        \App\Enums\Role::Editor => 'bg-amber-100 text-amber-800',
        default => 'bg-gray-200 text-gray-800',
    };
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium '.$classes]) }}>{{ $role->label() }}</span>
