<x-admin-layout>
    <x-slot name="header"><x-page-header :title="__('System settings')" :subtitle="__('Changes apply to new requests and new jobs; a running job is never altered.')" icon="cog" /></x-slot>
    @php
        $groupErrors = session('group_errors', []);
        $openGroup = session('open_group');
        $fmt = fn ($row, $v) => $row['type'] === 'bool' ? ($v ? __('On') : __('Off')) : (($v === null || $v === '') ? '—' : $v);
    @endphp
    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        <div class="grid gap-5 lg:grid-cols-2">
            @foreach ($groups as $group => $rows)
                <x-crawls.panel tone="info" icon="cog" :title="__($group)" :subtitle="trans_choice(':n setting|:n settings', $rows->count(), ['n' => $rows->count()]).($rows->where('overridden', true)->count() ? ' · '.__(':n changed from default', ['n' => $rows->where('overridden', true)->count()]) : '')">
                    <dl class="divide-y divide-line">
                        @foreach ($rows as $row)
                            <div class="flex items-center justify-between gap-4 py-2.5"><dt class="min-w-0 text-ink">{{ __($row['label']) }}</dt><dd class="shrink-0 font-medium text-ink">{{ $fmt($row, $row['value']) }} @if ($row['overridden'])<x-badge color="info">{{ __('changed') }}</x-badge>@endif</dd></div>
                        @endforeach
                    </dl>
                    <button type="button" class="btn-secondary mt-4" @click="$dispatch('open-modal', 'settings-{{ \Illuminate\Support\Str::slug($group) }}')"><x-icon name="pencil" class="h-4 w-4" />{{ __('Edit :group settings', ['group' => $group]) }}</button>
                </x-crawls.panel>
            @endforeach
        </div>
    </div>

    @foreach ($groups as $group => $rows)
        @php($slug = \Illuminate\Support\Str::slug($group))
        <x-admin.dialog :name="'settings-'.$slug" :title="__(':group settings', ['group' => $group])" :subtitle="__('All values below are saved together.')" :show="$openGroup === $group" max-width="max-w-3xl">
            <form id="settings-form-{{ $slug }}" method="POST" action="{{ route('admin.settings.group') }}" class="divide-y divide-line">
                @csrf @method('PATCH') <input type="hidden" name="group" value="{{ $group }}">
                @foreach ($rows as $row)
                    @php($err = $openGroup === $group ? ($groupErrors[$row['key']] ?? null) : null)
                    @php($val = $openGroup === $group ? old('values.'.$row['key'], $row['value']) : $row['value'])
                    <div class="grid items-start gap-3 py-4 first:pt-0 sm:grid-cols-[1fr_15rem]">
                        <div>
                            <label for="s-{{ $row['key'] }}" class="font-medium text-ink">{{ __($row['label']) }}</label>
                            <p class="text-xs text-muted">{{ __($row['help']) }}
                                @if ($row['type'] === 'int'){{ __('Allowed: :min to :max.', ['min' => $row['min'], 'max' => $row['max']]) }}@endif
                                {{ __('Default: :v', ['v' => is_bool($row['default']) ? ($row['default'] ? 'on' : 'off') : (($row['default'] ?? '') === '' ? '—' : $row['default'])]) }}</p>
                        </div>
                        <div>
                            @if ($row['type'] === 'bool')
                                <select id="s-{{ $row['key'] }}" name="values[{{ $row['key'] }}]" class="input"><option value="1" @selected($val)>{{ __('On') }}</option><option value="0" @selected(! $val)>{{ __('Off') }}</option></select>
                            @elseif ($row['type'] === 'enum')
                                <select id="s-{{ $row['key'] }}" name="values[{{ $row['key'] }}]" class="input">@foreach ($row['options'] as $o)<option value="{{ $o }}" @selected($val === $o)>{{ $o }}</option>@endforeach</select>
                            @else
                                <input id="s-{{ $row['key'] }}" name="values[{{ $row['key'] }}]" type="text" class="input" value="{{ $val }}" @if ($row['type'] === 'int') inputmode="numeric" @endif aria-invalid="{{ $err ? 'true' : 'false' }}">
                            @endif
                            @if ($err)<p class="mt-1 text-sm font-medium text-danger" role="alert">{{ $err }}</p>@endif
                        </div>
                    </div>
                @endforeach
            </form>
            <form id="settings-reset-{{ $slug }}" method="POST" action="{{ route('admin.settings.group.reset') }}" class="hidden">@csrf @method('DELETE')<input type="hidden" name="group" value="{{ $group }}"></form>
            <x-slot name="footer">
                <button type="submit" form="settings-reset-{{ $slug }}" class="btn-secondary mr-auto">{{ __('Reset to defaults') }}</button>
                <button type="button" class="btn-secondary" @click="$dispatch('close-modal', 'settings-{{ $slug }}')">{{ __('Cancel') }}</button>
                <button type="submit" form="settings-form-{{ $slug }}" class="btn-primary">{{ __('Save changes') }}</button>
            </x-slot>
        </x-admin.dialog>
    @endforeach
</x-admin-layout>
