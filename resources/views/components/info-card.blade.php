{{-- Summary card (design reference): small uppercase label, large value, one-line hint, icon tile on the right, accent bar on the left.
     tone: info | success | warning | danger | neutral --}}
@props(['label', 'icon', 'tone' => 'info', 'hint' => null])
<div {{ $attributes->merge(['class' => 'accent-card flex min-h-[7rem] items-start justify-between gap-3 p-5 pl-7']) }} style="--tone: var(--color-{{ $tone }})">
    <div class="min-w-0 flex-1">
        <dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ $label }}</dt>
        <dd class="mt-2 break-words text-xl font-bold leading-snug text-ink">{{ $slot }}</dd>
        @if ($hint)<p class="mt-1.5 text-xs text-muted">{{ $hint }}</p>@endif
    </div>
    <span class="tint-icon flex h-11 w-11 shrink-0 items-center justify-center rounded-xl"><x-icon :name="$icon" class="h-5 w-5" /></span>
</div>
