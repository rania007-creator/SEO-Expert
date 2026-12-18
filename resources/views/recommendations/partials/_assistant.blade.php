{{-- Content assistant: brief form and the result written by the server (AI, or a template built from your own data). --}}
<div class="grid gap-6 lg:grid-cols-5">
    <div class="space-y-6 lg:col-span-2">
        <form class="card space-y-4 p-5 sm:p-6" @submit.prevent="generate()" novalidate>
            <div role="tablist" aria-label="{{ __('Content assistant mode') }}" class="flex flex-wrap gap-1 rounded-xl bg-canvas p-1">
                <template x-for="(l, k) in data.assistant.modes" :key="k"><button type="button" role="tab" :aria-selected="form.mode === k ? 'true' : 'false'" @click="setMode(k)"
                    class="rounded-lg px-3 py-1.5 text-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action" :class="form.mode === k ? 'bg-surface font-semibold text-ink shadow-card' : 'text-muted hover:text-ink'" x-text="l"></button></template></div>
            <div><h2 class="text-base font-semibold text-ink" x-text="isBrief ? @js(__('Content brief')) : data.assistant.modes[form.mode]"></h2>
                <p class="mt-1 text-sm text-muted" x-show="isBrief">{{ __('Describe the page. The assistant suggests a title, meta description, outline, questions and internal links.') }}</p>
                <p class="mt-1 text-sm text-muted" x-show="form.mode === 'article_ideas'">{{ __('Article ideas come from your open content gaps, keyword gaps and search opportunities. Leave the topic empty for all of them.') }}</p>
                <p class="mt-1 text-sm text-muted" x-show="form.mode === 'expansion'">{{ __('Sections and length to add to one of your pages, from competitor coverage and the searches the page already earns.') }}</p>
                <p class="mt-1 text-sm text-muted" x-show="form.mode === 'refresh'">{{ __('What to update on one of your pages: its open audit findings, declining searches and content gaps.') }}</p>
                <p class="mt-1 text-xs text-muted" x-show="!isBrief">{{ __('Built from your stored data with templates (no AI). Nothing is invented: when the data is not enough, you are told so.') }}</p></div>
            <div x-show="form.mode === 'article_ideas'"><label for="as-topic" class="mb-1.5 block text-sm font-medium text-ink">{{ __('Topic (optional)') }}</label>
                <input id="as-topic" type="text" class="input" x-model="form.topic" maxlength="80" autocomplete="off" placeholder="{{ __('e.g. running shoes') }}" :aria-invalid="formErrors.topic ? 'true' : 'false'" aria-describedby="as-topic-err">
                <p id="as-topic-err" class="mt-1 text-sm text-danger" x-show="formErrors.topic" x-text="formErrors.topic" role="alert"></p></div>
            <div x-show="isBrief"><label for="as-kw" class="mb-1.5 block text-sm font-medium text-ink">{{ __('Keyword or topic') }}</label>
                <input id="as-kw" type="text" class="input" x-model="form.keyword" maxlength="120" autocomplete="off" placeholder="{{ __('e.g. best trail running shoes for wide feet') }}" :aria-invalid="formErrors.keyword ? 'true' : 'false'" aria-describedby="as-kw-err">
                <p id="as-kw-err" class="mt-1 text-sm text-danger" x-show="formErrors.keyword" x-text="formErrors.keyword" role="alert"></p>
                <p class="mt-2 flex flex-wrap items-center gap-1.5 text-xs text-muted">{{ __('Try') }}:<template x-for="k in data.assistant.examples" :key="k"><button type="button" class="rounded-md border border-line px-2 py-1 text-ink transition hover:bg-canvas focus:outline-none focus-visible:ring-2 focus-visible:ring-action" @click="useExample(k)" x-text="k"></button></template></p></div>
            <div x-show="form.mode !== 'article_ideas'"><label for="as-url" class="mb-1.5 block text-sm font-medium text-ink" x-text="isBrief ? @js(__('Existing page (optional)')) : @js(__('Page address'))"></label>
                <input id="as-url" type="text" class="input" x-model="form.url" autocomplete="off" placeholder="/guides/trail-shoes" :aria-invalid="formErrors.url ? 'true' : 'false'" aria-describedby="as-url-err">
                <p id="as-url-err" class="mt-1 text-sm text-danger" x-show="formErrors.url" x-text="formErrors.url" role="alert"></p>
                <p class="mt-1 text-xs text-muted" x-show="isBrief">{{ __('Leave empty to plan a new page.') }}</p></div>
            <div x-show="isBrief" class="grid gap-4 sm:grid-cols-3 lg:grid-cols-1 xl:grid-cols-3">
                <div><label for="as-type" class="mb-1.5 block text-sm font-medium text-ink">{{ __('Content type') }}</label><select id="as-type" class="input" x-model="form.type"><template x-for="(l, k) in data.assistant.content_types" :key="k"><option :value="k" x-text="l"></option></template></select></div>
                <div><label for="as-tone" class="mb-1.5 block text-sm font-medium text-ink">{{ __('Tone') }}</label><select id="as-tone" class="input" x-model="form.tone"><template x-for="(l, k) in data.assistant.tones" :key="k"><option :value="k" x-text="l"></option></template></select></div>
                <div><label for="as-len" class="mb-1.5 block text-sm font-medium text-ink">{{ __('Length') }}</label><select id="as-len" class="input" x-model="form.length"><template x-for="(l, k) in data.assistant.lengths" :key="k"><option :value="k" x-text="l"></option></template></select></div>
            </div>
            <p class="rounded-xl border border-line bg-canvas p-3 text-sm text-muted" x-show="genBlockedReason" x-text="genBlockedReason" role="status"></p>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-xs text-muted" x-show="isBrief"><span x-text="remaining"></span> {{ __('AI requests left today') }}</p><span x-show="!isBrief"></span>
                <span class="flex gap-2"><button type="button" class="btn-secondary" @click="clearResult()" :disabled="busy">{{ __('Clear') }}</button>
                    <button type="submit" class="btn-primary" :disabled="!canGenerate || busy"><span x-show="!busy" x-text="isBrief ? @js(__('Generate brief')) : @js(__('Generate suggestions'))"></span><span x-show="busy" x-cloak>{{ __('Working…') }}</span></button></span>
            </div>
        </form>

        <div class="card p-5 sm:p-6" x-show="history.length" x-cloak>
            <h3 class="text-sm font-semibold text-ink">{{ __('Recent results') }}</h3>
            <ul class="mt-3 space-y-2">
                <template x-for="h in history" :key="h.id">
                    <li><button type="button" class="flex w-full items-center justify-between gap-3 rounded-xl border border-line px-3 py-2 text-left text-sm transition hover:bg-canvas focus:outline-none focus-visible:ring-2 focus-visible:ring-action" @click="result = h.snapshot">
                        <span class="min-w-0 break-words text-ink" x-text="h.keyword"></span><span class="shrink-0 text-xs text-muted" x-text="h.type + ' · ' + h.at"></span></button></li>
                </template>
            </ul>
            <p class="mt-2 text-xs text-muted">{{ __('Kept in this browser tab only.') }}</p>
        </div>
    </div>

    <div class="lg:col-span-3">
        {{-- Placeholder --}}
        <div x-show="!result && !busy" class="card flex min-h-[18rem] flex-col items-center justify-center gap-3 p-8 text-center">
            <span class="tint-icon flex h-12 w-12 items-center justify-center rounded-xl"><x-icon name="pencil" class="h-6 w-6" /></span>
            <h2 class="text-base font-semibold text-ink">{{ __('Your brief will appear here') }}</h2>
            <p class="max-w-md text-sm text-muted">{{ __('Fill in the form and choose Generate brief. It uses your keyword figures, content gaps, competitor pages and your real pages for internal links.') }}</p>
        </div>
        {{-- Busy --}}
        <div x-show="busy" x-cloak class="card flex min-h-[18rem] flex-col items-center justify-center gap-3 p-8 text-center" role="status" aria-live="polite">
            <span class="h-8 w-8 animate-spin rounded-full border-2 border-line border-t-action" aria-hidden="true"></span>
            <p class="text-sm text-muted">{{ __('Writing the brief…') }}</p>
        </div>
        {{-- Result --}}
        <template x-if="result && !busy && result.items">
            <article class="card space-y-5 p-5 sm:p-6" aria-live="polite">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0"><h2 class="break-words text-base font-semibold text-ink" x-text="result.mode_label + (result.keyword ? ': ' + result.keyword : '')"></h2>
                        <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted"><span class="badge badge-neutral">{{ __('Template (no AI)') }}</span><span x-show="result.items.length" x-text="result.items.length + ' ' + @js(__('suggestions'))"></span></p></div>
                    <span class="flex gap-2" x-show="result.items.length"><button type="button" class="btn-secondary" @click="copyResult()"><x-icon name="document" class="h-5 w-5" />{{ __('Copy') }}</button>
                        <button type="button" class="btn-primary" x-show="canEdit && result.id" :disabled="result.status === 'accepted' || pending" @click="saveBrief()" x-text="result.status === 'accepted' ? @js(__('Saved')) : @js(__('Save'))"></button></span></div>
                <div class="rounded-xl border border-line bg-canvas p-4 text-sm text-muted" x-show="result.insufficient" role="status"><p class="font-medium text-ink">{{ __('Not enough data') }}</p><p class="mt-1" x-text="result.message"></p></div>
                <p class="text-xs text-muted" x-show="result.based_on && result.based_on.length"><span class="font-semibold text-ink">{{ __('Based on') }}:</span> <span x-text="result.based_on.join(' · ')"></span></p>
                <ol class="space-y-3"><template x-for="(it, i) in result.items" :key="i"><li class="space-y-2 rounded-xl border border-line p-3">
                    <label class="sr-only" :for="'it-t-' + i">{{ __('Title') }}</label>
                    <input :id="'it-t-' + i" type="text" class="input font-medium" maxlength="200" x-model="it.title" :disabled="!canEdit" :aria-invalid="itemErrors['items.' + i + '.title'] ? 'true' : 'false'">
                    <p class="text-sm text-danger" x-show="itemErrors['items.' + i + '.title']" x-text="itemErrors['items.' + i + '.title']" role="alert"></p>
                    <label class="sr-only" :for="'it-x-' + i">{{ __('Details') }}</label>
                    <textarea :id="'it-x-' + i" class="input min-h-[4rem] text-sm" rows="3" maxlength="800" x-model="it.text" :disabled="!canEdit"></textarea>
                    <p class="text-sm text-danger" x-show="itemErrors['items.' + i + '.text']" x-text="itemErrors['items.' + i + '.text']" role="alert"></p>
                    <p class="text-xs text-muted" x-show="it.why" x-text="it.why"></p></li></template></ol>
                <p class="text-xs text-muted" x-show="result.items.length">{{ __('These are drafts built from your own data. Review and edit them before you use them. Nothing here changes your website.') }}</p>
            </article>
        </template>
        <template x-if="result && !busy && !result.items">
            <article class="card space-y-5 p-5 sm:p-6" aria-live="polite">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0"><h2 class="break-words text-base font-semibold text-ink" x-text="result.keyword"></h2>
                        <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted"><span class="badge" :class="result.source === 'ai' ? 'badge-info' : 'badge-neutral'" x-text="result.source === 'ai' ? @js(__('AI suggestion')) : @js(__('Template (no AI)'))"></span><span x-text="result.type_label"></span><span aria-hidden="true">·</span><span x-text="result.tone_label"></span><span aria-hidden="true">·</span><span x-text="'~' + nf(result.words) + ' ' + @js(__('words'))"></span><template x-if="result.url"><span class="break-all" x-text="'· ' + result.url"></span></template></p></div>
                    <span class="flex gap-2"><button type="button" class="btn-secondary" @click="copyResult()"><x-icon name="document" class="h-5 w-5" />{{ __('Copy brief') }}</button>
                        <button type="button" class="btn-primary" x-show="canEdit && result.id" :disabled="result.status === 'accepted'" @click="saveBrief()" x-text="result.status === 'accepted' ? @js(__('Saved')) : @js(__('Save brief'))"></button></span>
                </div>
                <p class="rounded-xl border border-line bg-canvas p-3 text-sm text-muted" x-show="result.notice" x-text="result.notice" role="status"></p>
                <p class="text-xs text-muted" x-show="result.based_on && result.based_on.length"><span class="font-semibold text-ink">{{ __('Based on') }}:</span> <span x-text="result.based_on.join(' · ')"></span></p>
                <dl class="grid gap-3">
                    <div class="rounded-xl border border-line p-3"><dt class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Title tag') }}<span class="normal-case tracking-normal tabular-nums" :class="result.title.length > 60 ? 'text-danger' : ''" x-text="result.title.length + ' / 60'"></span></dt><dd class="mt-1 break-words text-ink" x-text="result.title"></dd></div>
                    <div class="rounded-xl border border-line p-3"><dt class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Meta description') }}<span class="normal-case tracking-normal tabular-nums" :class="result.meta.length > 160 ? 'text-danger' : ''" x-text="result.meta.length + ' / 160'"></span></dt><dd class="mt-1 break-words text-ink" x-text="result.meta"></dd></div>
                    <div class="rounded-xl border border-line p-3"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">H1</dt><dd class="mt-1 break-words text-ink" x-text="result.h1"></dd></div>
                </dl>
                <div><h3 class="mb-2 text-sm font-semibold text-ink">{{ __('Suggested outline') }}</h3>
                    <ol class="space-y-3"><template x-for="(o, i) in result.outline" :key="o.h2"><li class="rounded-xl border border-line p-3"><p class="break-words font-medium text-ink"><span class="text-muted">H2</span> <span x-text="o.h2"></span></p>
                        <ul class="mt-1 list-inside list-disc text-sm text-muted"><template x-for="p in o.points" :key="p"><li x-text="p"></li></template></ul></li></template></ol></div>
                <div><h3 class="mb-2 text-sm font-semibold text-ink">{{ __('Questions to answer (FAQ)') }}</h3>
                    <ul class="list-inside list-disc space-y-1 text-sm text-ink"><template x-for="q in result.faqs" :key="q"><li class="break-words" x-text="q"></li></template></ul></div>
                <div><h3 class="mb-2 text-sm font-semibold text-ink">{{ __('Internal links to add') }}</h3>
                    <ul class="space-y-1.5 text-sm"><template x-for="l in result.links" :key="l.url"><li class="flex items-center justify-between gap-2 rounded-lg border border-line px-3 py-2"><span class="break-words text-ink" x-text="l.title"></span><span class="break-all text-xs text-muted" x-text="l.url"></span></li></template></ul></div>
                <div><h3 class="mb-2 text-sm font-semibold text-ink">{{ __('Quality checks') }}</h3>
                    <ul class="space-y-1.5 text-sm"><template x-for="c in result.checks" :key="c.text"><li class="flex items-start gap-2"><span class="badge shrink-0" :class="c.ok ? 'badge-success' : 'badge-danger'" x-text="c.ok ? @js(__('Pass')) : @js(__('Check'))"></span><span class="text-ink" x-text="c.text"></span></li></template></ul></div>
                <p class="text-xs text-muted">{{ __('AI output is a draft: review facts, tone and claims before publishing. Nothing here changes your website.') }}</p>
            </article>
        </template>
    </div>
</div>
