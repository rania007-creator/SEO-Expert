{{-- Scheduled reports: weekly or monthly (reports:run-scheduled, every five minutes), emailed as a LINK to the chosen members who opted in. --}}
<div class="space-y-6">
    <x-crawls.panel tone="info" icon="bell" :title="__('Scheduled reports')" :subtitle="__('A report is generated automatically and members who chose to receive it get a link by email, never the file itself.')">
        <label class="flex items-start gap-3 rounded-xl border border-line bg-canvas p-3 text-sm text-ink"><input type="checkbox" class="checkbox mt-0.5" :checked="optedIn" @change="setOptIn($event.target.checked)">
            <span><span class="font-medium">{{ __('E-mail me when a scheduled report of this project is ready') }}</span><span class="block text-xs text-muted">{{ __('Your own choice. A schedule only e-mails members who chose this.') }}</span></span></label>
        <p class="mt-2 text-sm text-warning" x-show="!canManage">{{ __('Only the project owner and SEO managers can change schedules.') }}</p>
        <button type="button" class="btn-primary mt-4" :disabled="!canManage" @click="openSched()" x-show="!schedOpen"><x-icon name="plus" class="h-5 w-5" />{{ __('New schedule') }}</button>
    </x-crawls.panel>

    <form x-show="schedOpen" x-cloak @submit.prevent="saveSched()" novalidate class="card space-y-4 p-5" aria-labelledby="sc-heading">
        <h2 id="sc-heading" class="text-base font-semibold text-ink">{{ __('New schedule') }}</h2>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="sm:col-span-2"><label for="sc-title" class="mb-1 block text-sm font-medium text-ink">{{ __('Name') }}</label><input id="sc-title" type="text" class="input" x-model="schedForm.title" maxlength="120" :aria-invalid="!!schedForm.errors.title">
                <p class="mt-1 text-sm text-danger" x-show="schedForm.errors.title" x-text="schedForm.errors.title" role="alert"></p></div>
            <div><label for="sc-freq" class="mb-1 block text-sm font-medium text-ink">{{ __('Repeats') }}</label>
                <select id="sc-freq" class="input" x-model="schedForm.frequency" @change="schedForm.day = schedForm.frequency === 'weekly' ? 'monday' : '1'"><option value="weekly">{{ __('Every week') }}</option><option value="monthly">{{ __('Every month') }}</option></select></div>
            <div><label for="sc-time" class="mb-1 block text-sm font-medium text-ink">{{ __('At (UTC)') }}</label><input id="sc-time" type="time" class="input" x-model="schedForm.time" :aria-invalid="!!schedForm.errors.time">
                <p class="mt-1 text-sm text-danger" x-show="schedForm.errors.time" x-text="schedForm.errors.time" role="alert"></p></div>
            <div x-show="schedForm.frequency === 'weekly'"><label for="sc-day" class="mb-1 block text-sm font-medium text-ink">{{ __('Day of the week') }}</label>
                <select id="sc-day" class="input" x-model="schedForm.day">@foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $day)<option value="{{ $day }}">{{ __(ucfirst($day)) }}</option>@endforeach</select></div>
            <div x-show="schedForm.frequency === 'monthly'"><label for="sc-dom" class="mb-1 block text-sm font-medium text-ink">{{ __('Day of the month (1–28)') }}</label><input id="sc-dom" type="number" min="1" max="28" class="input" x-model="schedForm.day" :aria-invalid="!!schedForm.errors.day">
                <p class="mt-1 text-sm text-danger" x-show="schedForm.errors.day" x-text="schedForm.errors.day" role="alert"></p></div>
        </div>
        <fieldset><legend class="mb-2 text-sm font-medium text-ink">{{ __('Sections') }}</legend>
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3"><template x-for="s in data.sections" :key="s.key"><label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" class="checkbox" :checked="schedForm.sections.indexOf(s.key) !== -1" @change="toggleSchedSection(s.key)"><span x-text="s.label"></span></label></template></div>
            <p class="mt-1 text-sm text-danger" x-show="schedForm.errors.sections" x-text="schedForm.errors.sections" role="alert"></p></fieldset>
        <fieldset><legend class="mb-2 text-sm font-medium text-ink">{{ __('Send the link to') }}</legend>
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4"><template x-for="m in data.members" :key="m.id"><label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" class="checkbox" :checked="schedForm.recipients.indexOf(m.id) !== -1" @change="toggleRecipient(m.id)"><span><span x-text="m.name"></span> <span class="text-xs text-muted" x-text="'· ' + m.role + (m.opted_in ? '' : ' · ' + @js(__('not opted in')))"></span></span></label></template></div>
            <p class="mt-1 text-xs text-muted">{{ __('Only members who chose to receive scheduled reports get the e-mail. Each member decides that for themselves on this page.') }}</p>
            <p class="mt-1 text-sm text-danger" x-show="schedForm.errors.recipients" x-text="schedForm.errors.recipients" role="alert"></p></fieldset>
        <div class="flex flex-wrap justify-end gap-2"><button type="button" class="btn-secondary" @click="schedOpen = false">{{ __('Cancel') }}</button><button type="submit" class="btn-primary" :disabled="schedForm.busy">{{ __('Save schedule') }}</button></div>
    </form>

    <div class="card overflow-hidden">
        <div class="table-scroll">
            <table class="w-full text-sm"><caption class="sr-only">{{ __('Scheduled reports') }}</caption>
                <thead class="table-head"><tr><th scope="col" class="px-4 py-3">{{ __('Schedule') }}</th><th scope="col" class="hidden px-3 py-3 md:table-cell">{{ __('Sections') }}</th><th scope="col" class="hidden px-3 py-3 lg:table-cell">{{ __('Recipients') }}</th><th scope="col" class="px-3 py-3">{{ __('Next run') }}</th><th scope="col" class="w-20 px-3 py-3 text-right">{{ __('Actions') }}</th></tr></thead>
                <tbody><template x-for="s in schedRows" :key="s.id"><tr class="table-row align-top">
                    <td class="px-4 py-3"><p class="font-medium text-ink" x-text="s.title"></p><p class="text-xs text-muted" x-text="dayLabel(s) + ' · ' + s.time + ' UTC'"></p></td>
                    <td class="hidden px-3 py-3 text-muted md:table-cell" x-text="s.sections.length + ' ' + @js(__('sections'))"></td>
                    <td class="hidden px-3 py-3 text-muted lg:table-cell" x-text="s.recipients.map(function (id) { return member(id); }).join(', ')"></td>
                    <td class="px-3 py-3"><span class="badge" :class="s.active ? 'badge-success' : 'badge-neutral'" x-text="s.active ? @js(__('Active')) : @js(__('Paused'))"></span><p class="mt-1 text-xs text-muted" x-show="s.next" x-text="fmtAt(s.next)"></p></td>
                    <td class="px-3 py-3 text-right"><button type="button" class="rounded-lg p-1.5 text-muted hover:bg-canvas hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" :aria-label="@js(__('Actions for')) + ' ' + s.title" aria-haspopup="menu" :aria-expanded="menu.open && menu.kind === 'schedule' && menu.id === s.id" @click="openMenu($event, 'schedule', s.id)"><x-icon name="dots" class="h-5 w-5" /></button></td></tr></template></tbody></table>
        </div>
        <div class="px-5 py-10 text-center" x-show="schedRows.length === 0"><p class="font-medium text-ink">{{ __('No schedules yet') }}</p><p class="mt-1 text-sm text-muted">{{ __('Create one to get a report on a regular day without remembering to.') }}</p></div>
    </div>
</div>
