{{--
    MAIN DASHBOARD (user level): one overview of every project the signed-in user may access. It is NOT the per-project SEO Dashboard.
    Real data: the project list (name, domain, verification, your role) comes from DashboardController (Project::visibleTo, the same rule as the project list).
    Sample data: every SEO figure (keywords, rankings, audits, actions, alerts, activity, reports) comes from dashboard/mock.php, is derived only from those
    accessible projects, and is labelled "Sample" on the page. Nothing here is calculated, saved or sent. Wiring later: a workspace service passes `$wd`
    (same shape as mock.php) and the `$wd ??=` line below is deleted.
--}}
@php
    use App\Enums\Role;
    use Illuminate\Support\Carbon;

    $projectRows = $projects->map(function ($p) {
        $q = ['project' => $p->id];

        return [
            'id' => $p->id, 'name' => $p->name, 'domain' => $p->domain, 'verified' => $p->isVerified(),
            'role' => $p->memberships->first()?->role, 'show' => route('projects.show', $p),
            'urls' => ! $p->isVerified() ? [] : [
                'project' => route('projects.show', $p), 'audit' => route('audit.overview', $q), 'keywords' => route('keywords.index', $q), 'competitors' => route('competitors.index', $q),
                'recommendations' => route('recommendations.index', $q), 'actions' => route('actions.index', $q), 'reports' => route('reports.index', $q), 'seo' => route('seo-dashboard.index', $q),
            ],
        ];
    })->all();
    $wd ??= require resource_path('views/dashboard/mock.php');
    $k = $wd['kpi'];
    $hasData = $wd['meta']['verified'] > 0;
    $unverified = collect($wd['projects'])->where('verified', false);
    $ago = fn (string $t) => Carbon::parse($t)->diffForHumans();
    $fmt = fn ($n) => number_format((int) $n);
