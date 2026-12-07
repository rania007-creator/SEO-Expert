{{-- Circular score gauge (0-100). A missing score shows "n/a". --}}
@props(['score' => null, 'size' => 'h-36 w-36', 'label' => null])
@php
    $tone = \App\Models\CrawlScore::tone($score);
    $stroke = match ($tone) { 'success' => 'stroke-success', 'warning' => 'stroke-warning', 'danger' => 'stroke-danger', default => 'stroke-muted' };
    $circ = 2 * M_PI * 52;
    $offset = $score === null ? $circ : $circ * (1 - max(0, min(100, $score)) / 100);
@endphp
<div {{ $attributes->merge(['class' => 'relative inline-flex shrink-0 items-center justify-center '.$size]) }} role="img" aria-label="{{ $label ?? __('Score') }}: {{ $score ?? __('not available') }}">
    <svg viewBox="0 0 120 120" class="h-full w-full -rotate-90" aria-hidden="true">
        <circle cx="60" cy="60" r="52" fill="none" stroke-width="10" class="stroke-line" />
        <circle cx="60" cy="60" r="52" fill="none" stroke-width="10" stroke-linecap="round" class="{{ $stroke }} transition-all duration-500"
                stroke-dasharray="{{ round($circ, 2) }}" stroke-dashoffset="{{ round($offset, 2) }}" />
    </svg>
    <div class="absolute inset-0 flex flex-col items-center justify-center">
        <span class="text-3xl font-bold leading-none text-ink">{{ $score ?? 'n/a' }}</span>
        @if ($score !== null)<span class="mt-1 text-xs text-muted">/ 100</span>@endif
    </div>
</div>
