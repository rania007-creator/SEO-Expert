<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold leading-tight text-gray-800">{{ __('Platform users') }}</h1></x-slot>
    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
            <form method="GET" class="flex gap-2" role="search">
                <label for="q" class="sr-only">{{ __('Search users') }}</label>
                <input id="q" name="q" value="{{ $search }}" class="w-full sm:w-80 border-gray-300 rounded-md shadow-sm text-sm">
                <x-secondary-button type="submit">{{ __('Search') }}</x-secondary-button>
            </form>
            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                        <tr><th class="px-4 py-3">{{ __('Name') }}</th><th class="px-4 py-3">{{ __('Email') }}</th><th class="px-4 py-3">{{ __('Created') }}</th><th class="px-4 py-3">{{ __('Projects') }}</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($users as $u)
                            <tr><td class="px-4 py-3">{{ $u->name }}</td><td class="px-4 py-3">{{ $u->email }}</td><td class="px-4 py-3">{{ $u->created_at->format('Y-m-d') }}</td><td class="px-4 py-3">{{ $u->projects_count }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-gray-500">{{ __('No users found.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $users->links() }}
        </div>
    </div>
</x-app-layout>
