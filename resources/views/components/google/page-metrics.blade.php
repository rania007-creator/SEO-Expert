{{-- Search metrics of one crawled page (M5.9), for the page-detail screens. Props: `page` = ['clicks','impressions','ctr','position','queries'=>[['label','clicks','impressions','position']]].
     Not included in the existing page-detail views yet (those are Module 2/4 files); shown in the Google preview only. --}}
@props(['page'])
<x-crawls.panel tone="info" icon="search" :title="__('Search Performance')" :subtitle="__('Clicks and impressions from Google for this page (sample data).')">
    <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([[__('Clicks'), number_format($page['clicks'])], [__('Impressions'), number_format($page['impressions'])], [__('CTR'), number_format($page['ctr'] * 100, 2).'%'], [__('Position'), number_format($page['position'], 1)]] as [$l, $v])
            <div class="rounded-xl border border-line bg-surface px-3 py-2.5"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ $l }}</dt><dd class="mt-1 text-lg font-bold text-ink">{{ $v }}</dd></div>
        @endforeach
    </dl>
    <h3 class="mb-2 mt-4 text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Top queries') }}</h3>
    <div class="table-scroll">
        <table class="w-full min-w-[24rem] text-sm">
            <thead class="table-head"><tr><th scope="col" class="px-3 py-2 text-left">{{ __('Query') }}</th><th scope="col" class="px-3 py-2 text-right">{{ __('Clicks') }}</th><th scope="col" class="px-3 py-2 text-right">{{ __('Impr.') }}</th><th scope="col" class="px-3 py-2 text-right">{{ __('Pos.') }}</th></tr></thead>
            <tbody>
                @foreach ($page['queries'] as $q)
                    <tr class="table-row"><td class="px-3 py-2 text-ink">{{ $q['label'] }}</td><td class="px-3 py-2 text-right tabular-nums text-ink">{{ number_format($q['clicks']) }}</td><td class="px-3 py-2 text-right tabular-nums text-ink">{{ number_format($q['impressions']) }}</td><td class="px-3 py-2 text-right tabular-nums text-ink">{{ number_format($q['position'], 1) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-crawls.panel>
