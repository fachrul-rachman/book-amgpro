<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\DeliveryKind;
use App\Models\EventSetting;
use App\Models\NotificationDelivery;
use Illuminate\Support\Arr;

/** Builds the Indonesian email for a delivery. The QR image is generated here, in memory, from the stored secret. */
class NotificationComposer
{
    public function __construct(private TicketQr $qr) {}

    /** @return array{subject: string, html: string, text: string, files: list<array{name: string, data: string, mime: string}>} */
    public function compose(NotificationDelivery $delivery): array
    {
        $booking = $delivery->booking()->with('ticketType')->firstOrFail();
        $eventName = EventSetting::current()->event_name ?: 'Acara';
        $hasTicket = in_array($delivery->kind, [DeliveryKind::Approved, DeliveryKind::Resend], true);
        $attachmentName = "tiket-{$booking->agency_code}.png";

        $html = view('emails.'.($hasTicket ? 'approved' : $delivery->kind->value), [
            'booking' => $booking,
            'kind' => $delivery->kind->value,
            'eventName' => $eventName,
            'info' => Arr::only(config('event'), ['date', 'location', 'help_contact']),
            'attachmentName' => $attachmentName,
            'checkedIn' => $booking->status === BookingStatus::CheckedIn,
        ])->render();

        $files = $hasTicket ? [[
            'name' => $attachmentName,
            'data' => $this->qr->png($this->qr->decrypt((string) $booking->qr_token_ciphertext)),
            'mime' => 'image/png',
        ]] : [];

        return [
            'subject' => match ($delivery->kind) {
                DeliveryKind::Approved => "Tiket Anda untuk {$eventName}",
                DeliveryKind::Resend => "Tiket Anda untuk {$eventName} (dikirim ulang)",
                DeliveryKind::Rejected => 'Pendaftaran Anda tidak dapat disetujui',
                DeliveryKind::Cancelled => 'Tiket Anda dibatalkan',
            },
            'html' => $html,
            'text' => $this->toText($html),
            'files' => $files,
        ];
    }

    private function toText(string $html): string
    {
        $withBreaks = preg_replace(['/<\/(p|tr|table)>/i', '/<\/td>/i'], ["\n", ' '], $html);
        $text = html_entity_decode(strip_tags((string) preg_replace('/<head>.*?<\/head>/is', '', (string) $withBreaks)));

        return trim((string) preg_replace(["/[ \t]+/", "/\n\s*\n+/"], [' ', "\n\n"], $text));
    }
}
