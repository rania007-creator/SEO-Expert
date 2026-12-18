<x-admin-layout :back="$back">
    <x-slot name="header"><x-page-header :title="\Illuminate\Support\Str::headline(str_replace('.', ' ', $log->event))" :subtitle="$log->created_at->format('d-M-Y, g:i a')" icon="document" /></x-slot>
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <x-crawls.panel tone="info" icon="document" :title="__('Entry #:id', ['id' => $log->id])" :subtitle="__('Entries are append-only. Event code: :e', ['e' => $log->event])">
            <dl class="grid gap-3 text-ink sm:grid-cols-2">
                <div><dt class="text-xs uppercase text-muted">{{ __('User') }}</dt><dd>{{ $actor?->name ?? ($log->user_id ?? '—') }} {{ $actor?->email }}</dd></div>
                <div><dt class="text-xs uppercase text-muted">{{ __('Project') }}</dt><dd>{{ $log->meta['project_name'] ?? $log->project_id ?? '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-muted">{{ __('Subject') }}</dt><dd>{{ $log->subject_type ? \Illuminate\Support\Str::headline(class_basename($log->subject_type)).' #'.$log->subject_id : '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-muted">{{ __('IP address') }}</dt><dd>{{ $log->ip ?? '—' }}</dd></div>
            </dl>
        </x-crawls.panel>
        <div class="grid gap-4 md:grid-cols-2">
            <x-crawls.panel tone="danger" icon="minus-circle" :title="__('Before')">@include('admin.partials.readable', ['data' => $log->old_values ?: []])</x-crawls.panel>
            <x-crawls.panel tone="success" icon="plus" :title="__('After')">@include('admin.partials.readable', ['data' => $log->new_values ?: []])</x-crawls.panel>
        </div>
        @if ($log->meta)<x-crawls.panel tone="neutral" icon="document" :title="__('Details')">@include('admin.partials.readable', ['data' => $log->meta])</x-crawls.panel>@endif
    </div>
</x-admin-layout>
