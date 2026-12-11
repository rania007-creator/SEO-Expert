<x-admin-layout>
    <x-slot name="header"><x-page-header :title="__('All projects')" :subtitle="__('Platform-level overview of every project. Administrators cannot create projects, crawl or run audits.')" icon="folder" /></x-slot>
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        <x-admin.filters :reset="route('admin.projects')" :active="collect($filters)->filter()->isNotEmpty()"
             x-data="{ from: @js($filters['from'] ?? ''), to: @js($filters['to'] ?? ''), cleared: @js($dateError), fromChanged() { this.cleared = false; if (this.to && this.to < this.from) { this.to = ''; this.cleared = true; } } }">
            <x-admin.field :label="__('Search')" for="q"><x-text-input id="q" name="q" type="search" icon="search" :value="$filters['q']" :placeholder="__('Name or domain')" class="w-full" /></x-admin.field>
            <x-admin.field :label="__('Owner')" for="owner"><input id="owner" name="owner" type="search" class="input" value="{{ $filters['owner'] }}" placeholder="{{ __('Owner name or email') }}"></x-admin.field>
            <x-admin.field :label="__('Status')" for="status"><select id="status" name="status" class="input"><option value="">{{ __('Any status') }}</option>@foreach ([...array_map(fn ($s) => $s->value, $statuses), 'inactive'] as $s)<option value="{{ $s }}" @selected($filters['status'] === $s)>{{ \Illuminate\Support\Str::headline($s) }}</option>@endforeach</select></x-admin.field>
            <x-admin.field :label="__('Verification')" for="verification"><select id="verification" name="verification" class="input"><option value="">{{ __('Any verification') }}</option><option value="verified" @selected($filters['verification'] === 'verified')>{{ __('Verified') }}</option><option value="unverified" @selected($filters['verification'] === 'unverified')>{{ __('Not verified') }}</option></select></x-admin.field>
            <x-admin.field :label="__('Crawled from')" for="from"><input id="from" type="date" name="from" class="input" x-model="from" :max="to || null" @change="fromChanged()"></x-admin.field>
            <x-admin.field :label="__('Crawled to')" for="to"><input id="to" type="date" name="to" class="input" x-model="to" :min="from || null"></x-admin.field>
            <p x-show="cleared" x-cloak class="text-sm text-warning sm:col-span-2" role="alert">{{ __('The "to" date cannot be earlier than the "from" date, so it was cleared.') }}</p>
        </x-admin.filters>

        <div class="card overflow-hidden"><div class="overflow-x-auto"><table class="min-w-full text-sm">
            <thead class="table-head"><tr><th scope="col" class="px-5 py-3.5">{{ __('Project') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Owner') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Status') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Verification') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Last crawl') }}</th><th scope="col" class="px-5 py-3.5 text-right">{{ __('Action') }}</th></tr></thead>
            <tbody>
                @forelse ($projects as $p)
                    <tr class="table-row transition hover:bg-canvas">
                        <td class="px-5 py-4 font-semibold text-ink">{{ $p->name }}<div class="text-xs font-normal text-muted">{{ $p->domain }}</div></td>
                        <td class="px-5 py-4 text-ink">{{ $p->owner?->name }}<div class="text-xs text-muted">{{ $p->owner?->email }}</div></td>
                        <td class="px-5 py-4">@if ($p->deactivated_at)<x-badge color="danger">{{ __('Inactive') }}</x-badge>@else<x-badge :color="$p->status->value === 'active' ? 'success' : 'neutral'">{{ \Illuminate\Support\Str::headline($p->status->value) }}</x-badge>@endif</td>
                        <td class="px-5 py-4">@if ($p->verified_at)<x-badge color="success">{{ __('Verified') }}</x-badge>@else<x-badge color="warning">{{ __('Not verified') }}</x-badge>@endif</td>
                        <td class="px-5 py-4 text-muted">{{ $p->crawls_max_created_at ? \Illuminate\Support\Carbon::parse($p->crawls_max_created_at)->format('d-M-Y') : '—' }}</td>
                        <td class="px-5 py-3 text-right">
                            <x-crawls.kebab :label="__('Actions for :name', ['name' => $p->name])">
                                <x-admin.menu-action icon="eye" :on="\App\Support\AdminUi::remote('project-summary', route('admin.projects.summary', $p->id))">{{ __('Summary') }}</x-admin.menu-action>
                                <x-admin.menu-action icon="check-circle" :disabled="! $p->deactivated_at" :on="\App\Support\AdminUi::confirm(__('Activate project'), __('Are you sure you want to activate :name?', ['name' => $p->name]), __('Confirm activation'), route('admin.projects.status', [$p->id, 'active']))">{{ __('Active') }}</x-admin.menu-action>
                                <x-admin.menu-action icon="minus-circle" :danger="true" :disabled="(bool) $p->deactivated_at" :on="\App\Support\AdminUi::confirm(__('Deactivate project'), __('Are you sure you want to deactivate :name? Crawls on it are blocked until it is activated again. Nothing is deleted.', ['name' => $p->name]), __('Confirm deactivation'), route('admin.projects.status', [$p->id, 'inactive']), true)">{{ __('Inactive') }}</x-admin.menu-action>
                            </x-crawls.kebab>
                        </td>
                    </tr>
                @empty
                    <tr class="table-row"><td colspan="6" class="px-5 py-10 text-center text-muted">{{ __('No projects match.') }}</td></tr>
                @endforelse
            </tbody></table></div></div>
        {{ $projects->links() }}
    </div>
    <x-admin.dialog name="project-summary" :title="__('Project summary')" :subtitle="__('Read-only. Recorded in the audit log.')" max-width="max-w-4xl"><x-admin.remote name="project-summary" /></x-admin.dialog>
</x-admin-layout>
