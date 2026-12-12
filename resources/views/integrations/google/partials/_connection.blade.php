{{-- Connection status panel, property selection (M5.4), sync history, disconnect. All state comes from `demo.state` in this preview. --}}
<div class="space-y-6">
    {{-- Not connected (UC-04) --}}
    <template x-if="demo.state === 'not_connected'">
        <x-crawls.panel tone="info" icon="link" :title="__('Connect Google')" :subtitle="__('Read-only access to Search Console and Analytics for this project.')">
            <ul class="mb-4 space-y-2 text-ink">
                <li class="flex items-start gap-2"><x-icon name="check-circle" class="mt-0.5 h-5 w-5 shrink-0 text-success" />{{ __('Only read-only permissions are requested. Your site and Google data are never changed.') }}</li>
                <li class="flex items-start gap-2"><x-icon name="lock" class="mt-0.5 h-5 w-5 shrink-0 text-success" />{{ __('Sign-in tokens are stored encrypted and are never shown in the app.') }}</li>
                <li class="flex items-start gap-2"><x-icon name="exclamation" class="mt-0.5 h-5 w-5 shrink-0 text-warning" />{{ __('While the Google app is in testing mode, Google expires the connection after 7 days and you must reconnect.') }}</li>
            </ul>
            <div class="flex flex-wrap items-center gap-3">
                <template x-if="isOwner"><span class="flex items-center gap-2"><button type="button" class="btn-primary" @click="notWired('{{ __('Connect Google') }}', '{{ __('It will send you to Google to approve read-only access, then return here.') }}')"><x-icon name="link" class="h-5 w-5" />{{ __('Connect Google') }}</button><x-google.not-wired /></span></template>
                <template x-if="!isOwner"><p class="text-muted">{{ __('Only the project owner can connect Google.') }}</p></template>
            </div>
        </x-crawls.panel>
    </template>

    {{-- Revoked --}}
    <template x-if="demo.state === 'revoked'">
        <x-crawls.panel tone="danger" icon="exclamation" :title="__('Google access was revoked')" :subtitle="$google['connection']['revoked_error']">
            <p class="mb-4 text-muted">{{ __('Syncing has stopped. The data imported so far is kept. Reconnect to continue.') }}</p>
            <template x-if="isOwner"><span class="flex items-center gap-2"><button type="button" class="btn-primary" @click="notWired('{{ __('Reconnect') }}', '{{ __('It will send you to Google to approve access again.') }}')"><x-icon name="reset" class="h-5 w-5" />{{ __('Reconnect Google') }}</button><x-google.not-wired /></span></template>
            <template x-if="!isOwner"><p class="text-muted">{{ __('Ask the project owner to reconnect Google.') }}</p></template>
        </x-crawls.panel>
    </template>

    {{-- Connected: status cards --}}
    <template x-if="connected || demo.state === 'needs_property'">
        <div class="space-y-6">
            <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-info-card :label="__('Google account')" icon="user" tone="success" hint="{{ __('Read-only access') }}"><span class="text-base" x-text="data.connection.account"></span></x-info-card>
                <x-info-card :label="__('Search Console property')" icon="search" tone="info" hint="{{ __('Where search data comes from') }}"><span class="break-all text-base" x-text="demo.state === 'needs_property' ? '{{ __('Not chosen yet') }}' : data.connection.gsc_property"></span></x-info-card>
                <x-info-card :label="__('Last sync')" icon="reset" :tone="'warning'" hint="{{ __('Daily, plus on request') }}"><span class="text-base" x-text="demo.state === 'no_data' || demo.state === 'needs_property' ? '{{ __('Never') }}' : (demo.state === 'syncing' ? '{{ __('Running now') }}' : fmtDateTime(data.connection.last_sync))"></span></x-info-card>
                <x-info-card :label="__('Rows imported')" icon="table" tone="neutral" hint="{{ __('Search Console + Analytics') }}"><span class="text-base" x-text="hasData ? nf(data.connection.rows.search + data.connection.rows.analytics) : '0'"></span></x-info-card>
            </dl>

            <template x-if="demo.state === 'syncing'">
                <x-crawls.panel tone="info" icon="reset" :title="__('Sync in progress')" :subtitle="__('Importing the last 90 days in 7-day chunks. Sample progress, nothing is running.')">
                    <div class="h-2 overflow-hidden rounded-full bg-canvas" role="progressbar" aria-valuenow="46" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('Sync progress (sample)') }}"><div class="h-full w-[46%] rounded-full bg-action"></div></div>
                    <p class="mt-2 text-xs text-muted">{{ __('6 of 13 chunks (sample)') }}</p>
                </x-crawls.panel>
            </template>

            <div class="flex flex-wrap items-center gap-3">
                <span class="flex items-center gap-2">
                    <button type="button" class="btn-primary" :disabled="!canSync || demo.state === 'syncing' || demo.state === 'needs_property'" @click="notWired('{{ __('Sync now') }}', '{{ __('It will queue an import of the newest days. It is rate-limited to SEO managers and owners.') }}')"><x-icon name="reset" class="h-5 w-5" />{{ __('Sync now') }}</button>
                    <x-google.not-wired />
                </span>
                <p class="text-sm text-muted" x-show="!canSync">{{ __('Only owners and SEO managers can start a sync.') }}</p>
                <template x-if="isOwner"><span class="ml-auto flex items-center gap-2"><button type="button" class="btn-secondary text-danger" @click="disconnectOpen = true"><x-icon name="logout" class="h-5 w-5" />{{ __('Disconnect') }}</button><x-google.not-wired /></span></template>
            </div>

            {{-- M5.4 Property selection --}}
            <div class="card overflow-hidden">
                <x-crawls.section-head :title="__('Properties')" :subtitle="__('Choose the Search Console property that matches this project, and the Analytics property.')">
                    <x-google.not-wired :what="__('Saving the choice needs the backend')" />
                </x-crawls.section-head>
                <div class="mt-4 grid gap-6 border-t border-line p-5 lg:grid-cols-2">
                    <fieldset :disabled="!isOwner" class="min-w-0 space-y-2">
                        <legend class="mb-2 text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Search Console') }}</legend>
                        <template x-for="p in data.properties.gsc" :key="p.id">
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line bg-surface px-4 py-3 transition hover:bg-canvas" :class="{ 'opacity-60 cursor-not-allowed': !levelOk(p.level) }">
                                <input type="radio" name="gsc" class="mt-1" :value="p.id" x-model="gscChoice" :disabled="!levelOk(p.level)">
                                <span class="min-w-0 flex-1"><span class="block break-all font-medium text-ink" x-text="p.id"></span>
                                    <span class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted"><span x-text="p.type"></span>
                                        <span class="badge" :class="levelOk(p.level) ? 'badge-success' : 'badge-danger'" x-text="levelLabel(p.level)"></span>
                                        <span class="badge badge-warning" x-show="gscMismatch(p.id)">{{ __('Different site') }}</span></span></span>
                            </label>
                        </template>
                        <p class="flex items-start gap-2 rounded-xl border border-warning px-4 py-2.5 text-sm text-ink" x-show="gscWarning" role="alert"><x-icon name="exclamation" class="mt-0.5 h-5 w-5 shrink-0 text-warning" /><span x-text="gscWarning"></span></p>
                    </fieldset>
                    <fieldset :disabled="!isOwner" class="min-w-0 space-y-2">
                        <legend class="mb-2 text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Google Analytics 4') }}</legend>
                        <template x-for="p in data.properties.ga4" :key="p.id">
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line bg-surface px-4 py-3 transition hover:bg-canvas">
                                <input type="radio" name="ga4" class="mt-1" :value="p.id" x-model="gaChoice">
                                <span class="min-w-0 flex-1"><span class="block font-medium text-ink" x-text="p.name"></span><span class="text-xs text-muted"><span x-text="p.id"></span> · <span x-text="p.account"></span></span></span>
                            </label>
                        </template>
                        <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-dashed border-line px-4 py-3 text-sm text-muted"><input type="radio" name="ga4" value="" x-model="gaChoice">{{ __('Do not use Analytics for this project') }}</label>
                    </fieldset>
                </div>
                <div class="flex flex-wrap items-center justify-end gap-3 border-t border-line px-5 py-3">
                    <p class="mr-auto text-sm text-muted" x-show="!isOwner">{{ __('Only the project owner can change the properties.') }}</p>
                    <button type="button" class="btn-primary" :disabled="!isOwner || !!gscWarning || !gscChoice" @click="notWired('{{ __('Save properties') }}', '{{ __('The selection above is only kept in this browser tab until the backend can store it.') }}')">{{ __('Save properties') }}</button>
                </div>
            </div>

            {{-- Sync history (sync_runs) --}}
            <div class="card overflow-hidden" x-show="hasData">
                <x-crawls.section-head :title="__('Sync history')" :subtitle="__('Each import run: range, rows, duration and result. Partial runs resume at the failed chunk.')" />
                <div class="table-scroll mt-4 border-t border-line">
                    <table class="w-full min-w-[44rem] text-sm">
                        <thead class="table-head"><tr><th scope="col" class="px-5 py-3.5 text-left">{{ __('Started') }}</th><th scope="col" class="px-5 py-3.5 text-left">{{ __('Date range') }}</th><th scope="col" class="px-5 py-3.5 text-right">{{ __('Rows') }}</th><th scope="col" class="px-5 py-3.5 text-right">{{ __('Duration') }}</th><th scope="col" class="px-5 py-3.5 text-left">{{ __('Result') }}</th></tr></thead>
                        <tbody>
                            <template x-for="r in data.sync_runs" :key="r.started">
                                <tr class="table-row align-top"><td class="whitespace-nowrap px-5 py-3.5 text-ink" x-text="fmtDateTime(r.started)"></td><td class="whitespace-nowrap px-5 py-3.5 text-muted" x-text="r.range"></td>
                                    <td class="px-5 py-3.5 text-right tabular-nums text-ink" x-text="nf(r.rows)"></td><td class="whitespace-nowrap px-5 py-3.5 text-right text-muted" x-text="r.duration"></td>
                                    <td class="px-5 py-3.5"><span class="badge" :class="r.status === 'success' ? 'badge-success' : 'badge-warning'" x-text="r.status === 'success' ? '{{ __('Success') }}' : '{{ __('Partial') }}'"></span><div class="mt-1 text-xs text-muted" x-show="r.error" x-text="r.error"></div></td></tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
            <p class="text-xs text-muted">{{ __('Search Console reports dates in Pacific Time, and the newest days are usually about two days behind. Small differences from the Search Console website are expected because Google hides rare (anonymized) queries.') }}</p>
        </div>
    </template>

    {{-- Disconnect confirmation (M5.3): the dialog works; the final action is not wired. --}}
    <div x-show="disconnectOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="disc-title">
        <div class="absolute inset-0 bg-scrim" @click="disconnectOpen = false"></div>
        <div class="card relative w-full max-w-md space-y-4 p-6">
            <h2 id="disc-title" class="text-base font-semibold text-ink">{{ __('Disconnect Google?') }}</h2>
            <p class="text-sm text-muted">{{ __('Syncing stops and the saved sign-in is deleted. Choose what happens to the data already imported.') }}</p>
            <fieldset class="space-y-2">
                <label class="flex items-start gap-3 rounded-xl border border-line px-4 py-3 text-sm text-ink"><input type="radio" class="mt-0.5" value="keep" x-model="keepData"><span><span class="block font-medium">{{ __('Keep imported data') }}</span><span class="text-muted">{{ __('Reports stay available; they stop updating.') }}</span></span></label>
                <label class="flex items-start gap-3 rounded-xl border border-line px-4 py-3 text-sm text-ink"><input type="radio" class="mt-0.5" value="delete" x-model="keepData"><span><span class="block font-medium">{{ __('Delete imported data') }}</span><span class="text-muted">{{ __('Removes all Search Console and Analytics rows for this project.') }}</span></span></label>
            </fieldset>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="disconnectOpen = false">{{ __('Cancel') }}</button>
                <button type="button" class="btn-danger" @click="disconnectOpen = false; notWired('{{ __('Disconnect') }}', keepData === 'delete' ? '{{ __('You chose to delete the imported data.') }}' : '{{ __('You chose to keep the imported data.') }}')">{{ __('Disconnect') }}</button>
            </div>
        </div>
    </div>
</div>
