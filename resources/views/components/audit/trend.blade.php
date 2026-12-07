{{-- Score history: one point per analysed crawl, as an accessible SVG line chart. $points = list of [label, value]. --}}
@props(['points'])
@php
    $w = 600; $h = 180; $padX = 36; $padY = 20;
    $n = count($points);
    $x = fn ($i) => $n === 1 ? $w / 2 : $padX + ($w - 2 * $padX) * $i / ($n - 1);
    $y = fn ($v) => $padY + ($h - 2 * $padY) * (1 - $v / 100);
    $line = collect($points)->map(fn ($p, $i) => round($x($i), 1).','.round($y($p[1]), 1))->implode(' ');
@endphp
<figure>
    <svg viewBox="0 0 {{ $w }} {{ $h }}" class="h-auto w-full" role="img" aria-label="{{ __('Health score of the last :n crawls', ['n' => $n]) }}">
        @foreach ([0, 50, 100] as $tick)
            <line x1="{{ $padX }}" x2="{{ $w - $padX }}" y1="{{ $y($tick) }}" y2="{{ $y($tick) }}" class="stroke-line" stroke-width="1" />
            <text x="{{ $padX - 8 }}" y="{{ $y($tick) + 4 }}" text-anchor="end" class="fill-muted" font-size="11">{{ $tick }}</text>
        @endforeach
        @if ($n > 1)<polyline points="{{ $line }}" fill="none" class="stroke-action" stroke-width="3" stroke-linejoin="round" stroke-linecap="round" />@endif
        @foreach ($points as $i => $p)
            <circle cx="{{ $x($i) }}" cy="{{ $y($p[1]) }}" r="5" class="fill-action stroke-surface" stroke-width="2"><title>{{ $p[0] }}: {{ $p[1] }}</title></circle>
            <text x="{{ $x($i) }}" y="{{ $h - 2 }}" text-anchor="middle" class="fill-muted" font-size="10">{{ $p[0] }}</text>
        @endforeach
    </svg>
    <figcaption class="sr-only">{{ collect($points)->map(fn ($p) => $p[0].': '.$p[1])->implode('; ') }}</figcaption>
</figure>
