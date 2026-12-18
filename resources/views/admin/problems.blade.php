<x-admin-layout>
    <x-slot name="header"><x-page-header :title="__('Platform problems')" :subtitle="__('Failed jobs, expired integrations, locked accounts and repeated errors')" icon="exclamation" /></x-slot>
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        <x-admin.filters :reset="route('admin.problems')" :active="$type !== '' || $status !== ''">
            <x-admin.field :label="__('Type')" for="type"><select id="type" name="type" class="input"><option value="">{{ __('All types') }}</option>@foreach ($types as $t)<option value="{{ $t->value }}" @selected($type === $t->value)>{{ \Illuminate\Support\Str::headline($t->value) }}</option>@endforeach</select></x-admin.field>
            <x-admin.field :label="__('Status')" for="status"><select id="status" name="status" class="input"><option value="">{{ __('All statuses') }}</option>@foreach ($statuses as $s)<option value="{{ $s->value }}" @selected($status === $s->value)>{{ \Illuminate\Support\Str::headline($s->value) }}</option>@endforeach</select></x-admin.field>
        </x-admin.filters>
        <div class="card overflow-hidden"><div class="overflow-x-auto"><table class="min-w-full text-sm">
            <thead class="table-head"><tr><th scope="col" class="px-5 py-3.5">{{ __('Problem') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Type') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Last seen') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Times') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Status') }}</th><th scope="col" class="px-5 py-3.5 text-right">{{ __('Action') }}</th></tr></thead>
            <tbody>
                @forelse ($problems as $p)
                    <tr class="table-row transition hover:bg-canvas"><td class="px-5 py-3 font-medium text-ink">{{ $p->title }}</td><td class="px-5 py-3 text-ink">{{ \Illuminate\Support\Str::headline($p->type->value) }}</td><td class="px-5 py-3 text-muted">{{ $p->last_detected_at->format('d-M-Y, g:i a') }}</td><td class="px-5 py-3 text-ink">{{ $p->occurrences }}</td>
                        <td class="px-5 py-3"><x-badge :color="['open' => 'danger', 'waiting' => 'warning', 'resolved' => 'success'][$p->status->value]">{{ \Illuminate\Support\Str::headline($p->status->value) }}</x-badge></td>
                        <td class="px-5 py-3 text-right"><x-crawls.kebab :label="__('Actions for :name', ['name' => $p->title])"><x-crawls.menu-item icon="eye" :href="route('admin.problems.show', [$p, 'back' => \App\Support\AdminBack::here()])">{{ __('Open') }}</x-crawls.menu-item></x-crawls.kebab></td></tr>
                @empty
                    <tr class="table-row"><td colspan="6" class="px-5 py-10 text-center text-muted">{{ __('No problems. The platform is running normally.') }}</td></tr>
                @endforelse
            </tbody></table></div></div>
        {{ $problems->links() }}
    </div>
</x-admin-layout>
