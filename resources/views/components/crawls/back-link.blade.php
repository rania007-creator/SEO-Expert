{{-- Icon-only back button with a "Back" tooltip. Sits on the left of the page header. --}}
@props(['href'])
<div class="group relative shrink-0">
    <a href="{{ $href }}" aria-label="{{ __('Back') }}" class="inline-flex h-11 w-11 items-center justify-center rounded-xl border border-line bg-surface text-muted shadow-sm transition hover:bg-canvas hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action">
        <x-icon name="arrow-left" class="h-5 w-5" />
    </a>
    <span role="tooltip" class="pointer-events-none absolute left-1/2 top-full z-20 mt-1.5 -translate-x-1/2 whitespace-nowrap rounded-md bg-ink px-2 py-1 text-xs font-medium text-surface opacity-0 shadow transition group-hover:opacity-100 group-focus-within:opacity-100">{{ __('Back') }}</span>
</div>
