{{-- Entry of a row menu that runs an Alpine expression (opens a dialog or the confirmation box). disabled = shown but inert. --}}
@props(['on' => '', 'icon' => null, 'danger' => false, 'disabled' => false])
<button type="button" role="menuitem" @disabled($disabled) @unless ($disabled) @click.prevent="{{ $on }}" @endunless
        class="flex w-full items-center gap-2.5 px-3.5 py-2 text-left text-sm transition hover:bg-canvas focus:bg-canvas focus:outline-none disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:bg-transparent {{ $danger ? 'text-danger' : 'text-ink' }}">
    @if ($icon)<x-icon :name="$icon" class="h-4 w-4 shrink-0 {{ $danger ? '' : 'text-muted' }}" />@endif{{ $slot }}
</button>
