<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells staff that a user wrote. Plain values only (no models), so the queued job holds no
 * message text, and the email links to the thread instead of quoting it.
 */
class SupportMessageForStaff extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $threadId,
        public string $subjectLine,
        public string $authorName,
        public bool $isNewThread,
        public int $newMessages,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '['.config('app.name').'] '.($this->isNewThread ? 'New support question' : 'New support message'),
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.support.message-for-staff',
            with: ['url' => route('admin.messages.show', $this->threadId)],
        );
    }
}
