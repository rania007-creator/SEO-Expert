{{-- Module 10: tabs of the Website section. --}}
<nav class="flex flex-wrap gap-2 text-sm font-semibold" aria-label="{{ __('Website sections') }}">
    @foreach (['website.index' => __('Connection'), 'website.changes' => __('Website changes')] as $route => $label)
        @php $active = request()->routeIs($route) || ($route === 'website.changes' && request()->routeIs('website.changes.*')); @endphp
        <a href="{{ route($route, $project) }}" @if ($active) aria-current="page" @endif
           class="rounded-xl px-4 py-2 transition {{ $active ? 'bg-action text-white' : 'border border-line text-muted hover:text-ink' }}">{{ $label }}</a>
    @endforeach
    <a href="{{ route('actions.index', $project) }}" class="rounded-xl border border-line px-4 py-2 text-muted transition hover:text-ink">{{ __('Action Center') }}</a>
</nav>
