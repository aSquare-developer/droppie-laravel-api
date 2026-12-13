<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells a user that support replied. Sent from the shared MAIL_FROM_ADDRESS with no Reply-To:
 * nothing in it identifies the staff member, and the reply text stays in Droppie.
 */
class SupportReplyForUser extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $threadId,
        public string $subjectLine,
        public int $newMessages,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '['.config('app.name').'] New reply from Droppie support',
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.support.reply-for-user',
            with: ['url' => route('support.show', $this->threadId)],
        );
    }
}
