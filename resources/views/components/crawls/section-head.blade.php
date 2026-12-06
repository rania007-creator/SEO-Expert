{{-- Heading + one-line description for a table; the slot (optional) is shown on the right. --}}
@props(['title', 'subtitle' => null])
<div class="flex flex-wrap items-end justify-between gap-3 px-5 pt-5">
    <div class="min-w-0">
        <h2 class="text-base font-semibold text-ink">{{ $title }}</h2>
        @if ($subtitle)<p class="mt-0.5 text-sm text-muted">{{ $subtitle }}</p>@endif
    </div>
    @if (! $slot->isEmpty())<div class="flex flex-wrap gap-2 text-xs">{{ $slot }}</div>@endif
</div>
