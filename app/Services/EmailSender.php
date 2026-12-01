<?php

namespace App\Services;

use App\Exceptions\EmailFailed;
use App\Mail\BookingNotification;
use Illuminate\Contracts\Mail\Factory as MailFactory;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeException;

/**
 * Hands one email to the configured SMTP server (Brevo's relay in production) and turns every
 * failure into an EmailFailed whose kind says what to do: retry, give up, or admit "unknown".
 */
class EmailSender
{
    public function __construct(private MailFactory $mail) {}

    /**
     * @param  list<array{name: string, data: string, mime: string}>  $files
     * @return string|null the Message-ID we put on the email (handy when tracing it in the provider's logs)
     *
     * @throws EmailFailed
     */
    public function send(string $to, string $subject, string $html, string $text, array $files = []): ?string
    {
        if (! $this->isConfigured()) {
            throw EmailFailed::notConfigured();
        }

        try {
            $sent = $this->mail->mailer()->to($to)->send(new BookingNotification($subject, $html, $text, $files));
        } catch (TransportExceptionInterface $e) {
            // SMTP reply classes: 4xx = try again later, 5xx = refused for good, no reply at all = unknown.
            $code = (int) $e->getCode();

            throw match (true) {
                $code >= 400 && $code < 500 => EmailFailed::temporary($code),
                $code >= 500 && $code < 600 => EmailFailed::rejected($code),
                default => EmailFailed::unreachable(),
            };
        } catch (MimeException) {
            throw EmailFailed::invalidAddress();
        }

        return $sent?->getMessageId();
    }

    /** "log" (the framework default) only writes to a file, and SMTP needs a host: neither may pass as "sent". */
    private function isConfigured(): bool
    {
        $mailer = config('mail.default');

        if (blank($mailer) || $mailer === 'log' || blank(config('mail.from.address'))) {
            return false;
        }

        return $mailer !== 'smtp' || filled(config('mail.mailers.smtp.host'));
    }
}
