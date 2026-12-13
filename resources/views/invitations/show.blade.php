@if ($signedIn)
    <x-app-layout>
        <x-slot name="header"><x-page-header :title="__('Project invitation')" icon="mail" /></x-slot>
        <div class="mx-auto max-w-xl px-4 py-6 sm:px-6 lg:px-8">
            <div class="card space-y-4 p-6 text-sm text-ink">@include('invitations.partials.content')</div>
        </div>
    </x-app-layout>
@else
    <x-guest-layout :title="__('Project invitation')" :subtitle="$invitation ? __('Create your account to join the project') : null">
        <div class="space-y-4 text-sm text-ink">@include('invitations.partials.content')</div>
    </x-guest-layout>
@endif
