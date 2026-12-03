{{-- Page title block. Slot = actions (right side). --}}
@props(['title', 'subtitle' => null, 'icon' => null])
<div class="flex flex-wrap items-center justify-between gap-4">
    <div class="flex min-w-0 items-center gap-4">
        @if ($icon)
            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-action text-white"><x-icon :name="$icon" class="h-6 w-6" /></span>
        @endif
        <div class="min-w-0">
            <h1 class="truncate text-2xl font-bold tracking-tight text-ink">{{ $title }}</h1>
            @if ($subtitle)<p class="mt-0.5 text-sm text-muted">{{ $subtitle }}</p>@endif
        </div>
    </div>
    @if (! $slot->isEmpty())<div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>@endif
</div>
