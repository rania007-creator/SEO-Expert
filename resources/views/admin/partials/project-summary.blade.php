{{-- Platform-level summary of one project (page and modal). No project content: only what administration needs. --}}
<dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    <x-info-card :label="__('Owner')" icon="user" tone="info" :hint="$project->owner?->email">{{ $project->owner?->name }}</x-info-card>
    <x-info-card :label="__('Status')" icon="globe" :tone="$project->deactivated_at ? 'danger' : 'success'" :hint="$project->deactivated_at ? __('Inactive since :d', ['d' => $project->deactivated_at->format('d-M-Y')]) : null">{{ $project->deactivated_at ? __('Inactive') : \Illuminate\Support\Str::headline($project->status->value) }}</x-info-card>
    <x-info-card :label="__('Verification')" icon="shield-check" :tone="$project->verified_at ? 'success' : 'warning'" :hint="$project->verified_at?->format('d-M-Y')">{{ $project->verified_at ? __('Verified') : __('Not verified') }}</x-info-card>
    <x-info-card :label="__('Members')" icon="users" tone="info">{{ $project->memberships_count }}</x-info-card>
    <x-info-card :label="__('Latest crawl')" icon="search" tone="neutral" :hint="$crawl ? $crawl->created_at->format('d-M-Y, g:i a').' · '.$crawl->pages_crawled.' '.__('pages') : null">{{ $crawl ? \Illuminate\Support\Str::headline($crawl->status->value) : __('No crawl yet') }}</x-info-card>
    <x-info-card :label="__('Overall health score')" icon="chart" tone="success">{{ $crawl?->score?->overall ?? '—' }}</x-info-card>
    <x-info-card :label="__('Open issues')" icon="exclamation" tone="warning">{{ $openIssues ?? '—' }}</x-info-card>
    <x-info-card :label="__('Owner plan')" icon="table" tone="neutral">{{ $plan?->name ?? '—' }}</x-info-card>
    <x-info-card :label="__('Created')" icon="document" tone="neutral">{{ $project->created_at->format('d-M-Y') }}</x-info-card>
</dl>
