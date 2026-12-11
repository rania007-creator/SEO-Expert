<x-admin-layout>
    <x-slot name="header"><x-page-header :title="__('Alert settings')" :subtitle="__('Choose where each alert type reaches you. Emails also need a verified address and the global switch in System settings.')" icon="mail" /></x-slot>
    <div class="mx-auto max-w-4xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <form method="POST" action="{{ route('admin.alerts.preferences') }}" class="card divide-y divide-line">
            @csrf @method('PATCH')
            @foreach ($types as $t)
                <div class="flex flex-wrap items-center gap-x-8 gap-y-2 px-5 py-4">
                    <span class="w-52 font-medium text-ink">{{ \Illuminate\Support\Str::headline($t->value) }}</span>
                    <label class="inline-flex items-center gap-2 text-ink"><input type="checkbox" class="checkbox" name="prefs[{{ $t->value }}][in_app]" value="1" @checked($service->wants(auth()->user(), $t, 'in_app'))> {{ __('In the application') }}</label>
                    <label class="inline-flex items-center gap-2 text-ink"><input type="checkbox" class="checkbox" name="prefs[{{ $t->value }}][email]" value="1" @checked($service->wants(auth()->user(), $t, 'email'))> {{ __('By email') }}</label>
                </div>
            @endforeach
            <div class="flex justify-end bg-canvas px-5 py-4"><button class="btn-primary">{{ __('Save alert settings') }}</button></div>
        </form>
    </div>
</x-admin-layout>
