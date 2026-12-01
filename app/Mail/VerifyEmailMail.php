<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class VerifyEmailMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $recipientName,
        public string $verificationCode,
        public string $verificationUrl,
        public int $expiresMinutes = 60,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Kode & Tautan Verifikasi Email Parfum Finder');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.verify-email');
    }
}
