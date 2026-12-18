{{-- Date range shared by the Overview charts and the keyword detail chart. --}}
<div class="card flex flex-wrap items-center justify-between gap-3 p-4">
    <div role="group" aria-label="{{ __('Date range') }}" class="flex flex-wrap items-center gap-2">
        <span class="mr-1 text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Date range') }}</span>
        @foreach ([7 => __('Last 7 days'), 28 => __('Last 28 days'), 90 => __('Last 90 days')] as $n => $label)
            <button type="button" @click="range = {{ $n }}" :aria-pressed="range === {{ $n }}" class="rounded-xl border px-3.5 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action"
                    :class="range === {{ $n }} ? 'border-action bg-action text-white' : 'border-line bg-surface text-muted hover:bg-canvas hover:text-ink'">{{ $label }}</button>
        @endforeach
    </div>
    <p class="text-xs text-muted"><span x-text="fmtDate(rangeFrom)"></span> – <span x-text="fmtDate(data.meta.latest_date)"></span> · {{ __('Charts follow the range. Table figures and position changes use the last 28 days, compared with the 28 days before.') }}</p>
</div>
