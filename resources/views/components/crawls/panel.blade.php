{{-- Information block (design reference): accent bar on the left, heading + description, icon tile on the right, body below.
     tone: info | success | warning | danger | neutral. Same padding, radius and shadow everywhere. --}}
@props(['tone' => 'info', 'icon' => 'search', 'title', 'subtitle' => null])
<section {{ $attributes->merge(['class' => 'accent-card p-5 pl-7 sm:p-6 sm:pl-8']) }} style="--tone: var(--color-{{ $tone }})">
    <div class="flex items-start justify-between gap-4">
        <div class="min-w-0 flex-1">
            <h2 class="text-base font-semibold text-ink">{{ $title }}</h2>
            @if ($subtitle)<p class="mt-1 text-sm text-muted">{{ $subtitle }}</p>@endif
        </div>
        <span class="tint-icon flex h-11 w-11 shrink-0 items-center justify-center rounded-xl"><x-icon :name="$icon" class="h-5 w-5" /></span>
    </div>
    @if (! $slot->isEmpty())<div class="mt-4 text-sm">{{ $slot }}</div>@endif
</section>
