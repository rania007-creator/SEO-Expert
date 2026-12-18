{{-- Date-range picker + compare toggle shared by the Search Console and Analytics tabs. The figures are loaded from the server for the chosen dates. --}}
<div class="card p-5">
    <div class="flex flex-wrap items-end gap-4">
        <div role="group" aria-label="{{ __('Date range') }}">
            <span class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Date range') }}</span>
            <div class="flex flex-wrap gap-2">
                @foreach ([7 => __('Last 7 days'), 28 => __('Last 28 days'), 90 => __('Last 90 days')] as $n => $label)
                    <button type="button" @click="setRange({{ $n }})" :aria-pressed="range === {{ $n }}" class="rounded-xl border px-3.5 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action"
                            :class="range === {{ $n }} ? 'border-action bg-action text-white' : 'border-line bg-surface text-muted hover:bg-canvas hover:text-ink'">{{ $label }}</button>
                @endforeach
                <button type="button" @click="range = 'custom'" :aria-pressed="range === 'custom'" class="rounded-xl border px-3.5 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action"
                        :class="range === 'custom' ? 'border-action bg-action text-white' : 'border-line bg-surface text-muted hover:bg-canvas hover:text-ink'">{{ __('Custom') }}</button>
            </div>
        </div>
        <div class="flex flex-wrap items-end gap-3" x-show="range === 'custom'">
            <div><label for="d-from" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('From') }}</label><input id="d-from" type="date" class="input" x-model="from" :min="first" :max="latest"></div>
            <div><label for="d-to" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('To') }}</label><input id="d-to" type="date" class="input" x-model="to" :min="first" :max="latest"></div>
            <button type="button" class="btn-secondary" @click="applyCustom()">{{ __('Apply') }}</button>
        </div>
        <label class="flex items-center gap-2 pb-2.5 text-sm text-ink sm:ml-auto"><input type="checkbox" class="checkbox" x-model="compare" @change="reload()">{{ __('Compare to previous period') }}</label>
    </div>
    <p class="mt-3 text-sm text-danger" x-show="rangeError" x-text="rangeError" role="alert"></p>
    <p class="mt-3 text-sm text-danger" x-show="loadError" x-text="loadError" role="alert"></p>
    <p class="mt-3 text-xs text-muted"><span x-text="fmtDate(from) + ' – ' + fmtDate(to)"></span> · <span x-text="days"></span> {{ __('days') }}
        <template x-if="compare"><span><template x-if="hasPrev"><span> · {{ __('compared with') }} <span x-text="fmtDate(prevFrom) + ' – ' + fmtDate(prevTo)"></span></span></template><template x-if="!hasPrev"><span> · {{ __('not enough earlier data to compare') }}</span></template></span></template></p>
</div>
