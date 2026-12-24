{{-- Module 11: the signed-in member's own alert notification settings for this project. --}}
<x-app-layout>
    <x-slot name="header"><x-page-header :title="__('Notification settings')" :subtitle="$project->name.' · '.$project->domain" icon="cog">
        <a href="{{ route('alerts.index', $project) }}" class="btn-secondary"><x-icon name="arrow-left" class="h-5 w-5" />{{ __('Alerts') }}</a>
    </x-page-header></x-slot>

    <div class="mx-auto max-w-3xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <x-crawls.panel tone="info" icon="mail" :title="__('Your settings only')"
            :subtitle="__('These choices apply to you in this project. Without a choice you get every alert in the app, and owners and SEO managers also get critical alerts by e-mail. E-mails contain the title, a short message and a link, nothing else.')" />

        <form method="POST" action="{{ route('alerts.preferences.save', $project) }}" class="card space-y-4 p-6">
            @csrf
            <div class="table-scroll rounded-xl border border-line">
                <table class="w-full text-sm">
                    <thead class="table-head"><tr><th scope="col" class="px-3 py-2.5 text-left">{{ __('Alert') }}</th><th scope="col" class="px-3 py-2.5 text-center">{{ __('In the app') }}</th><th scope="col" class="px-3 py-2.5 text-center">{{ __('E-mail') }}</th></tr></thead>
                    <tbody>
                        @foreach ($prefs['types'] as $t)
                            <tr class="table-row"><th scope="row" class="px-3 py-2.5 text-left font-medium text-ink">{{ __($t['label']) }}</th>
                                <td class="px-3 py-2.5 text-center"><input type="checkbox" class="checkbox" name="in_app[{{ $t['type'] }}]" value="1" @checked($t['in_app']) aria-label="{{ __(':t in the app', ['t' => __($t['label'])]) }}"></td>
                                <td class="px-3 py-2.5 text-center"><input type="checkbox" class="checkbox" name="email[{{ $t['type'] }}]" value="1" @checked($t['email']) aria-label="{{ __(':t by e-mail', ['t' => __($t['label'])]) }}"></td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <label class="flex items-start gap-2 text-sm text-ink"><input type="hidden" name="digest" value="0"><input type="checkbox" class="checkbox mt-0.5" name="digest" value="1" @checked($prefs['digest'])>
                <span>{{ __('Send me one daily summary e-mail instead of single alert e-mails.') }}</span></label>
            <div class="flex justify-end"><button type="submit" class="btn-primary">{{ __('Save settings') }}</button></div>
        </form>
    </div>
</x-app-layout>
