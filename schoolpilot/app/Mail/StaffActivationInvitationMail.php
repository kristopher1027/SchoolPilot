<?php

namespace App\\Mail;

use Illuminate\\Bus\\Queueable;
use Illuminate\\Mail\\Mailable;
use Illuminate\\Mail\\Mailables\\Content;
use Illuminate\\Mail\\Mailables\\Envelope;
use Illuminate\\Queue\\SerializesModels;

class StaffActivationInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $staffName,
        public string $schoolName,
        public string $activationUrl,
        public string $expiresAt,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Activate your SchoolPilot staff account');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.staff-activation-invitation');
    }

    public function attachments(): array
    {
        return [];
    }
}
