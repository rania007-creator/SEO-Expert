{{-- Empty / blocked states shared by the data tabs. `$what` = "Search Console" or "Analytics". --}}
<template x-if="demo.state === 'not_connected' || demo.state === 'needs_property'">
    <x-crawls.panel tone="neutral" icon="link" :title="__('Google is not connected yet')" :subtitle="__('Connect Google and choose a property to see :what data here.', ['what' => $what])">
        <button type="button" class="btn-primary" @click="tab = 'connection'"><x-icon name="link" class="h-5 w-5" />{{ __('Open the connection page') }}</button>
    </x-crawls.panel>
</template>
<template x-if="demo.state === 'revoked'">
    <x-crawls.panel tone="danger" icon="exclamation" :title="__('Google access was revoked')" :subtitle="__('The numbers below stop at the last successful sync. Reconnect to update them.')">
        <button type="button" class="btn-primary" @click="tab = 'connection'"><x-icon name="reset" class="h-5 w-5" />{{ __('Reconnect Google') }}</button>
    </x-crawls.panel>
</template>
<template x-if="demo.state === 'no_data' || demo.state === 'syncing'">
    <x-crawls.panel tone="info" icon="reset" :title="__('No data imported yet')" :subtitle="__('The first import loads the last 90 days. It can take several minutes. Reports appear when it finishes.')">
        <button type="button" class="btn-secondary" @click="tab = 'connection'">{{ __('See sync status') }}</button>
    </x-crawls.panel>
</template>
