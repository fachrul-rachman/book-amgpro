<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Symfony\Component\Mime\Email;

/** A fully composed email (see NotificationComposer): HTML, plain-text alternative and optional files. */
class BookingNotification extends Mailable
{
    /**
     * @param  list<array{name: string, data: string, mime: string}>  $files  raw file bytes, e.g. the QR PNG
     */
    public function __construct(
        public string $subjectLine,
        public string $htmlBody,
        public string $textBody,
        public array $files = [],
    ) {
        $this->withSymfonyMessage(fn (Email $message) => $message->text($this->textBody));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->htmlBody);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return array_map(
            fn (array $file) => Attachment::fromData(fn () => $file['data'], $file['name'])->withMime($file['mime']),
            $this->files,
        );
    }
}
