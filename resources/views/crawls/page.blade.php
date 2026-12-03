<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Page details')" :subtitle="$page->url" icon="globe">
            <a class="btn-secondary" href="{{ route('crawls.show', [$project, $crawl]) }}"><x-icon name="arrow-left" class="h-5 w-5" />{{ __('Back to crawl') }}</a>
        </x-page-header>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        @php
            $facts = [
                __('Status') => $page->blocked_by_robots ? __('Not requested (blocked by robots.txt)') : ($page->status_code ?? str_replace('_', ' ', (string) $page->fetch_error)),
                __('Content type') => $page->content_type ?? '—',
                __('Depth') => $page->depth,
                __('Response time') => $page->response_time_ms !== null ? $page->response_time_ms.' ms' : '—',
                __('Size') => $page->size_bytes !== null ? number_format($page->size_bytes).' bytes' : '—',
                __('Words') => $page->word_count,
                __('Indexable') => $page->is_indexable ? __('Yes') : __('No'),
                __('Meta robots') => $page->robots_meta ?? '—',
                __('X-Robots-Tag') => $page->x_robots_tag ?? '—',
                __('Canonical') => $page->canonical_url ?? '—',
                __('Language') => $page->lang ?? '—',
                __('Viewport tag') => $page->has_viewport ? __('Yes') : __('No'),
                __('Open Graph tags') => $page->has_open_graph ? __('Yes') : __('No'),
                __('In sitemap') => $page->in_sitemap ? __('Yes') : __('No'),
                __('Orphan page') => $page->is_orphan ? __('Yes') : __('No'),
                __('Structured data') => $page->schema_types ? implode(', ', $page->schema_types) : '—',
                __('Scripts / stylesheets / images') => $page->scripts_count.' / '.$page->stylesheets_count.' / '.$page->images_count,
                __('Insecure (mixed content) resources') => $page->mixed_content_count,
                __('Meta refresh target') => $page->meta_refresh_url ?? '—',
            ];
        @endphp
        <div class="card p-6">
            <dl class="grid gap-x-8 gap-y-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div class="sm:col-span-2 lg:col-span-3"><dt class="text-muted">{{ __('Title') }}</dt><dd class="font-semibold text-ink">{{ $page->title ?? '—' }}</dd></div>
                <div class="sm:col-span-2 lg:col-span-3"><dt class="text-muted">{{ __('Meta description') }}</dt><dd class="text-ink">{{ $page->meta_description ?? '—' }}</dd></div>
                @foreach ($facts as $label => $value)
                    <div class="min-w-0"><dt class="text-muted">{{ $label }}</dt><dd class="break-words text-ink">{{ $value }}</dd></div>
                @endforeach
            </dl>
        </div>

        @if ($page->redirect_path)
            <div class="card space-y-2 p-6 text-sm">
                <h2 class="text-lg font-bold text-ink">{{ __('Redirect path') }}</h2>
                <ol class="list-decimal space-y-1 ps-5 text-ink">
                    @foreach ($page->redirect_path as $hop)<li><x-badge color="info">{{ $hop['status'] }}</x-badge> <span class="break-all">{{ $hop['url'] }}</span></li>@endforeach
                    <li><span class="text-muted">{{ __('Ends at') }}</span> <span class="break-all">{{ $page->final_url }}</span></li>
                </ol>
            </div>
        @endif

        @if ($page->headings)
            <div class="card space-y-2 p-6 text-sm">
                <h2 class="text-lg font-bold text-ink">{{ __('Headings outline') }}</h2>
                <ul class="space-y-1">
                    @foreach ($page->headings as $h)
                        <li style="padding-left: {{ ($h['level'] - 1) * 1.25 }}rem" class="text-ink"><span class="me-2 rounded bg-canvas px-1.5 py-0.5 text-xs font-semibold text-muted">H{{ $h['level'] }}</span>{{ $h['text'] !== '' ? $h['text'] : __('(empty heading)') }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-2">
            <div class="card overflow-hidden">
                <div class="border-b border-line px-5 py-4"><h2 class="text-lg font-bold text-ink">{{ __('Pages linking here') }} ({{ $inbound->total() }})</h2></div>
                <ul class="divide-y divide-line text-sm">
                    @forelse ($inbound as $l)
                        <li class="px-5 py-3"><a class="link break-all" href="{{ route('crawls.pages.show', [$project, $crawl, $l->page_id]) }}">{{ $l->url }}</a>
                            <div class="text-xs text-muted">{{ __('Anchor') }}: {{ $l->anchor_text ?? '—' }}@if ($l->is_nofollow) · nofollow @endif</div></li>
                    @empty
                        <li class="px-5 py-6 text-center text-muted">{{ __('No internal links point to this page.') }}</li>
                    @endforelse
                </ul>
                <div class="px-5 py-3">{{ $inbound->links() }}</div>
            </div>
            <div class="card overflow-hidden">
                <div class="border-b border-line px-5 py-4"><h2 class="text-lg font-bold text-ink">{{ __('Links on this page') }} ({{ $outbound->total() }})</h2></div>
                <ul class="divide-y divide-line text-sm">
                    @forelse ($outbound as $l)
                        <li class="px-5 py-3"><span class="break-all text-ink">{{ $l->to_url }}</span>
                            <div class="text-xs text-muted">{{ $l->is_internal ? __('Internal') : __('External') }}
                                @if ($l->toPage) · {{ $l->toPage->blocked_by_robots ? __('blocked') : $l->toPage->status_code }} @endif
                                · {{ __('Anchor') }}: {{ $l->anchor_text ?? '—' }}@if ($l->is_nofollow) · nofollow @endif</div></li>
                    @empty
                        <li class="px-5 py-6 text-center text-muted">{{ __('This page has no links.') }}</li>
                    @endforelse
                </ul>
                <div class="px-5 py-3">{{ $outbound->links() }}</div>
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="border-b border-line px-5 py-4"><h2 class="text-lg font-bold text-ink">{{ __('Images') }} ({{ $imagesTotal }})</h2></div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="table-head"><tr><th scope="col" class="px-5 py-3">{{ __('Image') }}</th><th scope="col" class="px-5 py-3">{{ __('Alt text') }}</th><th scope="col" class="px-5 py-3">{{ __('Size') }}</th></tr></thead>
                    <tbody>
                        @forelse ($images as $img)
                            <tr class="table-row"><td class="max-w-md break-all px-5 py-3 text-ink">{{ $img->src }}</td>
                                <td class="px-5 py-3">@if ($img->has_alt)<span class="text-ink">{{ $img->alt }}</span>@else<x-badge color="warning">{{ $img->alt === null ? __('Missing') : __('Empty') }}</x-badge>@endif</td>
                                <td class="px-5 py-3 text-muted">{{ $img->width && $img->height ? $img->width.'×'.$img->height : '—' }}</td></tr>
                        @empty
                            <tr class="table-row"><td colspan="3" class="px-5 py-6 text-center text-muted">{{ __('No images on this page.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
