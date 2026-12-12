{{-- Activity: the latest status changes of all actions (the status history the backend will keep). Sample data only. --}}
<x-crawls.panel tone="neutral" icon="document" :title="__('Recent Activity')" :subtitle="__('Every status change is recorded with who did it and when. In the real module each one also writes an audit-log event.')">
    <ol class="divide-y divide-line">
        <template x-for="(h, i) in activity" :key="h.id + h.status + h.at + i">
            <li class="flex flex-wrap items-start justify-between gap-2 py-3">
                <div class="min-w-0"><button type="button" class="break-words text-left font-medium text-ink hover:underline" @click="detailId = h.id" x-text="h.title"></button>
                    <p class="mt-0.5 text-xs text-muted"><span x-text="h.by"></span> · <span x-text="fmt(h.at)"></span><span x-show="h.note"> · <span x-text="h.note"></span></span></p></div>
                <span class="badge" :class="statusTone(h.status)" x-text="label('statuses', h.status)"></span>
            </li>
        </template>
        <li class="py-6 text-center text-muted" x-show="activity.length === 0">{{ __('No activity yet.') }}</li>
    </ol>
</x-crawls.panel>
