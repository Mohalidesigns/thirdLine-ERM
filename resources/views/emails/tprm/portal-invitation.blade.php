<x-mail::message>
# You're invited to the {{ $clientName }} vendor portal

Hello,

**{{ $clientName }}** has invited you to register for the vendor portal on behalf of **{{ $vendorName }}**. From the portal you can respond to risk assessments, share compliance documents, track findings, and manage your trust profile.

<x-mail::button :url="$acceptUrl">
Complete registration
</x-mail::button>

This invitation link expires in {{ $expiresDays }} days ({{ $expiresAt }}) and can only be used once.

Once your account is set up, bookmark your sign-in page for future visits:
{{ $signInUrl }}

If you were not expecting this invitation, you can safely ignore this email.

Thanks,<br>
{{ $clientName }}
</x-mail::message>
