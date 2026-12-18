{{-- Readable rendering of stored structured data (audit before/after/details): labels instead of JSON, nothing dropped. --}}
@php
    $label = fn ($k) => is_int($k) ? '#'.($k + 1) : preg_replace('/\bId\b/', 'ID', \Illuminate\Support\Str::headline((string) $k));
    $isList = array_is_list($data);
    $scalarList = $isList && collect($data)->every(fn ($v) => ! is_array($v));
@endphp
@if ($data === [] || $data === null)
    <span class="text-muted">—</span>
@elseif ($scalarList)
    <span class="text-ink">{{ collect($data)->map(fn ($v) => is_bool($v) ? ($v ? __('Yes') : __('No')) : ($v ?? '—'))->implode(', ') }}</span>
@else
    <dl class="divide-y divide-line">
        @foreach ($data as $k => $v)
            <div class="grid gap-1 py-2 sm:grid-cols-[11rem_1fr] sm:gap-4">
                <dt class="text-xs font-semibold uppercase tracking-wide text-muted">{{ $label($k) }}</dt>
                <dd class="min-w-0 break-words text-ink">
                    @if (is_array($v))@include('admin.partials.readable', ['data' => $v])
                    @elseif (is_bool($v)){{ $v ? __('Yes') : __('No') }}
                    @elseif ($v === null || $v === ''){{ '—' }}
                    @else{{ $v }}@endif
                </dd>
            </div>
        @endforeach
    </dl>
@endif
