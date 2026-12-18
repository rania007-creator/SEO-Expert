{{-- Module 11: Alerts center. Filters are plain links/GET form; acknowledge and resolve are POST forms for the owner and SEO managers (the
     server checks the role again). Evidence comes from the alert's data; everything is escaped. --}}
@php
    use App\Enums\AlertSeverity;
    use App\Enums\AlertType;
    $sevTone = ['critical' => 'danger', 'warning' => 'warning', 'info' => 'info'];
    $stTone = ['open' => 'danger', 'acknowledged' => 'warning', 'resolved' => 'success'];
    $tabs = ['active' => __('Active'), 'open' => __('Open'), 'acknowledged' => __('Acknowledged'), 'resolved' => __('Resolved'), 'all' => __('All')];
@endphp
<x-app-layout>
    <x-slot name="header"><x-page-header :title="__('Alerts')" :subtitle="$project->name.' · '.$project->domain" icon="exclamation">
        <a href="{{ route('monitoring.index', $project) }}" class="btn-secondary"><x-icon name="chart" class="h-5 w-5" />{{ __('Monitoring') }}</a>
        <a href="{{ route('alerts.preferences', $project) }}" class="btn-secondary"><x-icon name="cog" class="h-5 w-5" />{{ __('Notification settings') }}</a>
    </x-page-header></x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <nav class="flex flex-wrap gap-2" aria-label="{{ __('Alert status') }}">
            @foreach ($tabs as $key => $label)
                @php($n = $key === 'active' ? ($counts['open'] ?? 0) + ($counts['acknowledged'] ?? 0) : ($key === 'all' ? $counts->sum() : ($counts[$key] ?? 0)))
                <a href="{{ route('alerts.index', ['project' => $project, 'status' => $key, 'severity' => $filters['severity'], 'type' => $filters['type']]) }}"
                   @class(['btn-primary' => $filters['status'] === $key, 'btn-secondary' => $filters['status'] !== $key]) @if ($filters['status'] === $key) aria-current="page" @endif>{{ $label }} <span class="tabular-nums">({{ $n }})</span></a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('alerts.index', $project) }}" class="card flex flex-wrap items-end gap-3 p-4">
            <input type="hidden" name="status" value="{{ $filters['status'] }}">
            <div><label for="f-sev" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Severity') }}</label>
                <select id="f-sev" name="severity" class="input"><option value="">{{ __('All') }}</option>
                    @foreach (AlertSeverity::cases() as $s)<option value="{{ $s->value }}" @selected($filters['severity'] === $s->value)>{{ $s->label() }}</option>@endforeach</select></div>
            <div><label for="f-type" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Type') }}</label>
                <select id="f-type" name="type" class="input"><option value="">{{ __('All') }}</option>
                    @foreach (AlertType::cases() as $t)<option value="{{ $t->value }}" @selected($filters['type'] === $t->value)>{{ __($t->label()) }}</option>@endforeach</select></div>
            <button type="submit" class="btn-secondary">{{ __('Filter') }}</button>
        </form>

        @if ($alerts->isEmpty())
            <x-crawls.panel tone="success" icon="check-circle" :title="__('No alerts here')" :subtitle="__('Alerts appear when traffic drops, pages break, rankings move, a change fails or a connection needs attention. They are checked every hour and after each daily snapshot.')" />
        @endif

        <ul class="space-y-3">
            @foreach ($alerts as $a)
                <li id="alert-{{ $a->id }}" x-data="{ more: {{ $open === $a->id ? 'true' : 'false' }} }" @class(['card p-4', 'ring-2 ring-action' => $open === $a->id])>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-center gap-2 text-sm"><x-badge :color="$sevTone[$a->severity->value]">{{ $a->severity->label() }}</x-badge>
                                <x-badge :color="$stTone[$a->status]">{{ __(ucfirst($a->status)) }}</x-badge><span class="text-xs text-muted">{{ __($a->type->label()) }}</span></p>
                            <h2 class="mt-1 break-words text-base font-semibold text-ink">{{ $a->title }}</h2>
                            <p class="mt-1 break-words text-sm text-ink">{{ $a->message }}</p>
                            <p class="mt-1 text-xs text-muted">{{ __('First seen :f · last seen :l', ['f' => $a->first_triggered_at->diffForHumans(), 'l' => $a->last_triggered_at->diffForHumans()]) }}
                                @if ($a->occurrences > 1) · {{ trans_choice('{2,*} :count occurrences', $a->occurrences) }} @endif
                                @if ($a->status === 'resolved') · {{ $a->auto_resolved ? __('resolved automatically when the problem cleared') : __('resolved by a person') }} @endif</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="btn-secondary" @click="more = !more" :aria-expanded="more.toString()">{{ __('Details') }}</button>
                            @if ($canManage && $a->status === 'open')
                                <form method="POST" action="{{ route('alerts.acknowledge', [$project, $a->id]) }}">@csrf<button type="submit" class="btn-secondary">{{ __('Acknowledge') }}</button></form>
                            @endif
                            @if ($canManage && $a->status !== 'resolved')
                                <form method="POST" action="{{ route('alerts.resolve', [$project, $a->id]) }}">@csrf<button type="submit" class="btn-primary">{{ __('Resolve') }}</button></form>
                            @endif
                        </div>
                    </div>
                    <div x-show="more" x-cloak class="mt-3 space-y-2 border-t border-line pt-3 text-sm">
                        @php($d = (array) ($a->data ?? []))
                        @if (! empty($d['action_id']))
                            <p><a class="link" href="{{ route('actions.index', ['project' => $project, 'open' => (int) $d['action_id']]) }}">{{ __('Open the action in the Action Center') }}</a></p>
                        @endif
                        @if (! empty($d['pages']))
                            <ul class="space-y-1">@foreach (array_slice((array) $d['pages'], 0, 20) as $p)<li class="break-all text-ink">{{ $p['url'] ?? '' }} @if (! empty($p['clicks']))<span class="text-xs text-muted">· {{ __(':n clicks in 28 days', ['n' => number_format((int) $p['clicks'])]) }}</span>@endif</li>@endforeach</ul>
                        @endif
                        @if (! empty($d['keywords']))
                            <ul class="space-y-1">@foreach (array_slice((array) $d['keywords'], 0, 20) as $k)<li class="text-ink">"{{ $k['keyword'] ?? '' }}" <span class="tabular-nums text-muted">{{ $k['from'] ?? '' }} → {{ $k['to'] ?? '' }}</span></li>@endforeach</ul>
                        @endif
                        @if (isset($d['baseline_mean']))
                            <p class="text-ink">{{ __('Last 7 days: :c clicks. Weekly baseline: :m (±:sd). Drop: :p%.', ['c' => $d['current'], 'm' => $d['baseline_mean'], 'sd' => $d['baseline_sd'], 'p' => $d['drop_pct']]) }}</p>
                        @endif
                        @if (! empty($d['opportunities']))
                            <ul class="space-y-1">@foreach (array_slice((array) $d['opportunities'], 0, 20) as $o)<li class="text-ink">"{{ $o['query'] ?? '' }}" <span class="text-muted">· {{ __('score :s', ['s' => $o['score'] ?? '']) }}</span></li>@endforeach</ul>
                        @endif
                        @if (! empty($d['folded']))<p class="text-xs text-muted">{{ __(':n related alerts were folded into this one to avoid an alert storm.', ['n' => (int) $d['folded']]) }}</p>@endif
                    </div>
                </li>
            @endforeach
        </ul>
        {{ $alerts->links() }}
    </div>
</x-app-layout>
