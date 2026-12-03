<x-mail::message>
# You are invited

You have been invited to join the project **{{ $project->name }}** ({{ $project->domain }}) as **{{ $invitation->role->label() }}**.

<x-mail::button :url="$acceptUrl">
Accept invitation
</x-mail::button>

This link expires on {{ $invitation->expires_at->format('Y-m-d H:i') }} UTC and can be used once. Sign in or register with the address this message was sent to.

If you did not expect this invitation, you can ignore this email.
</x-mail::message>
