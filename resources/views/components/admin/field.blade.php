{{-- Label above a filter / form field. --}}
@props(['label', 'for'])
<div class="min-w-0"><label for="{{ $for }}" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-muted">{{ $label }}</label>{{ $slot }}</div>
