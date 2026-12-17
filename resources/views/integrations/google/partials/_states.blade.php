{{-- Empty / blocked states shared by the data tabs. `$what` = "Search Console" or "Analytics". --}}
<template x-if="!hasData && (state === 'not_connected' || state === 'needs_property')">
    <x-crawls.panel tone="neutral" icon="link" :title="__('Google is not connected yet')" :subtitle="__('Connect Google and choose a property to see :what data here.', ['what' => $what])">
        <button type="button" class="btn-primary" @click="tab = 'connection'"><x-icon name="link" class="h-5 w-5" />{{ __('Open the connection page') }}</button>
    </x-crawls.panel>
</template>
<template x-if="state === 'revoked'">
    <x-crawls.panel tone="danger" icon="exclamation" :title="__('Google access was revoked')" :subtitle="__('The numbers below stop at the last successful sync. Reconnect to update them.')">
        <button type="button" class="btn-primary" @click="tab = 'connection'"><x-icon name="reset" class="h-5 w-5" />{{ __('Reconnect Google') }}</button>
    </x-crawls.panel>
</template>
<template x-if="!hasData && data.importedEmpty">
    <x-crawls.panel tone="info" icon="reset" :title="__('Google has no data for this property yet')" :subtitle="__('The import finished and Google returned no rows for the last 90 days. A newly added Search Console property starts empty and fills in over the next few days; Analytics needs a property with traffic. Use Sync now later to import it.')">
        <button type="button" class="btn-secondary" @click="tab = 'connection'">{{ __('See sync status') }}</button>
    </x-crawls.panel>
</template>
<template x-if="!hasData && !data.importedEmpty && (state === 'no_data' || state === 'syncing')">
    <x-crawls.panel tone="info" icon="reset" :title="__('No data imported yet')" :subtitle="__('The first import loads the last 90 days. It can take several minutes. Reports appear when it finishes.')">
        <button type="button" class="btn-secondary" @click="tab = 'connection'">{{ __('See sync status') }}</button>
    </x-crawls.panel>
</template>
