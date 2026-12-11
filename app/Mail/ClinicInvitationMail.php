<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ClinicInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $clinicName,
        public string $inviterName,
        public string $invitationUrl,
        public string $expiresAt,
        public ?string $invitationMessage = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('emails.clinic_invitation.subject', [
                'clinic' => $this->clinicName,
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.customer.clinic-invitation',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}