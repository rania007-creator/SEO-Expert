{{-- Live progress of a crawl: polls the JSON endpoint every 3 seconds and reloads the page once it has finished. --}}
@props(['project', 'crawl'])
<div class="accent-card space-y-5 p-5 pl-7 sm:p-6 sm:pl-8" style="--tone: var(--color-info)" aria-live="polite"
     x-data="{
        state: @js(['status' => $crawl->status->value, 'label' => $crawl->status->label(), 'progress' => $crawl->progress_pct, 'pages_crawled' => $crawl->pages_crawled, 'pages_found' => $crawl->pages_found, 'queue_size' => $crawl->queue_size, 'errors' => $crawl->errors_count, 'elapsed_seconds' => $crawl->durationSeconds() ?? 0, 'finished' => $crawl->status->isFinished()]),
        timer: null,
        fmt(s) { s = Math.max(0, s || 0); return Math.floor(s / 60) + 'm ' + String(s % 60).padStart(2, '0') + 's'; },
        async poll() {
            try {
                const r = await fetch(@js(route('crawls.progress', [$project, $crawl])), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
                if (!r.ok) return;
                this.state = await r.json();
                if (this.state.finished) { clearInterval(this.timer); window.location.reload(); }
            } catch (e) { /* network hiccup: try again on the next tick */ }
        }
     }"
     x-init="timer = setInterval(() => poll(), 3000)">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="flex items-center gap-3 text-base font-semibold text-ink"><span class="tint-icon flex h-11 w-11 items-center justify-center rounded-xl"><x-icon name="search" class="h-6 w-6" /></span>{{ __('Crawl in Progress') }}</h2>
        <x-badge color="info"><span x-text="state.label">{{ $crawl->status->label() }}</span></x-badge>
    </div>
    <div class="h-3 w-full overflow-hidden rounded-full bg-surface" role="progressbar" aria-label="{{ __('Crawl progress') }}" :aria-valuenow="state.progress" aria-valuemin="0" aria-valuemax="100">
        <div class="h-full rounded-full bg-action transition-all duration-500" :style="`width: ${state.progress}%`" style="width: {{ $crawl->progress_pct }}%"></div>
    </div>
    <dl class="grid grid-cols-2 gap-4 text-sm sm:grid-cols-5">
        <div><dt class="text-muted">{{ __('Pages crawled') }}</dt><dd class="text-lg font-bold text-ink" x-text="state.pages_crawled">{{ $crawl->pages_crawled }}</dd></div>
        <div><dt class="text-muted">{{ __('Pages found') }}</dt><dd class="text-lg font-bold text-ink" x-text="state.pages_found">{{ $crawl->pages_found }}</dd></div>
        <div><dt class="text-muted">{{ __('In queue') }}</dt><dd class="text-lg font-bold text-ink" x-text="state.queue_size">{{ $crawl->queue_size }}</dd></div>
        <div><dt class="text-muted">{{ __('Errors') }}</dt><dd class="text-lg font-bold text-ink" x-text="state.errors">{{ $crawl->errors_count }}</dd></div>
        <div><dt class="text-muted">{{ __('Elapsed') }}</dt><dd class="text-lg font-bold text-ink" x-text="fmt(state.elapsed_seconds)">{{ gmdate('i\m s\s', $crawl->durationSeconds() ?? 0) }}</dd></div>
    </dl>
    @can('manage', $project)
        <form method="POST" action="{{ route('crawls.cancel', [$project, $crawl]) }}" onsubmit="return confirm(@js(__('Cancel this crawl? The pages crawled so far are kept.')))">
            @csrf
            <button class="btn-secondary text-danger"><x-icon name="x" class="h-5 w-5" />{{ __('Cancel crawl') }}</button>
        </form>
    @endcan
</div>
