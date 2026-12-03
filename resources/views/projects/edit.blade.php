<x-app-layout>
    <x-slot name="header"><x-page-header :title="$project->name.' — '.__('Settings')" :subtitle="$project->domain" icon="cog" /></x-slot>
    <div class="mx-auto max-w-2xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <section id="verification" class="card space-y-5 p-6 sm:p-8" aria-labelledby="verification-title">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="verification-title" class="text-lg font-bold text-ink">{{ __('Website verification') }}</h2>
                @if ($project->isVerified())
                    <x-badge color="success"><x-icon name="check-circle" class="h-4 w-4" />{{ __('Verified') }}</x-badge>
                @elseif ($project->status === \App\Enums\ProjectStatus::Unverified)
                    <x-badge color="danger"><x-icon name="exclamation" class="h-4 w-4" />{{ __('Verification lost') }}</x-badge>
                @else
                    <x-badge color="warning"><x-icon name="exclamation" class="h-4 w-4" />{{ __('Not verified') }}</x-badge>
                @endif
            </div>
            @if ($project->isVerified())
                <p class="text-sm text-muted">{{ __('Verified on :date using :method. We re-check the proof every month; keep it on your site.', ['date' => $project->verified_at->format('Y-m-d'), 'method' => strtolower($project->verification_method?->label() ?? '')]) }}</p>
            @else
                <p class="text-sm text-muted">{{ __('Prove that you own :domain so the crawler is only ever pointed at sites you control. Use either method, then press Verify now.', ['domain' => $project->domain]) }}</p>
            @endif

            <div class="space-y-5 text-sm">
                <div>
                    <h3 class="font-semibold text-ink">{{ __('Method 1 — meta tag') }}</h3>
                    <p class="mt-1 text-muted">{{ __('Add this line inside the <head> of your home page:') }}</p>
                    <pre class="mt-2 overflow-x-auto rounded-lg border border-line bg-canvas p-3 text-xs text-ink"><code>{{ \App\Services\Crawler\WebsiteVerifier::metaTag($project) }}</code></pre>
                </div>
                <div>
                    <h3 class="font-semibold text-ink">{{ __('Method 2 — verification file') }}</h3>
                    <p class="mt-1 text-muted">{{ __('Create a plain-text file at this address whose only content is the token:') }}</p>
                    <pre class="mt-2 overflow-x-auto rounded-lg border border-line bg-canvas p-3 text-xs text-ink"><code>{{ rtrim($project->base_url, '/') }}/{{ \App\Services\Crawler\WebsiteVerifier::fileName($project) }}</code></pre>
                    <p class="mt-1 text-muted">{{ __('Token') }}: <code class="rounded bg-canvas px-1.5 py-0.5 text-xs text-ink">{{ $project->verification_token }}</code></p>
                </div>
            </div>

            <form method="POST" action="{{ route('projects.verify', $project) }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <div>
                    <x-input-label for="method" :value="__('Check using')" />
                    <select id="method" name="method" class="input mt-1.5">
                        @foreach (\App\Enums\VerificationMethod::cases() as $m)
                            <option value="{{ $m->value }}" @selected(old('method', $project->verification_method?->value) === $m->value)>{{ $m === \App\Enums\VerificationMethod::MetaTag ? __('Meta tag') : __('Verification file') }}</option>
                        @endforeach
                    </select>
                    <x-input-error class="mt-2" :messages="$errors->get('method')" />
                </div>
                <x-primary-button>{{ $project->isVerified() ? __('Re-check now') : __('Verify now') }}</x-primary-button>
            </form>
        </section>

        <form method="POST" action="{{ route('projects.update', $project) }}" class="card space-y-6 p-6 sm:p-8">
            @csrf @method('PATCH')
            @include('projects._form')
            <div>
                <x-input-label for="auto_recrawl" :value="__('Automatic re-crawl')" />
                <select id="auto_recrawl" name="auto_recrawl" class="input mt-1.5">
                    @foreach (['off' => __('Off'), 'weekly' => __('Weekly'), 'monthly' => __('Monthly')] as $value => $label)
                        <option value="{{ $value }}" @selected(old('auto_recrawl', $project->autoRecrawl()) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="mt-1.5 text-xs text-muted">{{ __('Crawls the site again on a schedule (only while the website stays verified).') }}</p>
                <x-input-error class="mt-2" :messages="$errors->get('auto_recrawl')" />
            </div>
            <p class="alert flex items-start gap-2 text-xs" style="--badge-color: var(--color-warning)"><x-icon name="exclamation" class="h-4 w-4 shrink-0 text-warning" />{{ __('Changing the website domain removes the verification; you will need to verify the new domain.') }}</p>
            <x-primary-button>{{ __('Save settings') }}</x-primary-button>
        </form>

        <form method="POST" action="{{ route('projects.destroy', $project) }}" class="card space-y-4 border-danger p-6 sm:p-8">
            @csrf @method('DELETE')
            <h2 class="text-lg font-bold text-danger">{{ __('Delete project') }}</h2>
            <p class="text-sm text-muted">{{ __('This permanently deletes the project and all of its data. Type the project name to confirm.') }}</p>
            <div>
                <x-input-label for="confirm_name" :value="__('Project name')" />
                <x-text-input id="confirm_name" name="confirm_name" class="mt-1.5 block w-full" autocomplete="off" required />
                <x-input-error class="mt-2" :messages="$errors->get('confirm_name')" />
            </div>
            <x-danger-button>{{ __('Delete project') }}</x-danger-button>
        </form>
    </div>
</x-app-layout>
