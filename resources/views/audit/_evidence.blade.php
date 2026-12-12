{{-- Evidence of one issue. Every value comes from the crawled site and is escaped. --}}
@php($e = (array) $issue->evidence)
<dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
    @if (isset($e['current']) && is_scalar($e['current']))<div><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Found') }}</dt><dd class="break-all text-ink">{{ $e['current'] }}</dd></div>@endif
    @if (isset($e['expected']) && is_scalar($e['expected']))<div><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Expected') }}</dt><dd class="break-all text-ink">{{ $e['expected'] }}</dd></div>@endif
    @if (! empty($e['details']))<div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Details') }}</dt><dd class="break-words text-ink">{{ $e['details'] }}</dd></div>@endif
    @if (! empty($e['path']))
        <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Redirect path') }}</dt>
            <dd><ol class="list-decimal space-y-1 ps-5 text-ink">@foreach ($e['path'] as $hop)<li><x-badge color="info">{{ $hop['status'] ?? '?' }}</x-badge> <span class="break-all">{{ $hop['url'] ?? '' }}</span></li>@endforeach</ol></dd></div>
    @endif
    @if (! empty($e['linking_pages']))
        <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Linking pages (:n)', ['n' => $e['linking_count'] ?? count($e['linking_pages'])]) }}</dt>
            <dd><ul class="space-y-1 text-ink">@foreach ($e['linking_pages'] as $l)<li class="break-all">{{ $l['url'] ?? '' }}@if (! empty($l['anchor']))<span class="text-muted"> · {{ __('anchor') }}: {{ $l['anchor'] }}</span>@endif</li>@endforeach</ul></dd></div>
    @endif
    @if (! empty($e['partners']))
        <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Same on these pages (:n)', ['n' => $e['partner_count'] ?? count($e['partners'])]) }}</dt>
            <dd><ul class="space-y-1 text-ink">@foreach ($e['partners'] as $i => $u)<li class="break-all">{{ $u }}@if (isset($e['similar_pages'][$i]['similarity']))<span class="text-muted"> · {{ $e['similar_pages'][$i]['similarity'] }}% {{ __('similar') }}</span>@endif</li>@endforeach</ul></dd></div>
    @endif
    @if (! empty($e['images']))
        <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Images without alt text') }}</dt>
            <dd><ul class="space-y-1 text-ink">@foreach ($e['images'] as $src)<li class="break-all">{{ $src }}</li>@endforeach</ul></dd></div>
    @endif
    @if (! empty($e['headings']))
        <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('H1 headings') }}</dt>
            <dd><ul class="list-disc space-y-1 ps-5 text-ink">@foreach ($e['headings'] as $h)<li class="break-words">{{ $h }}</li>@endforeach</ul></dd></div>
    @endif
</dl>
