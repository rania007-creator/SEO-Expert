{{-- Header of a list card on the page details: a lightly tinted strip with an icon chip, the title and a one-line description.
     tone: info | success | warning | neutral (the existing semantic tones, so it follows the light and dark theme). --}}
@props(['title', 'subtitle' => null, 'icon', 'tone' => 'info'])
<div class="tint flex items-center gap-3.5 border-b px-5 py-4" style="--tone: var(--color-{{ $tone }})">
    <span class="tint-icon flex h-10 w-10 shrink-0 items-center justify-center rounded-xl"><x-icon :name="$icon" class="h-5 w-5" /></span>
    <div class="min-w-0">
        <h2 class="text-base font-semibold text-ink">{{ $title }}</h2>
        @if ($subtitle)<p class="mt-0.5 text-sm text-muted">{{ $subtitle }}</p>@endif
    </div>
</div>
