<x-admin-layout>
    <x-slot name="header"><x-page-header :title="__('Platform audit')" :subtitle="__('Read-only record of events across the platform. Rows cannot be edited or deleted.')" icon="document"><a href="{{ route('admin.audit.export', array_filter($filters)) }}" class="btn-secondary"><x-icon name="upload" class="h-4 w-4" />{{ __('Export CSV') }}</a></x-page-header></x-slot>
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        <x-admin.filters :reset="route('admin.audit')" :active="collect($filters)->filter()->isNotEmpty()" cols="sm:grid-cols-2 lg:grid-cols-3"
             x-data="{ from: @js($filters['from']), to: @js($filters['to']), cleared: @js($dateError), fromChanged() { this.cleared = false; if (this.to && this.to < this.from) { this.to = ''; this.cleared = true; } } }">
            <x-admin.field :label="__('Project ID')" for="project"><input id="project" name="project" type="search" class="input" inputmode="numeric" value="{{ $filters['project'] }}" placeholder="{{ __('e.g. 12') }}"></x-admin.field>
            <x-admin.field :label="__('User')" for="user"><select id="user" name="user" class="input"><option value="">{{ __('Any user') }}</option>@foreach ($users as $u)<option value="{{ $u->id }}" @selected($filters['user'] === (string) $u->id)>{{ $u->name }}</option>@endforeach</select></x-admin.field>
            <x-admin.field :label="__('Event')" for="event"><select id="event" name="event" class="input"><option value="">{{ __('Any event') }}</option>@foreach ($events as $e)<option value="{{ $e }}" @selected($filters['event'] === $e)>{{ \Illuminate\Support\Str::headline(str_replace('.', ' ', $e)) }}</option>@endforeach</select></x-admin.field>
            <x-admin.field :label="__('From date')" for="from"><input id="from" type="date" name="from" class="input" x-model="from" :max="to || null" @change="fromChanged()"></x-admin.field>
            <x-admin.field :label="__('To date')" for="to"><input id="to" type="date" name="to" class="input" x-model="to" :min="from || null"></x-admin.field>
            <p x-show="cleared" x-cloak class="self-end text-sm text-warning" role="alert">{{ __('The "to" date cannot be earlier than the "from" date, so it was cleared.') }}</p>
        </x-admin.filters>
        <div class="card overflow-hidden"><div class="overflow-x-auto"><table class="min-w-full text-sm">
            <thead class="table-head"><tr><th scope="col" class="px-5 py-3.5">{{ __('Time') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Event') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Project') }}</th><th scope="col" class="px-5 py-3.5">{{ __('User') }}</th><th scope="col" class="px-5 py-3.5 text-right">{{ __('Action') }}</th></tr></thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr class="table-row transition hover:bg-canvas"><td class="px-5 py-3 text-muted">{{ $log->created_at->format('d-M-Y, g:i a') }}</td><td class="px-5 py-3 font-medium text-ink">{{ \Illuminate\Support\Str::headline(str_replace('.', ' ', $log->event)) }}</td><td class="px-5 py-3 text-ink">{{ $log->meta['project_name'] ?? ($log->project_id ?? '—') }}</td><td class="px-5 py-3 text-ink">{{ $log->meta['user_name'] ?? ($log->user_id ?? '—') }}</td>
                        <td class="px-5 py-3 text-right"><x-crawls.kebab :label="__('Actions for entry :id', ['id' => $log->id])"><x-crawls.menu-item icon="eye" :href="route('admin.audit.show', [$log->id, 'back' => \App\Support\AdminBack::here()])">{{ __('Details') }}</x-crawls.menu-item></x-crawls.kebab></td></tr>
                @empty
                    <tr class="table-row"><td colspan="5" class="px-5 py-10 text-center text-muted">{{ __('No audit entries match.') }}</td></tr>
                @endforelse
            </tbody></table></div></div>
        {{ $logs->links() }}
    </div>
</x-admin-layout>
