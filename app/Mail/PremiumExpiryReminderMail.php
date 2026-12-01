<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PremiumExpiryReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $recipientName,
        public string $planLabel,
        public string $endsAtFormatted,
        public int $daysLeft,
        public string $renewUrl,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Pengingat: Masa aktif Premium Parfum Finder segera berakhir');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.premium-expiry-reminder');
    }
}
