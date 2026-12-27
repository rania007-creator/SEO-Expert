{{-- A percentage change; $better = 1 when higher is better, -1 when lower is better (position). --}}
@if ($v === null)<span class="flat">—</span>@else<span class="{{ abs($v) < 0.05 ? 'flat' : (($v * ($better ?? 1)) > 0 ? 'up' : 'down') }}">{{ $v > 0 ? '+' : '' }}{{ number_format($v, 1) }}%</span>@endif
