<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ChatReplyNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $recipientName,
        public string $replyPreview,
        public string $chatUrl,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Balasan baru dari Ahli Parfum di Parfum Finder');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.chat-reply-notification');
    }
}
