@if (session('status') || session('success') || session('error') || $errors->any())
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-4 space-y-2" role="status" aria-live="polite">
        @if (session('status') || session('success'))
            <div class="rounded-md bg-green-50 border border-green-200 text-green-800 px-4 py-3 text-sm">{{ session('success') ?? session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="rounded-md bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm" role="alert">{{ session('error') }}</div>
        @endif
    </div>
@endif
