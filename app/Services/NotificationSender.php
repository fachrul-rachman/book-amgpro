<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\DeliveryKind;
use App\Enums\DeliveryStatus;
use App\Exceptions\NotificationFailed;
use App\Models\NotificationDelivery;
use Illuminate\Support\Facades\Log;

/**
 * Sends one queued delivery and records the honest outcome:
 * accepted (the SMTP server took it), failed, unknown (no answer), or suppressed (no longer wanted).
 * "Accepted" never claims the email reached the inbox.
 */
class NotificationSender
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(private NotificationComposer $composer, private EmailSender $email, private WhatsAppSender $whatsapp) {}

    public function send(NotificationDelivery $delivery): void
    {
        if ($delivery->status !== DeliveryStatus::Queued) {
            return;
        }

        $suppression = $this->suppressionReason($delivery);
        if ($suppression !== null) {
            $this->finish($delivery, DeliveryStatus::Suppressed, ['last_error_code' => $suppression]);

            return;
        }

        try {
            if ($delivery->channel === NotificationDelivery::WHATSAPP) {
                $messageId = $this->whatsapp->send($delivery);
            } else {
                $mail = $this->composer->compose($delivery);
                $messageId = $this->email->send($delivery->recipient, $mail['subject'], $mail['html'], $mail['text'], $mail['files']);
            }
        } catch (NotificationFailed $e) {
            $this->recordFailure($delivery, $e);

            return;
        }

        $this->finish($delivery, DeliveryStatus::Accepted, ['provider_message_id' => $messageId, 'sent_at' => now(), 'attempts' => $delivery->attempts + 1]);
    }

    /** A ticket email is pointless once the ticket is cancelled (or was never valid). */
    private function suppressionReason(NotificationDelivery $delivery): ?string
    {
        if (! in_array($delivery->kind, [DeliveryKind::Approved, DeliveryKind::Resend], true)) {
            return null;
        }

        $booking = $delivery->booking()->first();
        if ($booking === null || ! in_array($booking->status, [BookingStatus::Approved, BookingStatus::CheckedIn], true)) {
            return 'ticket_not_valid';
        }

        if ($delivery->channel === NotificationDelivery::WHATSAPP) {
            if (! config('services.whatsapp.enabled')) {
                return 'whatsapp_disabled';
            }

            if (! $booking->whatsapp_opt_in) {
                return 'whatsapp_opt_out';
            }

            if ($booking->whatsapp_phone !== $delivery->recipient) {
                return 'whatsapp_recipient_changed';
            }
        }

        return null;
    }

    private function recordFailure(NotificationDelivery $delivery, NotificationFailed $e): void
    {
        $attempts = $delivery->attempts + 1;
        $retryable = in_array($e->kind, [NotificationFailed::TEMPORARY, NotificationFailed::UNREACHABLE], true);

        // Log codes only: never the recipient, the message or the QR.
        $message = $delivery->channel === NotificationDelivery::WHATSAPP ? 'WhatsApp not accepted' : 'Email not accepted';
        Log::warning($message, ['delivery' => $delivery->id, 'attempt' => $attempts, 'code' => $e->errorCode]);

        if ($retryable && $attempts < self::MAX_ATTEMPTS) {
            // Stays queued; the scheduler picks it up again after a back-off.
            $this->finish($delivery, DeliveryStatus::Queued, ['attempts' => $attempts, 'last_error_code' => $e->errorCode]);

            return;
        }

        // Out of attempts. A timeout is "unknown" (the service may have accepted it); everything else is a clear failure.
        $final = $e->kind === NotificationFailed::UNREACHABLE ? DeliveryStatus::Unknown : DeliveryStatus::Failed;
        $this->finish($delivery, $final, ['attempts' => $attempts, 'last_error_code' => $e->errorCode]);
    }

    /** @param  array<string, mixed>  $values */
    private function finish(NotificationDelivery $delivery, DeliveryStatus $status, array $values): void
    {
        // Conditional: if something else already settled this delivery, leave it alone.
        NotificationDelivery::query()->whereKey($delivery->id)->where('status', DeliveryStatus::Queued->value)
            ->update(['status' => $status->value, 'updated_at' => now()] + $values);
    }
}
