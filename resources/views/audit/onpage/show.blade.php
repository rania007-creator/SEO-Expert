<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-4">
            <x-crawls.back-link :href="$backUrl" />
            <div class="min-w-0 flex-1"><x-page-header :title="__('Page SEO Checklist')" :subtitle="__('Crawl #:id', ['id' => $crawl->id]).' · '.$project->domain" icon="document" /></div>
        </div>
    </x-slot>

    @php
        $tone = \App\Models\CrawlScore::tone($score);
        $statusTone = ['pass' => 'success', 'warn' => 'warning', 'fail' => 'danger', 'na' => 'neutral'];
        $statusLabel = ['pass' => __('Pass'), 'warn' => __('Warning'), 'fail' => __('Fail'), 'na' => __('Not applicable')];
        $median = $site->medianWords;
        $thin = (int) $site->threshold('thin_words');
        $words = (int) $page->word_count;
        $scale = max(1, $words, $median, $thin);
        $bars = [[__('This page'), $words, 'bg-action'], [__('Site median'), $median, 'bg-info'], [__('Thin content limit'), $thin, 'bg-warning']];
    @endphp

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <div class="grid gap-6 lg:grid-cols-3">
            <x-crawls.panel :tone="$tone" icon="document" :title="__('Page')" :subtitle="__('The address that was analysed and how it scores.')" class="lg:col-span-2">
                <div class="flex flex-wrap items-center gap-x-6 gap-y-4">
                    <x-audit.gauge :score="$score" :label="__('Page SEO score')" size="h-32 w-32" />
                    <dl class="min-w-[14rem] flex-1 space-y-3">
                        <div><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('URL') }}</dt><dd class="mt-1 break-all font-medium text-ink">{{ $page->url }}</dd></div>
                        <div><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Title') }}</dt><dd class="mt-1 break-words text-ink">{{ $page->title !== null && trim($page->title) !== '' ? \Illuminate\Support\Str::limit($page->title, 200) : '—' }}</dd></div>
                        <p class="text-xs text-muted">{{ __(':p of :n checks passed.', ['p' => $passed, 'n' => $applicable]) }}<x-term :text="__('The score is the weighted share of the checks that apply to this page. A pass counts fully, a warning counts half, a fail counts nothing.')" /></p>
                        <a class="link inline-block text-sm" href="{{ route('crawls.pages.show', [$project, $crawl, $page, 'back' => \App\Support\BackLink::current()]) }}">{{ __('Technical details of this page') }}</a>
                    </dl>
                </div>
            </x-crawls.panel>

            <x-crawls.panel tone="info" icon="pencil" :title="__('Target Keyword')" :subtitle="__('The search term this page should rank for.')">
                <p class="mb-3 text-ink">
                    @if ($keyword)
                        <x-badge color="info">{{ $keyword }}</x-badge>
                        <span class="ms-1 text-xs text-muted">{{ $keywordIsOwn ? __('Set for this page') : __('From the project keywords: it is part of the page address') }}</span>
                    @else
                        <span class="text-muted">{{ __('No keyword yet. The keyword checks are skipped until you set one.') }}</span>
                    @endif
                </p>
                @if ($canEdit)
                    <form method="POST" action="{{ route('onpage.keyword', [$project, $crawl, $page] + $origin) }}" class="space-y-2">
                        @csrf @method('PATCH')
                        <label for="keyword" class="sr-only">{{ __('Target keyword') }}</label>
                        <input id="keyword" name="keyword" type="text" maxlength="120" value="{{ old('keyword', $page->target_keyword) }}" class="input w-full" placeholder="{{ __('For example: web design agency') }}" aria-describedby="keyword-error">
                        <p id="keyword-error" class="min-h-5 text-sm font-medium text-danger" role="alert">{{ $errors->first('keyword') }}</p>
                        <div class="flex flex-wrap items-center gap-2"><x-primary-button>{{ __('Save keyword') }}</x-primary-button><span class="text-xs text-muted">{{ __('Leave empty to remove it.') }}</span></div>
                    </form>
                @else
                    <p class="text-xs text-muted">{{ __('Only owners, SEO managers and editors can change the keyword.') }}</p>
                @endif
            </x-crawls.panel>
        </div>

        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-info-card :label="__('Words')" icon="document" tone="info" :hint="__('Site median: :n', ['n' => number_format($median)])">{{ number_format($words) }}</x-info-card>
            <x-info-card :label="__('Reading Ease')" icon="eye" :tone="$page->readability === null ? 'neutral' : ($page->readability >= $site->threshold('min_readability') ? 'success' : 'warning')" :hint="$page->readability === null ? __('English pages with enough text only') : __('Flesch score: higher is easier')">{{ $page->readability ?? __('n/a') }}</x-info-card>
            <x-info-card :label="__('Search Intent')" icon="search" tone="info" :hint="$keyword ? __('Of the target keyword') : __('Of the page title')">{{ $intent?->label() ?? __('Not clear') }}</x-info-card>
            <x-info-card :label="__('Internal Links')" icon="link" tone="success" :hint="__(':n out to other pages', ['n' => $page->outbound_internal])">{{ $inbound }} <span class="text-sm font-medium text-muted">{{ __('in') }}</span></x-info-card>
        </dl>

        <div class="card overflow-hidden">
            <x-crawls.section-head :title="__('SEO Checklist')" :subtitle="__('Every check with what was found, what is expected and why it matters.')" />
            <div class="table-scroll mt-4 border-t border-line">
                <table class="w-full min-w-[56rem] text-sm">
                    <thead class="table-head"><tr>
                        <th scope="col" class="px-5 py-3.5 text-left">{{ __('Check') }}</th>
                        <th scope="col" class="px-5 py-3.5 text-left">{{ __('Result') }}</th>
                        <th scope="col" class="px-5 py-3.5 text-left">{{ __('Found') }}</th>
                        <th scope="col" class="px-5 py-3.5 text-left">{{ __('Expected') }}</th>
                        <th scope="col" class="px-5 py-3.5 text-left">{{ __('Why it matters') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($checks as $check)
                            <tr class="table-row align-top">
                                <th scope="row" class="whitespace-nowrap px-5 py-3 text-left font-medium text-ink">{{ $check['label'] }}</th>
                                <td class="px-5 py-3"><x-badge :color="$statusTone[$check['status']]">{{ $statusLabel[$check['status']] }}</x-badge></td>
                                <td class="break-words px-5 py-3 text-ink">{{ $check['value'] }}</td>
                                <td class="break-words px-5 py-3 text-muted">{{ $check['expected'] }}</td>
                                <td class="px-5 py-3 text-muted">{{ $check['explanation'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <x-crawls.panel tone="info" icon="chart" :title="__('Content Depth')" :subtitle="__('Word count of this page compared with the site.')">
                <div class="space-y-3">
                    @foreach ($bars as [$label, $value, $color])
                        <div>
                            <div class="mb-1 flex justify-between text-xs"><span class="text-muted">{{ $label }}</span><span class="tabular-nums text-ink">{{ number_format($value) }}</span></div>
                            <div class="h-3 w-full rounded-full bg-line" role="img" aria-label="{{ $label }}: {{ $value }}"><div class="h-3 rounded-full {{ $color }}" style="width: {{ max(1, round(100 * $value / $scale)) }}%"></div></div>
                        </div>
                    @endforeach
                </div>
            </x-crawls.panel>

            <x-crawls.panel tone="info" icon="menu" :title="__('Headings outline')" :subtitle="__('The structure of headings on the page.')">
                @if ($page->headings)
                    <ul class="max-h-72 space-y-1.5 overflow-y-auto">
                        @foreach ($page->headings as $h)
                            <li style="padding-left: {{ (max(1, min(6, $h['level'])) - 1) * 1.25 }}rem" class="break-words text-ink"><span class="me-2 rounded bg-canvas px-1.5 py-0.5 text-xs font-semibold text-muted">H{{ $h['level'] }}</span>{{ $h['text'] !== '' ? \Illuminate\Support\Str::limit($h['text'], 150) : __('(empty heading)') }}</li>
                        @endforeach
                    </ul>
                @else
                    <p class="text-muted">{{ __('This page has no headings.') }}</p>
                @endif
            </x-crawls.panel>
        </div>

        @php
$partnerGroups = [
            [__('Identical text'), __('Pages with exactly the same text.'), $sameContent->map(fn ($p) => ['id' => $p->id, 'url' => $p->url, 'note' => null])->all()],
            [__('Near-duplicate text'), __('Pages with almost the same text.'), collect($nearDuplicates)->map(fn ($n) => ['id' => null, 'url' => $n['url'] ?? '', 'note' => ($n['similarity'] ?? 0).'% '.__('similar')])->all()],
            [__('Same title'), __('Pages with the same title.'), $sameTitle->map(fn ($p) => ['id' => $p->id, 'url' => $p->url, 'note' => null])->all()],
            [__('Same description'), __('Pages with the same meta description.'), $sameMeta->map(fn ($p) => ['id' => $p->id, 'url' => $p->url, 'note' => null])->all()],
        ];
        @endphp
        <div class="card overflow-hidden">
            <x-crawls.section-head :title="__('Duplicate and Similar Pages')" :subtitle="__('Pages that compete with this one.')" />
            <div class="mt-4 grid gap-px border-t border-line bg-line sm:grid-cols-2">
                @foreach ($partnerGroups as [$label, $hint, $items])
                    <div class="bg-surface p-5">
                        <h3 class="text-sm font-semibold text-ink">{{ $label }} <span class="font-normal text-muted">({{ count($items) }})</span></h3>
                        <p class="text-xs text-muted">{{ $hint }}</p>
                        <ul class="mt-2 space-y-1 text-sm">
                            @forelse ($items as $item)
                                <li class="break-all">@if ($item['id'])<a class="link" href="{{ route('onpage.show', [$project, $crawl, $item['id'], 'back' => \App\Support\BackLink::current()]) }}">{{ $item['url'] }}</a>@else<span class="text-ink">{{ $item['url'] }}</span>@endif @if ($item['note'])<span class="text-muted">· {{ $item['note'] }}</span>@endif</li>
                            @empty
                                <li class="text-muted">{{ __('None') }}</li>
                            @endforelse
                        </ul>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card overflow-hidden">
            <x-crawls.section-head :title="__('Issues').' ('.$issues->count().')'" :subtitle="__('On-page and content problems the audit found on this page, with a suggested fix.')" />
            <ul class="mt-4 divide-y divide-line border-t border-line text-sm">
                @forelse ($issues as $issue)
                    @php($rule = $registry->has($issue->rule_code) ? $registry->get($issue->rule_code) : null)
                    <li class="space-y-2 px-5 py-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-badge :color="$issue->severity->color()">{{ $issue->severity->label() }}</x-badge>
                            <x-badge :color="$issue->status->color()">{{ $issue->status->label() }}</x-badge>
                            <a class="link font-medium" href="{{ route('audit.rule', [$project, $issue->rule_code, 'crawl' => $crawl->id, 'back' => \App\Support\BackLink::current()]) }}">{{ $rule?->title() ?? $issue->rule_code }}</a>
                        </div>
                        @include('audit._evidence', ['issue' => $issue])
                        @if ($rule)<p class="rounded-xl border border-line bg-canvas p-3 text-muted"><span class="font-semibold text-ink">{{ __('Suggested fix') }}:</span> {{ $rule->fallback()['template'] }}</p>@endif
                    </li>
                @empty
                    <li class="px-5 py-6 text-center text-muted">{{ __('No on-page or content issues were found on this page.') }}</li>
                @endforelse
            </ul>
        </div>

        <div class="card overflow-hidden">
            <x-crawls.tone-head tone="neutral" icon="document" :title="__('Images').' ('.$imagesTotal.')'" :subtitle="__('Alt text status of every image. Decorative images may have an empty alt text.')" />
            <div class="table-scroll">
                <table class="w-full min-w-[40rem] text-sm">
                    <thead class="table-head"><tr><th scope="col" class="px-5 py-3.5 text-left">{{ __('Image') }}</th><th scope="col" class="px-5 py-3.5 text-left">{{ __('Alt text') }}</th><th scope="col" class="px-5 py-3.5 text-left">{{ __('Status') }}</th><th scope="col" class="whitespace-nowrap px-5 py-3.5 text-left">{{ __('Size') }}</th></tr></thead>
                    <tbody>
                        @forelse ($imageRows as $img)
                            <tr class="table-row align-top">
                                <td class="break-all px-5 py-3 text-ink">{{ $img->src }}</td>
                                <td class="break-words px-5 py-3 text-ink">{{ $img->alt !== null && $img->alt !== '' ? \Illuminate\Support\Str::limit($img->alt, 150) : '—' }}</td>
                                <td class="px-5 py-3">@if ($img->has_alt)<x-badge color="success">{{ __('Has alt text') }}</x-badge>@elseif ($img->alt === null)<x-badge color="danger">{{ __('Missing') }}</x-badge>@else<x-badge color="neutral">{{ __('Decorative') }}</x-badge>@endif</td>
                                <td class="whitespace-nowrap px-5 py-3 text-muted">{{ $img->width && $img->height ? $img->width.'×'.$img->height : __('No size') }}</td>
                            </tr>
                        @empty
                            <tr class="table-row"><td colspan="4" class="px-5 py-6 text-center text-muted">{{ __('No images on this page.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
