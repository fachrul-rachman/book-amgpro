<?php

namespace App\Services;

use App\Exceptions\NotificationFailed;
use App\Mail\BookingNotification;
use Illuminate\Contracts\Mail\Factory as MailFactory;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeException;

/**
 * Hands one email to the configured SMTP server (Brevo's relay in production) and turns every
 * failure into a NotificationFailed whose kind says what to do: retry, give up, or admit "unknown".
 */
class EmailSender
{
    public function __construct(private MailFactory $mail) {}

    /**
     * @param  list<array{name: string, data: string, mime: string}>  $files
     * @return string|null the Message-ID we put on the email (handy when tracing it in the provider's logs)
     *
     * @throws NotificationFailed
     */
    public function send(string $to, string $subject, string $html, string $text, array $files = []): ?string
    {
        if (! $this->isConfigured()) {
            throw NotificationFailed::notConfigured();
        }

        try {
            $sent = $this->mail->mailer()->to($to)->send(new BookingNotification($subject, $html, $text, $files));
        } catch (TransportExceptionInterface $e) {
            // SMTP reply classes: 4xx = try again later, 5xx = refused for good, no reply at all = unknown.
            $code = (int) $e->getCode();

            throw match (true) {
                $code >= 400 && $code < 500 => NotificationFailed::temporary("smtp_{$code}"),
                $code >= 500 && $code < 600 => NotificationFailed::rejected("smtp_{$code}"),
                default => NotificationFailed::unreachable(),
            };
        } catch (MimeException) {
            throw NotificationFailed::invalidAddress();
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
