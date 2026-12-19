<x-mail::message>
# {{ __('members.invitation_heading', ['workspace' => $workspaceName]) }}

{{ __('members.invitation_body', ['inviter' => $inviterName, 'workspace' => $workspaceName, 'role' => $roleLabel]) }}

<x-mail::button :url="$url">
{{ __('members.invitation_button') }}
</x-mail::button>

{{ __('members.invitation_expires', ['date' => $expiresAt?->toDateString()]) }}
</x-mail::message>
