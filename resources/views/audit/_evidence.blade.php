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
</dl>
