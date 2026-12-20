<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SchoolAdminActivationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $adminName,
        public string $schoolName,
        public string $activationUrl,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Activate your SchoolPilot school administrator account');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.school-admin-activation');
    }

    public function attachments(): array
    {
        return [];
    }
}
