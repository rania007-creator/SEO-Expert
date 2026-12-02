<x-app-layout>
    <x-slot name="header"><x-page-header :title="__('Platform users')" :subtitle="__('Read-only list of registered accounts')" icon="users" /></x-slot>
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        <div class="card p-4 sm:p-5">
            <form method="GET" class="flex flex-wrap gap-3" role="search">
                <label for="q" class="sr-only">{{ __('Search users') }}</label>
                <x-text-input id="q" name="q" icon="search" :value="$search" :placeholder="__('Search by name or email')" class="w-full sm:w-96" />
                <button type="submit" class="btn-primary">{{ __('Search') }}</button>
            </form>
        </div>
        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="table-head">
                        <tr><th scope="col" class="px-5 py-3.5">{{ __('Name') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Email') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Created') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Projects') }}</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $u)
                            <tr class="table-row transition hover:bg-canvas"><td class="px-5 py-4 font-semibold text-ink">{{ $u->name }}</td><td class="px-5 py-4 text-ink">{{ $u->email }}</td><td class="px-5 py-4 text-muted">{{ $u->created_at->format('Y-m-d') }}</td><td class="px-5 py-4 text-ink">{{ $u->projects_count }}</td></tr>
                        @empty
                            <tr class="table-row"><td colspan="4" class="px-5 py-8 text-center text-muted">{{ __('No users found.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        {{ $users->links() }}
    </div>
</x-app-layout>
