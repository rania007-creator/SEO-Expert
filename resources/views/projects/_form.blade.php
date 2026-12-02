@php($p = $project ?? null)
<div class="space-y-4">
    <div>
        <x-input-label for="name" :value="__('Project name')" />
        <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name', $p?->name)" required maxlength="120" />
        <x-input-error class="mt-2" :messages="$errors->get('name')" />
    </div>
    <div>
        <x-input-label for="website" :value="__('Website address')" />
        <x-text-input id="website" name="website" class="mt-1 block w-full" :value="old('website', $p?->base_url)" placeholder="https://example.com" required />
        <p class="mt-1 text-xs text-gray-500">{{ __('One project is one website. The domain is the part such as example.com; www and paths are ignored.') }}</p>
        <x-input-error class="mt-2" :messages="$errors->get('website')" />
    </div>
    <div>
        <x-input-label for="business_type" :value="__('Business type')" />
        <select id="business_type" name="business_type" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500" required>
            @foreach ($businessTypes as $type)
                <option value="{{ $type->value }}" @selected(old('business_type', $p?->business_type?->value) === $type->value)>{{ $type->label() }}</option>
            @endforeach
        </select>
        <x-input-error class="mt-2" :messages="$errors->get('business_type')" />
    </div>
    <div class="grid gap-4 sm:grid-cols-3">
        <div>
            <x-input-label for="industry" :value="__('Industry')" />
            <x-text-input id="industry" name="industry" class="mt-1 block w-full" :value="old('industry', $p?->industry)" maxlength="120" />
            <x-input-error class="mt-2" :messages="$errors->get('industry')" />
        </div>
        <div>
            <x-input-label for="country" :value="__('Target country (2 letters)')" />
            <x-text-input id="country" name="country" class="mt-1 block w-full uppercase" :value="old('country', $p?->country)" maxlength="2" placeholder="US" />
            <x-input-error class="mt-2" :messages="$errors->get('country')" />
        </div>
        <div>
            <x-input-label for="language" :value="__('Language')" />
            <x-text-input id="language" name="language" class="mt-1 block w-full" :value="old('language', $p?->language ?? 'en')" maxlength="10" />
            <x-input-error class="mt-2" :messages="$errors->get('language')" />
        </div>
    </div>
</div>
