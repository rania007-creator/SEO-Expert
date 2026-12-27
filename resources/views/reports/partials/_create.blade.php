{{-- Report builder: title, period (preset or custom), sections, notes. Validation runs in the browser first; the server repeats every check. --}}
<form @submit.prevent="generate()" novalidate class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <x-crawls.panel tone="info" icon="document" :title="__('Report details')" :subtitle="__('A PDF report built from the same numbers as the dashboard.')">
            <x-crawls.panel tone="warning" icon="lock" class="mb-4" :title="__('You can view and download reports')" :subtitle="__('Only the project owner and SEO managers can generate, share, schedule or brand reports.')" x-show="!canManage" />
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2"><label for="r-title" class="mb-1 block text-sm font-medium text-ink">{{ __('Title') }}</label>
                    <input id="r-title" type="text" class="input" x-model="form.title" maxlength="120" :disabled="!canManage" placeholder="{{ __('For example: December 2026 — Monthly SEO report') }}" :aria-invalid="!!form.errors.title" aria-describedby="r-title-err">
                    <p id="r-title-err" class="mt-1 text-sm text-danger" x-show="form.errors.title" x-text="form.errors.title" role="alert"></p></div>
                <div><label for="r-preset" class="mb-1 block text-sm font-medium text-ink">{{ __('Period') }}</label>
                    <select id="r-preset" class="input" :value="form.preset" @change="setPreset($event.target.value)" :disabled="!canManage">
                        <option value="last_7">{{ __('Last 7 days') }}</option><option value="last_28">{{ __('Last 28 days') }}</option><option value="last_90">{{ __('Last 90 days') }}</option><option value="last_month">{{ __('Last calendar month') }}</option><option value="custom">{{ __('Custom range') }}</option></select></div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label for="r-start" class="mb-1 block text-sm font-medium text-ink">{{ __('From') }}</label><input id="r-start" type="date" class="input" x-model="form.start" @input="form.preset = 'custom'" :disabled="!canManage" :aria-invalid="!!form.errors.period"></div>
                    <div><label for="r-end" class="mb-1 block text-sm font-medium text-ink">{{ __('To') }}</label><input id="r-end" type="date" class="input" x-model="form.end" @input="form.preset = 'custom'" :disabled="!canManage" :aria-invalid="!!form.errors.period"></div>
                </div>
                <p class="-mt-2 text-xs text-muted sm:col-span-2" x-show="!form.errors.period && periodDays > 0" x-text="periodDays + ' ' + @js(__('days'))"></p>
                <p class="-mt-2 text-sm text-danger sm:col-span-2" x-show="form.errors.period" x-text="form.errors.period" role="alert"></p>
                <div class="sm:col-span-2"><label for="r-notes" class="mb-1 block text-sm font-medium text-ink">{{ __('Notes (optional)') }}</label>
                    <textarea id="r-notes" rows="3" class="input" x-model="form.notes" maxlength="1000" :disabled="!canManage" placeholder="{{ __('Shown on the first page, for example context for the reader.') }}"></textarea>
                    <p class="mt-1 text-xs text-muted" x-text="form.notes.length + ' / 1000'"></p>
                    <p class="mt-1 text-sm text-danger" x-show="form.errors.notes" x-text="form.errors.notes" role="alert"></p></div>
            </div>
        </x-crawls.panel>

        <x-crawls.panel tone="neutral" icon="table" :title="__('Sections')" :subtitle="__('Pick what goes into the report. The order is fixed so every report reads the same way.')">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><p class="text-sm text-muted"><span class="font-semibold text-ink" x-text="form.sections.length"></span> / {{ count($rp['sections']) }} {{ __('selected') }}</p>
                <span class="flex gap-2"><button type="button" class="link text-sm" :disabled="!canManage" @click="selectAllSections(true)">{{ __('Select all') }}</button><button type="button" class="link text-sm" :disabled="!canManage" @click="selectAllSections(false)">{{ __('Clear') }}</button></span></div>
            <fieldset><legend class="sr-only">{{ __('Report sections') }}</legend>
                <div class="grid gap-2 sm:grid-cols-2">
                    <template x-for="s in data.sections" :key="s.key">
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line bg-surface p-3 transition hover:bg-canvas" :class="form.sections.indexOf(s.key) !== -1 ? 'border-action' : ''">
                            <input type="checkbox" class="checkbox mt-0.5" :checked="form.sections.indexOf(s.key) !== -1" :disabled="!canManage" @change="toggleSection(s.key)">
                            <span class="min-w-0"><span class="block text-sm font-medium text-ink" x-text="s.label"></span><span class="block text-xs text-muted" x-text="s.text"></span></span></label>
                    </template>
                </div>
            </fieldset>
            <p class="mt-2 text-sm text-danger" x-show="form.errors.sections" x-text="form.errors.sections" role="alert"></p>
        </x-crawls.panel>
    </div>

    <div class="space-y-6">
        <x-crawls.panel tone="success" icon="check-circle" :title="__('Ready to generate')" :subtitle="__('Reports are built in the background and kept for :days days.', ['days' => $rp['meta']['retention_days']])">
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('Sections') }}</dt><dd class="font-semibold text-ink" x-text="form.sections.length"></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('Period') }}</dt><dd class="text-right font-semibold text-ink" x-text="periodDays ? periodDays + ' ' + @js(__('days')) : '—'"></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('Being generated now') }}</dt><dd class="font-semibold text-ink" x-text="inFlight + ' / ' + data.meta.max_in_flight"></dd></div>
            </dl>
            <p class="mt-3 text-sm text-danger" x-show="form.errors.limit" x-text="form.errors.limit" role="alert"></p>
            <div class="mt-4 flex flex-wrap gap-2">
                <button type="submit" class="btn-primary" :disabled="!canManage || busy"><x-icon name="document" class="h-5 w-5" /><span x-text="busy ? @js(__('Queuing…')) : @js(__('Generate report'))"></span></button>
                <button type="button" class="btn-secondary" @click="openLive()"><x-icon name="eye" class="h-5 w-5" />{{ __('Preview layout') }}</button>
                <button type="button" class="btn-secondary" :disabled="!canManage" @click="resetForm()"><x-icon name="reset" class="h-5 w-5" />{{ __('Reset') }}</button>
            </div>
        </x-crawls.panel>
        <x-crawls.panel tone="info" icon="shield-check" :title="__('How reports are made')" :subtitle="__('The numbers come from the same place as the dashboard, so they always agree. The summary is written from fixed sentence templates, not by AI.')" />
    </div>
</form>
