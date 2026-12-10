<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ParentPortalInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $parentName,
        public string $schoolName,
        public string $activationUrl,
        public string $expiresAt,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Activate your SchoolPilot parent portal');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.parent-portal-invitation');
    }

    public function attachments(): array
    {
        return [];
    }
}
