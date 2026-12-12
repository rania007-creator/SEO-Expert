{{-- Approval rules: display only in the MVP (guide M9.10). Nothing here can be changed. Sample data only. --}}
<div class="space-y-6">
    <div class="grid gap-6 lg:grid-cols-2">
        <x-crawls.panel tone="success" icon="lock" :title="__('Approval Is Always Required')" :subtitle="__('Every action, including low-risk ones, needs a person to approve it before it can run.')">
            <label class="flex flex-wrap items-center gap-3 text-sm text-ink"><input type="checkbox" class="checkbox" checked disabled aria-describedby="appr-help">{{ __('Require approval for low-risk actions') }}<span class="badge badge-neutral">{{ __('Fixed: on') }}</span></label>
            <p id="appr-help" class="mt-3 text-xs text-muted">{{ __('Automatic approval rules are a later extension. They will never apply to high-risk actions.') }}</p>
        </x-crawls.panel>
        <x-crawls.panel tone="warning" icon="shield-check" :title="__('High-Risk Changes')" :subtitle="__('Redirects and indexing changes can hide pages from search. They get extra protection.')">
            <ul class="list-inside list-disc space-y-1.5 text-sm text-ink">
                <li>{{ __('A second screen shows exactly what will change.') }}</li>
                <li>{{ __('You must type CONFIRM to approve.') }}</li>
                <li>{{ __('They can never be approved in bulk.') }}</li>
                <li>{{ __('The confirmation is stored and written to the audit log.') }}</li>
            </ul>
        </x-crawls.panel>
    </div>
    <x-crawls.panel tone="info" icon="table" :title="__('Risk by Action Type')" :subtitle="__('The risk level comes from this fixed list. The AI cannot change it.')">
        <div class="table-scroll overflow-y-hidden"><table class="w-full text-sm">
            <thead class="table-head"><tr><th scope="col" class="px-3 py-3 text-left">{{ __('Action type') }}</th><th scope="col" class="px-3 py-3 text-left">{{ __('Risk') }}</th></tr></thead>
            <tbody><template x-for="(t, k) in data.types" :key="k"><tr class="table-row"><td class="px-3 py-3 text-ink" x-text="t.label"></td><td class="px-3 py-3"><span class="badge" :class="riskTone(t.risk)" x-text="label('risks', t.risk)"></span></td></tr></template></tbody>
        </table></div>
    </x-crawls.panel>
    <div class="grid gap-6 lg:grid-cols-2">
        <x-crawls.panel tone="neutral" icon="cog" :title="__('Limits')">
            <dl class="grid grid-cols-2 gap-3 text-sm">
                <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Latest schedule date') }}</dt><dd class="mt-1 font-bold text-ink" x-text="data.meta.max_schedule_days + ' ' + @js(__('days from now'))"></dd></div>
                <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Retries per action') }}</dt><dd class="mt-1 font-bold text-ink" x-text="data.meta.max_attempts"></dd></div>
            </dl>
        </x-crawls.panel>
        <x-crawls.panel tone="neutral" icon="document" :title="__('What Is Written to the Audit Log')" :subtitle="__('Planned events (not recorded in this preview).')">
            <ul class="flex flex-wrap gap-2"><template x-for="e in data.audit_events" :key="e"><li><code class="rounded-md border border-line bg-canvas px-2 py-1 text-xs text-ink" x-text="e"></code></li></template></ul>
        </x-crawls.panel>
    </div>
</div>
