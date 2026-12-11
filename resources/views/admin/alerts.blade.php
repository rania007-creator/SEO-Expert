<x-admin-layout>
    <x-slot name="header"><x-page-header :title="__('Platform alerts')" :subtitle="__('Shown here and sent by email to Super Admins')" icon="bell"><a href="{{ route('admin.alert-settings') }}" class="btn-secondary"><x-icon name="cog" class="h-4 w-4" />{{ __('Alert settings') }}</a></x-page-header></x-slot>
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        <x-admin.filters :reset="route('admin.alerts')" :active="$status !== '' || $type !== ''">
            <x-admin.field :label="__('Type')" for="type"><select id="type" name="type" class="input"><option value="">{{ __('All types') }}</option>@foreach ($types as $t)<option value="{{ $t->value }}" @selected($type === $t->value)>{{ \Illuminate\Support\Str::headline($t->value) }}</option>@endforeach</select></x-admin.field>
            <x-admin.field :label="__('Status')" for="status"><select id="status" name="status" class="input"><option value="">{{ __('All statuses') }}</option>@foreach (['open', 'acknowledged', 'resolved'] as $s)<option value="{{ $s }}" @selected($status === $s)>{{ \Illuminate\Support\Str::headline($s) }}</option>@endforeach</select></x-admin.field>
        </x-admin.filters>
        <div class="card overflow-hidden"><div class="overflow-x-auto"><table class="min-w-full text-sm">
            <thead class="table-head"><tr><th scope="col" class="px-5 py-3.5">{{ __('Alert') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Type') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Last triggered') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Times') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Status') }}</th><th scope="col" class="px-5 py-3.5 text-right">{{ __('Action') }}</th></tr></thead>
            <tbody>
                @forelse ($alerts as $a)
                    <tr class="table-row"><td class="px-5 py-3 text-ink"><span class="font-medium">{{ $a->title }}</span><div class="text-xs text-muted">{{ $a->message }}</div></td><td class="px-5 py-3 text-ink">{{ \Illuminate\Support\Str::headline($a->type->value) }}</td><td class="px-5 py-3 text-muted">{{ $a->last_triggered_at->format('d-M-Y, g:i a') }}</td><td class="px-5 py-3 text-ink">{{ $a->occurrences }}</td>
                        <td class="px-5 py-3"><x-badge :color="['open' => 'danger', 'acknowledged' => 'warning', 'resolved' => 'success'][$a->status]">{{ \Illuminate\Support\Str::headline($a->status) }}</x-badge></td>
                        <td class="px-5 py-3 text-right">
                            <x-crawls.kebab :label="__('Actions for :name', ['name' => $a->title])">
                                <x-admin.menu-action icon="check" :disabled="$a->status !== 'open'" :on="\App\Support\AdminUi::confirm(__('Acknowledge alert'), __('Mark this alert as acknowledged? It stays in the list until it is resolved.'), __('Confirm acknowledgement'), route('admin.alerts.acknowledge', $a))">{{ __('Acknowledge') }}</x-admin.menu-action>
                                <x-admin.menu-action icon="check-circle" :disabled="$a->status === 'resolved'" :on="\App\Support\AdminUi::confirm(__('Resolve alert'), __('Mark this alert as resolved?'), __('Confirm resolution'), route('admin.alerts.resolve', $a))">{{ __('Resolve') }}</x-admin.menu-action>
                            </x-crawls.kebab>
                        </td></tr>
                @empty
                    <tr class="table-row"><td colspan="6" class="px-5 py-10 text-center text-muted">{{ __('No alerts.') }}</td></tr>
                @endforelse
            </tbody></table></div></div>
        {{ $alerts->links() }}
    </div>
</x-admin-layout>
