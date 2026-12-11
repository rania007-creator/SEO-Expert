{{-- Body of a dialog that is filled from the server when it opens: $dispatch('remote-load', { name: 'x', url: '…' }). --}}
@props(['name'])
<div x-data="remoteContent(@js($name))" @remote-load.window="if ($event.detail.name === name) load($event.detail.url)">
    <p x-show="loading" class="py-8 text-center text-muted">{{ __('Loading…') }}</p>
    <p x-show="error" x-cloak class="py-8 text-center text-danger" role="alert">{{ __('This could not be loaded. Close the window and try again.') }}</p>
    <div x-html="html"></div>
</div>
