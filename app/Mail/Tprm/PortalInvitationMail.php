<?php

namespace App\Mail\Tprm;

use App\Models\Tprm\PortalInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Vendor Portal registration invitation.
 *
 * Branded strictly with the client organisation's name (never the underlying
 * platform name) and carries the single-use registration link plus the
 * bookmarkable client sign-in URL for future sessions.
 */
class PortalInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly PortalInvitation $invitation,
        public readonly string $acceptUrl,
        public readonly string $signInUrl,
        public readonly string $clientName,
        public readonly string $vendorName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: sprintf('%s: you are invited to the vendor portal', $this->clientName),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.tprm.portal-invitation',
            with: [
                'clientName' => $this->clientName,
                'vendorName' => $this->vendorName,
                'acceptUrl' => $this->acceptUrl,
                'signInUrl' => $this->signInUrl,
                'expiresDays' => PortalInvitation::TTL_DAYS,
                'expiresAt' => $this->invitation->expires_at?->toDayDateTimeString(),
            ],
        );
    }
}
