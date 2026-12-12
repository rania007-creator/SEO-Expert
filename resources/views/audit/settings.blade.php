<x-app-layout>
    <x-slot name="header"><x-page-header :title="__('Audit Settings')" :subtitle="$project->domain" icon="cog" /></x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <x-audit.tabs :project="$project" />

        {{-- Every field is checked in the browser before sending (digits only, digit count, range) and again on the server. --}}
        <form method="POST" action="{{ route('audit.settings.update', $project) }}" novalidate
              @submit="const bad = [...$el.querySelectorAll('[data-number-field]')].filter((f) => { const d = Alpine.$data(f); d.check(); return d.error !== ''; }); if (bad.length) { $event.preventDefault(); bad[0].querySelector('input').focus(); }">
            @csrf @method('PATCH')
            <x-crawls.panel tone="info" icon="cog" :title="__('Thresholds')" :subtitle="__('Change the limits the audit uses for this website. Leave a field empty to use the default. Changes apply to the next audit; run the audit again to apply them to an existing crawl.')">
                <div class="grid items-start gap-x-5 gap-y-4 sm:grid-cols-2">
                    @foreach ($fields as $key => [$min, $max, $label, $unit])
                        @php($digits = strlen((string) $max))
                        <div data-number-field
                             x-data="{
                                 value: @js((string) old($key, $overrides[$key] ?? '')),
                                 error: @js((string) $errors->first($key)),
                                 check() {
                                     if (this.value === '') { this.error = ''; return; }
                                     if (! /^[0-9]+$/.test(this.value)) { this.error = @js(__('Use whole numbers only: digits without spaces, commas, decimals or letters.')); return; }
                                     const n = parseInt(this.value, 10);
                                     this.error = (n < {{ $min }} || n > {{ $max }}) ? @js(__('Enter a value between :min and :max.', ['min' => $min, 'max' => $max])) : '';
                                 },
                             }">
                            <x-input-label :for="$key" :value="__($label)" />
                            <input id="{{ $key }}" name="{{ $key }}" type="text" inputmode="numeric" autocomplete="off" maxlength="{{ $digits }}"
                                   value="{{ old($key, $overrides[$key] ?? '') }}" class="input mt-1.5" x-model="value" @input="check()" @blur="check()"
                                   @beforeinput="if ($event.inputType === 'insertText' && /\D/.test($event.data ?? '')) $event.preventDefault()"
                                   :aria-invalid="error !== '' ? 'true' : 'false'" aria-describedby="{{ $key }}-help {{ $key }}-error"
                                   placeholder="{{ __('Default: :v', ['v' => $defaults[$key]]) }}">
                            <p id="{{ $key }}-help" class="mt-1 text-xs text-muted">{{ __(':min to :max :unit. Default :v.', ['min' => $min, 'max' => $max, 'unit' => __($unit), 'v' => $defaults[$key]]) }}</p>
                            {{-- A fixed one-line slot, so an error appearing or going away does not move the fields below. --}}
                            <p id="{{ $key }}-error" class="mt-1 min-h-5 text-sm font-medium text-danger" role="alert" x-text="error">{{ $errors->first($key) }}</p>
                        </div>
                    @endforeach
                </div>
                <x-primary-button class="mt-4">{{ __('Save settings') }}</x-primary-button>
            </x-crawls.panel>
        </form>

        {{-- Target keywords of the website (guide M4.1). A keyword applies to the pages whose address contains it; a page can have its own keyword on the On-Page tab. --}}
        <form method="POST" action="{{ route('audit.keywords.update', $project) }}">
            @csrf @method('PATCH')
            <x-crawls.panel tone="success" icon="search" :title="__('Target Keywords')" :subtitle="__('The search terms your website should rank for, one per line. The audit checks that a page whose address contains a keyword also uses it in its title and main heading.')">
                <label for="keywords" class="sr-only">{{ __('Target keywords') }}</label>
                <textarea id="keywords" name="keywords" rows="6" maxlength="10000" class="input w-full" aria-describedby="keywords-help keywords-error" placeholder="{{ __("web design
seo audit") }}">{{ old('keywords', implode("
", $keywords)) }}</textarea>
                <p id="keywords-help" class="mt-1 text-xs text-muted">{{ __('Up to :n keywords, 120 characters each.', ['n' => $maxKeywords]) }}</p>
                <p id="keywords-error" class="mt-1 min-h-5 text-sm font-medium text-danger" role="alert">{{ $errors->first('keywords') }}</p>
                <x-primary-button class="mt-2">{{ __('Save keywords') }}</x-primary-button>
            </x-crawls.panel>
        </form>
    </div>
</x-app-layout>