@endphp
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Dashboard')" :subtitle="__('Your workspace across all projects')" icon="home">
            @can('create', \App\Models\Project::class)
                <a href="{{ route('projects.create') }}" class="btn-primary"><x-icon name="plus" class="h-5 w-5" />{{ __('New project') }}</a>
            @endcan
        </x-page-header>
    </x-slot>

    @include('dashboard.partials._script')
    @vite('resources/js/google-explorer.js')

    <div x-data="workspaceDashboard(@js(['daily' => $wd['daily'], 'weeks' => $wd['weeks']]))" class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">

        {{-- Welcome --}}
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold text-ink">{{ __('Welcome back, :name', ['name' => \Illuminate\Support\Str::of(auth()->user()->name)->before(' ')]) }}</h2>
                <p class="mt-1 text-sm text-muted">
                    {{ trans_choice(':count project|:count projects', $projects->count(), ['count' => $projects->count()]) }}
                    · {{ __(':n verified', ['n' => $wd['meta']['verified']]) }}
                    · {{ __('all projects you can access, no project selection needed') }}
                </p>
            </div>
            @if ($projects->isNotEmpty())
                <div class="flex items-center gap-2">
                    <label for="demo-state" class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Preview state') }}</label>
                    <select id="demo-state" class="input w-auto py-1.5" x-model="demo.state">
                        <option value="data">{{ __('Data available') }}</option>
                        <option value="loading">{{ __('Loading') }}</option>
                        <option value="error">{{ __('Error loading data') }}</option>
                    </select>
                </div>
            @endif
        </div>

        @if ($projects->isEmpty())
            {{-- No accessible project at all --}}
            <div class="card p-10 text-center">
                <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-action text-white"><x-icon name="folder" class="h-7 w-7" /></span>
                <p class="mt-4 text-lg font-semibold text-ink">{{ __('Your workspace is empty') }}</p>
                <p class="mx-auto mt-1 max-w-xl text-sm text-muted">{{ __('A project is one website. Create one, verify it, and this page will bring together its audits, keywords, competitors, recommendations, approvals and reports.') }}</p>
                @can('create', \App\Models\Project::class)
                    <a href="{{ route('projects.create') }}" class="btn-primary mt-5"><x-icon name="plus" class="h-5 w-5" />{{ __('Create your first project') }}</a>
                @endcan
                <p class="mt-3 text-sm text-muted">{{ __('Were you invited to a project? Open the invitation link from your email to join it.') }}</p>
            </div>
        @else
            <x-crawls.panel tone="warning" icon="exclamation" :title="__('Sample figures')" :subtitle="__('Your projects, website addresses, verification status and roles are real. The SEO figures, trends, alerts and activity on this page are sample data until the reporting backend is built: nothing was crawled, tracked or calculated. Items marked Sample are examples.')" />

            {{-- Loading --}}
            <div x-show="isLoading" x-cloak class="space-y-6" role="status" aria-live="polite" aria-label="{{ __('Loading the dashboard') }}">
                <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-5">@for ($i = 0; $i < 10; $i++)<div class="h-28 animate-pulse rounded-2xl border border-line bg-surface"></div>@endfor</div>
                <div class="grid gap-6 lg:grid-cols-3"><div class="h-72 animate-pulse rounded-2xl border border-line bg-surface lg:col-span-2"></div><div class="h-72 animate-pulse rounded-2xl border border-line bg-surface"></div></div>
                <span class="sr-only">{{ __('Loading…') }}</span>
            </div>

            {{-- Error --}}
            <x-crawls.panel tone="danger" icon="exclamation" x-show="isError" x-cloak :title="__('The dashboard could not be loaded')" :subtitle="__('Something went wrong while reading the workspace summary. Your data is safe. Try again in a moment.')">
                <button type="button" class="btn-primary" @click="retry()"><x-icon name="reset" class="h-5 w-5" />{{ __('Try again') }}</button>
            </x-crawls.panel>

            <div x-show="isData" x-cloak class="space-y-6">

                {{-- A. Summary cards --}}
                @php
                    $cards = [
                        ['label' => __('Projects'), 'value' => $fmt($projects->count()), 'sub' => __(':n verified', ['n' => $wd['meta']['verified']]), 'icon' => 'folder', 'tone' => 'info', 'real' => true, 'url' => route('projects.index')],
                        ['label' => __('Tracked keywords'), 'value' => $hasData ? $fmt($k['keywords']) : '–', 'sub' => $hasData ? __(':n in the top 10', ['n' => $fmt($k['top10'])]) : __('Verify a website first'), 'icon' => 'search', 'tone' => 'info', 'url' => route('keywords.overview')],
                        ['label' => __('Average position'), 'value' => $hasData ? number_format($k['position'], 1) : '–', 'sub' => $hasData ? ($k['position'] <= $k['position_prev'] ? '▲ ' : '▼ ').number_format(abs($k['position'] - $k['position_prev']), 1).' '.__('vs 4 weeks ago') : __('No data yet'), 'subtone' => $hasData ? ($k['position'] <= $k['position_prev'] ? 'success' : 'danger') : null, 'icon' => 'chart', 'tone' => 'success', 'url' => route('keywords.overview')],
                        ['label' => __('Competitors monitored'), 'value' => $hasData ? $fmt($k['competitors']) : '–', 'sub' => __('across all projects'), 'icon' => 'users', 'tone' => 'info', 'url' => route('competitors.overview')],
                        ['label' => __('SEO audits'), 'value' => $hasData ? $k['audits_ok'].'/'.$wd['meta']['verified'] : '–', 'sub' => $hasData ? __(':r running · :f failed', ['r' => $k['audits_running'], 'f' => $k['audits_failed']]) : __('No audit yet'), 'subtone' => $hasData && $k['audits_failed'] ? 'danger' : null, 'icon' => 'shield-check', 'tone' => 'success', 'url' => route('crawls.overview')],
                        ['label' => __('Pending recommendations'), 'value' => $hasData ? $fmt($k['recs']) : '–', 'sub' => __('waiting for review'), 'icon' => 'pencil', 'tone' => 'warning', 'url' => route('recommendations.overview')],
                        ['label' => __('Pending approvals'), 'value' => $hasData ? $fmt($k['approvals']) : '–', 'sub' => __('actions need a decision'), 'icon' => 'check-circle', 'tone' => 'warning', 'url' => route('actions.overview')],
                        ['label' => __('Completed actions'), 'value' => $hasData ? $fmt($k['done']) : '–', 'sub' => __('last 30 days'), 'icon' => 'check', 'tone' => 'success', 'url' => route('actions.overview')],
                        ['label' => __('Reports generated'), 'value' => $hasData ? $fmt($k['reports']) : '–', 'sub' => __('last 30 days'), 'icon' => 'document', 'tone' => 'info', 'url' => route('reports.overview')],
                        ['label' => __('Open alerts'), 'value' => $hasData ? $fmt($k['alerts']) : '–', 'sub' => $hasData ? __(':n critical issues', ['n' => $k['critical']]) : __('Nothing to report'), 'subtone' => $hasData && $k['critical'] ? 'danger' : null, 'icon' => 'bell', 'tone' => 'danger', 'url' => '#alerts'],
                    ];
                    $subClass = ['success' => 'text-success', 'danger' => 'text-danger', '' => 'text-muted'];
                @endphp
                <section aria-label="{{ __('Summary') }}">
                    <ul class="grid grid-cols-1 gap-4 min-[420px]:grid-cols-2 md:grid-cols-3 xl:grid-cols-5">
                        @foreach ($cards as $c)
                            <li>
                                <a href="{{ $c['url'] }}" class="card group flex h-full items-start justify-between gap-3 p-4 transition hover:border-action focus:outline-none focus-visible:ring-2 focus-visible:ring-action">
                                    <span class="min-w-0">
                                        <span class="block text-xs font-semibold uppercase tracking-wider text-muted">{{ $c['label'] }}</span>
                                        <span class="mt-1.5 block text-2xl font-bold tabular-nums text-ink">{{ $c['value'] }}</span>
                                        <span class="mt-1 block text-xs {{ $subClass[$c['subtone'] ?? ''] }}">{{ $c['sub'] }}</span>
                                        @unless ($c['real'] ?? false)<span class="mt-1.5 inline-block rounded-md bg-canvas px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-muted">{{ __('Sample') }}</span>@endunless
                                    </span>
                                    <span class="tint-icon flex h-10 w-10 shrink-0 items-center justify-center rounded-xl" style="--tone: var(--color-{{ $c['tone'] }})"><x-icon :name="$c['icon']" class="h-5 w-5" /></span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>

                {{-- B. SEO performance --}}
                @if ($hasData)
                    <div class="grid gap-6 lg:grid-cols-3">
                        <x-crawls.panel tone="info" icon="chart" class="lg:col-span-2" :title="__('Organic performance')" :subtitle="__('Sample: search traffic of all verified projects together, last 28 days.')">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div role="group" aria-label="{{ __('Chart metric') }}" class="flex flex-wrap gap-2">
                                    <button type="button" class="badge cursor-pointer" :class="metric === 'clicks' ? 'badge-info' : 'badge-neutral'" :aria-pressed="metric === 'clicks'" @click="metric = 'clicks'">{{ __('Clicks') }}</button>
                                    <button type="button" class="badge cursor-pointer" :class="metric === 'impressions' ? 'badge-info' : 'badge-neutral'" :aria-pressed="metric === 'impressions'" @click="metric = 'impressions'">{{ __('Impressions') }}</button>
                                </div>
                                <button type="button" class="link text-sm" @click="asTable = !asTable" :aria-pressed="asTable" x-text="asTable ? @js(__('Show the chart')) : @js(__('View as a table'))"></button>
                            </div>
                            <div class="mt-3" x-show="!asTable"><x-google.chart :label="__('Daily search traffic of all projects')" height="h-64" config="trendChart" /></div>
                            <div class="mt-3 max-h-64 overflow-auto rounded-xl border border-line" x-show="asTable" x-cloak>
                                <table class="min-w-full text-sm"><thead class="table-head"><tr><th scope="col" class="px-4 py-2">{{ __('Day') }}</th><th scope="col" class="px-4 py-2 text-right">{{ __('Clicks') }}</th><th scope="col" class="px-4 py-2 text-right">{{ __('Impressions') }}</th></tr></thead>
                                    <tbody>@foreach (array_reverse($wd['daily']) as $d)<tr class="table-row"><td class="px-4 py-2 text-ink">{{ $d['label'] }}</td><td class="px-4 py-2 text-right tabular-nums text-ink">{{ $fmt($d['clicks']) }}</td><td class="px-4 py-2 text-right tabular-nums text-ink">{{ $fmt($d['impressions']) }}</td></tr>@endforeach</tbody></table>
                            </div>
                        </x-crawls.panel>

                        <x-crawls.panel tone="success" icon="shield-check" :title="__('SEO health')" :subtitle="__('Sample: average score of the verified projects.')">
                            @php $hd = $k['health'] - $k['health_prev']; @endphp
                            <div class="flex items-end gap-3">
                                <span class="text-4xl font-bold tabular-nums text-ink">{{ $k['health'] }}</span><span class="pb-1 text-sm text-muted">/ 100</span>
                                <span class="pb-1 text-sm font-semibold {{ $hd >= 0 ? 'text-success' : 'text-danger' }}">{{ $hd >= 0 ? '▲ +' : '▼ ' }}{{ $hd }}</span>
                            </div>
                            <ul class="mt-4 space-y-3">
                                @foreach (collect($wd['projects'])->whereNotNull('sample')->sortBy('sample.health')->take(5) as $r)
                                    @php $hs = $r['sample']['health']; @endphp
                                    <li>
                                        <div class="flex items-center justify-between gap-2 text-sm"><a href="{{ $r['urls']['seo'] }}" class="min-w-0 truncate font-medium text-ink hover:text-action">{{ $r['name'] }}</a><span class="tabular-nums text-ink">{{ $hs }}</span></div>
                                        <div class="mt-1 h-2 overflow-hidden rounded-full bg-line" role="progressbar" aria-label="{{ $r['name'] }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $hs }}"><div class="h-full rounded-full {{ $hs >= 80 ? 'bg-success' : ($hs >= 65 ? 'bg-warning' : 'bg-danger') }}" style="width: {{ $hs }}%"></div></div>
                                    </li>
                                @endforeach
                            </ul>
                            <p class="mt-3 text-xs text-muted">{{ __('Lowest scores first.') }}</p>
                        </x-crawls.panel>
                    </div>

                    <x-crawls.panel tone="info" icon="search" :title="__('Keyword rankings')" :subtitle="__('Sample: how tracked keywords moved week by week, and the average position, over the last 12 weeks.')">
                        <div class="grid gap-6 lg:grid-cols-3">
                            <div class="lg:col-span-2">
                                <div role="group" aria-label="{{ __('Ranking view') }}" class="flex flex-wrap gap-2">
                                    <button type="button" class="badge cursor-pointer" :class="rankView === 'moves' ? 'badge-info' : 'badge-neutral'" :aria-pressed="rankView === 'moves'" @click="rankView = 'moves'">{{ __('Improved and declined') }}</button>
                                    <button type="button" class="badge cursor-pointer" :class="rankView === 'position' ? 'badge-info' : 'badge-neutral'" :aria-pressed="rankView === 'position'" @click="rankView = 'position'">{{ __('Average position') }}</button>
                                </div>
                                <div class="mt-3"><x-google.chart :label="__('Weekly keyword movement')" height="h-60" config="rankChart" /></div>
                            </div>
                            <dl class="grid grid-cols-2 content-start gap-3 lg:grid-cols-1">
                                <div class="rounded-xl border border-line bg-surface p-3"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Improved (4 weeks)') }}</dt><dd class="mt-1 text-xl font-bold tabular-nums text-success">▲ {{ $fmt($k['improved']) }}</dd></div>
                                <div class="rounded-xl border border-line bg-surface p-3"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Declined (4 weeks)') }}</dt><dd class="mt-1 text-xl font-bold tabular-nums text-danger">▼ {{ $fmt($k['declined']) }}</dd></div>
                                <div class="col-span-2 rounded-xl border border-line bg-surface p-3 lg:col-span-1"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('In the top 10') }}</dt><dd class="mt-1 text-xl font-bold tabular-nums text-ink">{{ $fmt($k['top10']) }} <span class="text-sm font-normal text-muted">{{ __('of :n', ['n' => $fmt($k['keywords'])]) }}</span></dd></div>
                            </dl>
                        </div>
                    </x-crawls.panel>
                @else
                    <x-crawls.panel tone="neutral" icon="chart" :title="__('SEO performance is not available yet')" :subtitle="__('Rankings, traffic and health scores appear once at least one of your websites is verified and crawled.')">
                        <a href="{{ $unverified->isNotEmpty() ? $unverified->first()['show'] : route('projects.index') }}" class="btn-primary">{{ __('Verify a website') }}</a>
                    </x-crawls.panel>
                @endif

                {{-- C. Projects overview (real data) --}}
                <section class="card overflow-hidden" aria-labelledby="projects-h">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line p-4 sm:p-5">
                        <div><h2 id="projects-h" class="text-base font-semibold text-ink">{{ __('Your projects') }}</h2><p class="mt-0.5 text-xs text-muted">{{ __('Names, addresses, verification and roles are real. Health and keyword counts are sample.') }}</p></div>
                        <a href="{{ route('projects.index') }}" class="link text-sm">{{ __('View all projects') }} →</a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full whitespace-nowrap text-sm">
                            <thead class="table-head"><tr>
                                <th scope="col" class="px-5 py-3">{{ __('Project') }}</th><th scope="col" class="px-5 py-3">{{ __('Website') }}</th><th scope="col" class="px-5 py-3">{{ __('Verified') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('Your role') }}</th><th scope="col" class="px-5 py-3 text-right">{{ __('Health') }}</th><th scope="col" class="px-5 py-3 text-right">{{ __('Keywords') }}</th><th scope="col" class="px-5 py-3 text-right">{{ __('Actions') }}</th>
                            </tr></thead>
                            <tbody>
                                @foreach (array_slice($wd['projects'], 0, 6) as $r)
                                    <tr class="table-row transition hover:bg-canvas">
                                        <td class="px-5 py-3"><a href="{{ $r['show'] }}" class="flex items-center gap-3 font-semibold text-ink hover:text-action"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-canvas text-action"><x-icon name="globe" class="h-5 w-5" /></span><span class="max-w-[14rem] truncate">{{ $r['name'] }}</span></a></td>
                                        <td class="px-5 py-3 text-ink"><span class="inline-block max-w-[16rem] truncate align-bottom">{{ $r['domain'] }}</span></td>
                                        <td class="px-5 py-3">@if ($r['verified'])<x-badge color="success"><x-icon name="check-circle" class="h-4 w-4" />{{ __('Yes') }}</x-badge>@else<x-badge color="neutral"><x-icon name="minus-circle" class="h-4 w-4" />{{ __('Not yet') }}</x-badge>@endif</td>
                                        <td class="px-5 py-3">@if ($r['role'])<x-role-badge :role="$r['role']" />@endif</td>
                                        <td class="px-5 py-3 text-right tabular-nums text-ink">{{ $r['sample'] ? $r['sample']['health'] : '–' }}</td>
                                        <td class="px-5 py-3 text-right tabular-nums text-ink">{{ $r['sample'] ? $fmt($r['sample']['keywords']) : '–' }}</td>
                                        <td class="px-5 py-3 text-right">
                                            <x-crawls.kebab :label="__('Actions for :name', ['name' => $r['name']])">
                                                <x-crawls.menu-item icon="folder" :href="$r['show']">{{ __('Open project') }}</x-crawls.menu-item>
                                                @if ($r['verified'])<x-crawls.menu-item icon="home" :href="$r['urls']['seo']">{{ __('SEO Dashboard') }}</x-crawls.menu-item>@endif
                                            </x-crawls.kebab>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if (count($wd['projects']) > 6)<p class="border-t border-line px-5 py-3 text-xs text-muted">{{ __('Showing 6 of :n projects.', ['n' => count($wd['projects'])]) }}</p>@endif
                </section>

                {{-- E + F. Tasks and approvals, alerts --}}
                <div class="grid gap-6 lg:grid-cols-2">
                    <x-crawls.panel tone="warning" icon="check-circle" :title="__('Needs your attention')" :subtitle="__('Approvals, recommendations and website verification across your projects.')">
                        @php
                            $verifyTasks = $unverified->filter(fn ($r) => $r['role'] && $r['role']->atLeast(Role::Owner))->map(fn ($r) => ['kind' => 'verify', 'tone' => 'warning', 'project' => $r['name'], 'text' => __('Website not verified yet'), 'url' => $r['show'], 'cta' => __('Verify'), 'real' => true]);
                            $tasks = collect($verifyTasks)->concat($wd['tasks'])->take(8);
                            $toneClass = ['warning' => 'badge-warning', 'info' => 'badge-info', 'danger' => 'badge-danger'];
                        @endphp
                        @if ($tasks->isEmpty())
                            <p class="rounded-xl border border-dashed border-line p-5 text-center text-muted">{{ __('Nothing needs your attention right now.') }}</p>
                        @else
                            <ul class="divide-y divide-line">
                                @foreach ($tasks as $t)
                                    <li class="flex items-center justify-between gap-3 py-3">
                                        <div class="min-w-0"><p class="truncate font-medium text-ink">{{ $t['text'] }}@unless ($t['real'] ?? false) <span class="text-xs font-normal text-muted">· {{ __('Sample') }}</span>@endunless</p><p class="truncate text-xs text-muted">{{ $t['project'] }}</p></div>
                                        <div class="flex shrink-0 items-center gap-2"><span class="badge {{ $toneClass[$t['tone']] }} hidden sm:inline-flex">{{ __(ucfirst($t['kind'])) }}</span>
                                            <x-crawls.kebab :label="__('Actions for :name', ['name' => $t['text']])"><x-crawls.menu-item icon="arrow-right" :href="$t['url']">{{ $t['cta'] }}</x-crawls.menu-item></x-crawls.kebab></div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </x-crawls.panel>

                    <x-crawls.panel tone="danger" icon="bell" id="alerts" :title="__('Alerts')" :subtitle="__('Sample: important SEO issues and ranking changes.')">
                        @if (empty($wd['alerts']))
                            <p class="rounded-xl border border-dashed border-line p-5 text-center text-muted">{{ $hasData ? __('No alerts. Everything looks fine.') : __('Alerts appear once a website is verified.') }}</p>
                        @else
                            <ul class="space-y-3">
                                @foreach (array_slice($wd['alerts'], 0, 5) as $a)
                                    <li class="flex items-start gap-3 rounded-xl border border-line p-3">
                                        <span class="tint-icon mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg" style="--tone: var(--color-{{ $a['tone'] }})"><x-icon name="exclamation" class="h-4 w-4" /></span>
                                        <div class="min-w-0 flex-1"><p class="font-medium text-ink">{{ $a['title'] }}</p><p class="text-xs text-muted">{{ $a['project'] }} · {{ $a['text'] }}</p><p class="mt-0.5 text-xs text-muted">{{ $ago($a['at']) }}</p></div>
                                        <x-crawls.kebab :label="__('Actions for :name', ['name' => $a['title']])"><x-crawls.menu-item icon="arrow-right" :href="$a['url']">{{ __('Open') }}</x-crawls.menu-item></x-crawls.kebab>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </x-crawls.panel>
                </div>

                {{-- D + G. Activity, quick actions, reports --}}
                <div class="grid gap-6 xl:grid-cols-12">
                    <x-crawls.panel tone="info" icon="reset" class="xl:col-span-5" :title="__('Recent activity')" :subtitle="__('Sample: what happened lately across your projects.')">
                        @php
                            $icons = ['audit' => 'shield-check', 'keyword' => 'search', 'competitor' => 'users', 'ai' => 'pencil', 'approval' => 'check-circle', 'done' => 'check', 'report' => 'document', 'verify' => 'globe'];
                        @endphp
                        @if (empty($wd['activity']))
                            <p class="rounded-xl border border-dashed border-line p-5 text-center text-muted">{{ __('Activity appears once a website is verified.') }}</p>
                        @else
                            <ol class="relative space-y-4 border-l border-line pl-6">
                                @foreach ($wd['activity'] as $a)
                                    <li class="relative">
                                        <span class="absolute -left-[2.15rem] flex h-7 w-7 items-center justify-center rounded-full border border-line bg-surface text-action"><x-icon :name="$icons[$a['type']]" class="h-4 w-4" /></span>
                                        <p class="text-ink">{{ $a['text'] }}</p>
                                        <p class="text-xs text-muted">{{ $a['project'] }} · {{ $ago($a['at']) }}@if ($a['url']) · <a href="{{ $a['url'] }}" class="link">{{ __('Open') }}</a>@endif</p>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </x-crawls.panel>

                    <div class="space-y-6 xl:col-span-7">
                        <x-crawls.panel tone="success" icon="arrow-right" :title="__('Quick actions')" :subtitle="__('They open the right project for you, or ask you to pick one.')">
                            @php
                                $quick = [
                                    ['Run an SEO audit', 'shield-check', route('crawls.overview')], ['View keywords', 'search', route('keywords.overview')],
                                    ['Review recommendations', 'pencil', route('recommendations.overview')], ['Action Center', 'check-circle', route('actions.overview')],
                                    ['Competitors', 'users', route('competitors.overview')], ['Reports', 'document', route('reports.overview')],
                                    ['Google data', 'chart', route('google.overview')], ['SEO Dashboard', 'home', route('seo-dashboard.overview')],
                                ];
                            @endphp
                            <ul class="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2">
                                @can('create', \App\Models\Project::class)
                                    <li class="col-span-full"><a href="{{ route('projects.create') }}" class="btn-primary w-full"><x-icon name="plus" class="h-5 w-5" />{{ __('Add a project') }}</a></li>
                                @endcan
                                @foreach ($quick as [$label, $icon, $url])
                                    <li><a href="{{ $url }}" class="flex h-full min-h-[3.5rem] items-center gap-3 rounded-xl border border-line bg-surface px-3 py-2.5 text-sm font-medium text-ink transition hover:border-action hover:text-action focus:outline-none focus-visible:ring-2 focus-visible:ring-action"><span class="tint-icon flex h-8 w-8 shrink-0 items-center justify-center rounded-lg" style="--tone: var(--color-action)"><x-icon :name="$icon" class="h-4 w-4" /></span><span class="min-w-0 flex-1 break-words leading-tight">{{ __($label) }}</span></a></li>
                                @endforeach
                            </ul>
                        </x-crawls.panel>

                        <x-crawls.panel tone="neutral" icon="document" :title="__('Recent reports')" :subtitle="__('Sample.')">
                            @if (empty($wd['reports']))
                                <p class="text-muted">{{ __('No reports yet.') }}</p>
                            @else
                                <ul class="divide-y divide-line">@foreach ($wd['reports'] as $rp)<li class="flex items-center gap-3 py-3"><span class="tint-icon flex h-9 w-9 shrink-0 items-center justify-center rounded-lg" style="--tone: var(--color-info)"><x-icon name="document" class="h-4 w-4" /></span><div class="min-w-0 flex-1"><p class="truncate font-medium text-ink">{{ $rp['title'] }}</p><p class="truncate text-xs text-muted">{{ $rp['project'] }} · {{ $ago($rp['at']) }}</p></div><x-crawls.kebab :label="__('Actions for :name', ['name' => $rp['title']])"><x-crawls.menu-item icon="document" :href="$rp['url']">{{ __('Open') }}</x-crawls.menu-item></x-crawls.kebab></li>@endforeach</ul>
                            @endif
                        </x-crawls.panel>
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
