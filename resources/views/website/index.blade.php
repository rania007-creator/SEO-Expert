{{-- Module 10: website connection. Every member sees the status; only the owner sees the form. Secrets are never shown again. --}}
<x-app-layout>
    <x-slot name="header"><x-page-header :title="$project->name.' — '.__('Website')" :subtitle="$project->domain" icon="globe" /></x-slot>

    <div class="mx-auto max-w-5xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        @include('website._tabs')

        @if ($result)
            <x-crawls.panel :tone="$result['ok'] ? 'success' : 'danger'" :icon="$result['ok'] ? 'check-circle' : 'exclamation'" :title="$result['ok'] ? __('Connection test passed') : __('Connection test failed')" :subtitle="$result['message']">
                @if (! empty($result['hints']))
                    <ul class="list-disc space-y-1 pl-5 text-muted">@foreach ($result['hints'] as $hint)<li>{{ $hint }}</li>@endforeach</ul>
                @endif
            </x-crawls.panel>
        @endif

        @if ($integration)
            @php $meta = (array) $integration->meta; $connected = $integration->status === \App\Enums\IntegrationStatus::Connected; @endphp
            <section class="card space-y-4 p-6" aria-labelledby="status-title">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="status-title" class="text-lg font-bold text-ink">{{ $integration->provider === \App\Enums\IntegrationProvider::Wordpress ? __('WordPress') : __('Custom website API') }}</h2>
                    <x-badge :color="$connected ? 'success' : 'danger'">{{ $connected ? __('Connected') : __('Connection problem') }}</x-badge>
                </div>
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-muted">{{ __('Address') }}</dt><dd class="break-all text-ink">{{ $integration->property_identifier }}</dd></div>
                    @if ($integration->external_account)<div><dt class="text-muted">{{ __('WordPress user') }}</dt><dd class="text-ink">{{ $integration->external_account }}</dd></div>@endif
                    @if (! empty($meta['site_name']))<div><dt class="text-muted">{{ __('Website name') }}</dt><dd class="text-ink">{{ $meta['site_name'] }}</dd></div>@endif
                    @if (isset($meta['plugin']))<div><dt class="text-muted">{{ __('SEO plugin') }}</dt><dd class="text-ink">{{ ['yoast' => 'Yoast SEO', 'rankmath' => 'Rank Math', 'aioseo' => 'All in One SEO', 'none' => __('None found')][$meta['plugin']] ?? $meta['plugin'] }}@if (array_key_exists('helper', $meta)) · {{ $meta['helper'] ? __('helper plugin installed') : __('helper plugin missing') }}@endif</dd></div>@endif
                    <div><dt class="text-muted">{{ __('Last tested') }}</dt><dd class="text-ink">{{ isset($meta['tested_at']) ? \Illuminate\Support\Carbon::parse($meta['tested_at'])->diffForHumans() : __('never') }}</dd></div>
                    @if ($integration->last_error)<div class="sm:col-span-2"><dt class="text-muted">{{ __('Last problem') }}</dt><dd class="text-danger">{{ $integration->last_error }}</dd></div>@endif
                </dl>
                <p class="text-xs text-muted">{{ __('The login details are stored encrypted and are never shown again.') }}</p>
                @if ($canAdminister)
                    <div class="flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('website.test', $project) }}">@csrf<button type="submit" class="btn-secondary">{{ __('Test connection') }}</button></form>
                        <form method="POST" action="{{ route('website.disconnect', $project) }}" onsubmit="return confirm(@js(__('Disconnect the website? Its login details are deleted; nothing is changed on the website.')))">@csrf @method('DELETE')<button type="submit" class="btn-danger">{{ __('Disconnect') }}</button></form>
                    </div>
                @endif
            </section>

            <section class="card overflow-hidden" aria-labelledby="types-title">
                <h2 id="types-title" class="px-6 pt-6 text-lg font-bold text-ink">{{ __('What can be applied automatically') }}</h2>
                <p class="px-6 pt-1 text-sm text-muted">{{ __('Everything else stays a manual task with instructions in the Action Center.') }}</p>
                <div class="table-scroll mt-4 border-t border-line">
                    <table class="min-w-full text-sm">
                        <thead class="table-head"><tr><th scope="col" class="px-5 py-3 text-left">{{ __('Change') }}</th><th scope="col" class="px-5 py-3 text-left">{{ __('Status') }}</th></tr></thead>
                        <tbody>
                            @foreach ($types as $t)
                                <tr class="table-row"><td class="px-5 py-3 text-ink">{{ $t['label'] }}</td><td class="px-5 py-3">@if ($t['reason'] === null)<x-badge color="success">{{ __('Automatic') }}</x-badge>@else<span class="text-muted">{{ $t['reason'] }}</span>@endif</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @else
            <x-crawls.panel tone="info" icon="link" :title="__('No website connected')" :subtitle="__('Approved actions wait in the Action Center until a website is connected. Nothing is ever changed without an approval.')" />
        @endif

        @if ($canAdminister)
            <section class="card space-y-5 p-6" aria-labelledby="connect-title" x-data="{ provider: @js(old('provider', $integration?->provider?->value ?? 'wordpress')) }">
                <div>
                    <h2 id="connect-title" class="text-lg font-bold text-ink">{{ $integration ? __('Replace the connection') : __('Connect your website') }}</h2>
                    <p class="mt-1 text-sm text-muted">{{ __('The details are tested first and only saved when the test passes. One website connection per project.') }}</p>
                </div>
                <form method="POST" action="{{ route('website.connect', $project) }}" class="space-y-4">
                    @csrf
                    <fieldset>
                        <legend class="text-sm font-semibold text-ink">{{ __('Website type') }}</legend>
                        <div class="mt-2 flex flex-wrap gap-4 text-sm">
                            <label class="flex items-center gap-2"><input type="radio" name="provider" value="wordpress" x-model="provider"> {{ __('WordPress') }}</label>
                            <label class="flex items-center gap-2"><input type="radio" name="provider" value="custom_api" x-model="provider"> {{ __('Custom website API') }}</label>
                        </div>
                        <x-input-error class="mt-2" :messages="$errors->get('provider')" />
                    </fieldset>
                    <div>
                        <x-input-label for="address" :value="__('Address')" />
                        <x-text-input id="address" name="address" type="url" class="mt-1.5 block w-full" :value="old('address', 'https://'.$project->domain)" required />
                        <p class="mt-1 text-xs text-muted" x-show="provider === 'wordpress'">{{ __('The WordPress site address, for example https://:d', ['d' => $project->domain]) }}</p>
                        <p class="mt-1 text-xs text-muted" x-show="provider === 'custom_api'">{{ __('The base address of the API, for example https://:d/seo-expert/v1 (see docs/CUSTOM_API.md).', ['d' => $project->domain]) }}</p>
                        <x-input-error class="mt-2" :messages="$errors->get('address')" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2" x-show="provider === 'wordpress'">
                        <div>
                            <x-input-label for="username" :value="__('WordPress user name')" />
                            <x-text-input id="username" name="username" type="text" class="mt-1.5 block w-full" :value="old('username')" autocomplete="off" />
                            <x-input-error class="mt-2" :messages="$errors->get('username')" />
                        </div>
                        <div>
                            <x-input-label for="password" :value="__('Application Password')" />
                            <x-text-input id="password" name="password" type="password" class="mt-1.5 block w-full" autocomplete="new-password" />
                            <p class="mt-1 text-xs text-muted">{{ __('Users → Profile → Application Passwords. Use a user with the Editor role.') }}</p>
                            <x-input-error class="mt-2" :messages="$errors->get('password')" />
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2" x-show="provider === 'custom_api'">
                        <div>
                            <x-input-label for="token" :value="__('API token')" />
                            <x-text-input id="token" name="token" type="password" class="mt-1.5 block w-full" autocomplete="new-password" />
                            <p class="mt-1 text-xs text-muted">{{ __('At least :n characters.', ['n' => config('website_execution.custom_api_min_token_length', 32)]) }}</p>
                            <x-input-error class="mt-2" :messages="$errors->get('token')" />
                        </div>
                        <div>
                            <x-input-label for="secret" :value="__('Signing secret (optional)')" />
                            <x-text-input id="secret" name="secret" type="password" class="mt-1.5 block w-full" autocomplete="new-password" />
                            <p class="mt-1 text-xs text-muted">{{ __('When set, every request is signed (HMAC-SHA256).') }}</p>
                            <x-input-error class="mt-2" :messages="$errors->get('secret')" />
                        </div>
                    </div>
                    <x-primary-button>{{ __('Test and connect') }}</x-primary-button>
                </form>
            </section>
        @endif
    </div>
</x-app-layout>
