@if (session('status') || session('success') || session('error') || $errors->any())
    <div class="mx-auto max-w-7xl space-y-2 px-4 pt-4 sm:px-6 lg:px-8" role="status" aria-live="polite">
        @if (session('status') || session('success'))
            <div class="alert flex items-center gap-2" style="--badge-color: var(--color-success)"><x-icon name="check-circle" class="h-5 w-5 shrink-0 text-success" />{{ session('success') ?? session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="alert flex items-center gap-2" style="--badge-color: var(--color-danger)" role="alert"><x-icon name="exclamation" class="h-5 w-5 shrink-0 text-danger" />{{ session('error') }}</div>
        @endif
    </div>
@endif
