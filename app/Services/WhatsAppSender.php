<?php

namespace App\Services;

use App\Exceptions\NotificationFailed;
use App\Models\NotificationDelivery;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class WhatsAppSender
{
    public function __construct(private TicketQr $qr) {}

    public static function configured(): bool
    {
        return preg_match('/\Av[0-9]+\.[0-9]+\z/', (string) config('services.whatsapp.version')) === 1
            && ctype_digit((string) config('services.whatsapp.phone_number_id'))
            && filled(config('services.whatsapp.token'))
            && filled(config('event.date'))
            && filled(config('event.location'))
            && preg_match('/\A[a-z0-9_]+\z/', (string) config('services.whatsapp.template')) === 1;
    }

    public function send(NotificationDelivery $delivery): string
    {
        if (! self::configured()) {
            throw NotificationFailed::notConfigured();
        }

        $booking = $delivery->booking()->firstOrFail();
        $png = $this->qr->png($this->qr->decrypt((string) $booking->qr_token_ciphertext));

        try {
            $upload = $this->client()->attach('file', $png, 'tiket.png', ['Content-Type' => 'image/png'])
                ->post('media', ['messaging_product' => 'whatsapp', 'type' => 'image/png']);
        } catch (ConnectionException) {
            // A media upload timeout cannot deliver a message to the participant.
            throw NotificationFailed::temporary('whatsapp_media_timeout');
        }

        $mediaId = $this->id($upload, 'id');

        try {
            $message = $this->client()->post('messages', [
                'messaging_product' => 'whatsapp',
                'to' => $delivery->recipient,
                'type' => 'template',
                'template' => [
                    'name' => config('services.whatsapp.template'),
                    'language' => ['code' => 'id'],
                    'components' => [
                        ['type' => 'header', 'parameters' => [['type' => 'image', 'image' => ['id' => $mediaId]]]],
                        ['type' => 'body', 'parameters' => array_map(
                            fn (string $text) => ['type' => 'text', 'text' => Str::squish($text)],
                            [$booking->full_name, $booking->agency_code, (string) config('event.date'), (string) config('event.location')],
                        )],
                    ],
                ],
            ]);
        } catch (ConnectionException) {
            throw NotificationFailed::unreachable();
        }

        return $this->id($message, 'messages.0.id');
    }

    private function client(): PendingRequest
    {
        $base = 'https://graph.facebook.com/'.config('services.whatsapp.version').'/'.config('services.whatsapp.phone_number_id');

        return Http::baseUrl($base)->withToken(config('services.whatsapp.token'))->acceptJson()
            ->withoutRedirecting()->connectTimeout(3)->timeout(9);
    }

    private function id(Response $response, string $path): string
    {
        $id = $response->json($path);
        if ($response->successful() && is_string($id) && $id !== '') {
            return $id;
        }

        $status = $response->status();
        if ($status === 429 || $response->serverError() || $response->json('error.is_transient') === true) {
            throw NotificationFailed::temporary("whatsapp_http_{$status}");
        }

        if ($response->successful() && $path === 'messages.0.id') {
            throw NotificationFailed::unreachable();
        }

        throw NotificationFailed::rejected("whatsapp_http_{$status}");
    }
}
