<?php

use App\Enums\DeliveryStatus;
use App\Jobs\SendNotification;
use App\Models\Booking;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\TicketQr;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config([
        'services.whatsapp.enabled' => true,
        'services.whatsapp.version' => 'v27.0',
        'services.whatsapp.phone_number_id' => '12345',
        'services.whatsapp.token' => 'fake-token',
        'services.whatsapp.template' => 'amgpro_tiket_acara',
        'event.date' => 'Sabtu, 23 Januari 2027',
        'event.location' => 'Convention Hall SMESCO',
    ]);
    Queue::fake();
});

it('requires a valid Indonesian WhatsApp number and explicit consent on both registration paths', function () {
    foreach (['/register' => '12345', '/register/free' => '12346'] as $url => $code) {
        $input = [
            'agency_suffix' => $code, 'full_name' => 'Peserta Uji', 'memorial_director_name' => 'Director Uji', 'email' => 'peserta@example.test',
            'phase' => 'early_bird_1', 'proof' => UploadedFile::fake()->image('bukti.png'), 'sender_account_name' => 'Pengirim Uji', 'turnstile_token' => 'dummy',
        ];
        $this->postJson($url, $input)->assertUnprocessable()->assertJsonValidationErrors(['whatsapp_phone', 'whatsapp_consent']);
        $this->postJson($url, [...$input, 'whatsapp_phone' => 'x081234567890', 'whatsapp_consent' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('whatsapp_phone');
        $this->postJson($url, [...$input, 'whatsapp_phone' => '0812', 'whatsapp_consent' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('whatsapp_phone');
    }
});

it('requires and normalizes a participant phone on both paths while WhatsApp is off', function (string $number) {
    config(['services.whatsapp.enabled' => false]);
    openPhase();
    eligible(['AZHR0001' => ['Peserta Gratis', 'Gold']]);
    fakeExternalServices();

    $input = [
        'full_name' => 'Peserta Uji', 'memorial_director_name' => 'Director Uji', 'email' => 'peserta@example.test', 'phase' => 'early_bird_1',
        'proof' => UploadedFile::fake()->image('bukti.png'), 'sender_account_name' => 'Pengirim Uji', 'turnstile_token' => 'dummy',
    ];

    foreach (['/register/free' => '0001', '/register' => '0002'] as $url => $suffix) {
        $this->post($url, [...$input, 'agency_suffix' => $suffix, 'whatsapp_phone' => '0812'])
            ->assertSessionHasErrors('whatsapp_phone');
        $this->post($url, [...$input, 'agency_suffix' => $suffix, 'whatsapp_phone' => $number])
            ->assertRedirect('/registered')->assertSessionHas('registered_whatsapp', false);

        $booking = Booking::query()->where('agency_code', 'AZHR'.$suffix)->sole();
        expect($booking->whatsapp_phone)->toBe('6281234567890')->and($booking->whatsapp_opt_in)->toBeFalse();
    }

    config(['services.whatsapp.enabled' => true]);
    $paid = Booking::query()->where('agency_code', 'AZHR0002')->sole();
    $this->actingAs(User::factory()->mainAdmin()->create())->post(route('admin.bookings.approve', $paid))->assertRedirect();
    expect($paid->deliveries()->pluck('channel')->all())->toBe(['email']);
})->with(['081234567890', '6281234567890', '+62 812-3456-7890']);

it('queues independently for a free ticket and uses exactly the same QR in the WhatsApp media', function () {
    eligible(['AZHR0001' => ['Peserta Uji', 'Gold']]);
    fakeExternalServices();
    $this->post('/register/free', [
        'agency_suffix' => '0001', 'memorial_director_name' => 'Director Uji', 'email' => 'peserta@example.test', 'whatsapp_phone' => '+62 812-3456-7890',
        'whatsapp_consent' => true, 'turnstile_token' => 'dummy',
    ])->assertRedirect('/registered')->assertSessionHas('registered_whatsapp', true);
    $booking = Booking::query()->sole();
    $deliveries = $booking->deliveries()->orderBy('id')->get();
    $whatsapp = $deliveries->last();

    expect($booking->whatsapp_phone)->toBe('6281234567890')
        ->and($booking->whatsapp_opt_in)->toBeTrue()
        ->and($deliveries->pluck('channel')->all())->toBe(['email', 'whatsapp'])
        ->and($whatsapp->recipient)->toBe($booking->whatsapp_phone);

    $qr = app(TicketQr::class);
    $expectedPng = $qr->png($qr->decrypt($booking->qr_token_ciphertext));
    $url = 'https://graph.facebook.com/v27.0/12345';
    Http::preventStrayRequests();
    Http::fake([
        "{$url}/media" => Http::response(['id' => 'media-123']),
        "{$url}/messages" => Http::response(['messages' => [['id' => 'wamid.test']]]),
    ]);
    app()->call([new SendNotification($whatsapp->id), 'handle']);

    Http::assertSent(fn (Request $request) => $request->url() === "{$url}/media"
        && $request->hasHeader('Authorization', 'Bearer fake-token')
        && str_contains($request->body(), $expectedPng));
    Http::assertSent(fn (Request $request) => $request->url() === "{$url}/messages"
        && $request['to'] === '6281234567890'
        && $request['template']['language']['code'] === 'id'
        && $request['template']['components'][0]['parameters'][0]['image']['id'] === 'media-123'
        && $request['template']['components'][1]['type'] === 'body'
        && $request['template']['components'][1]['parameters'] === [
            ['type' => 'text', 'text' => 'Peserta Uji'],
            ['type' => 'text', 'text' => 'AZHR0001'],
            ['type' => 'text', 'text' => 'Sabtu, 23 Januari 2027'],
            ['type' => 'text', 'text' => 'Convention Hall SMESCO'],
        ]);
    expect($whatsapp->refresh()->status)->toBe(DeliveryStatus::Accepted)
        ->and($whatsapp->provider_message_id)->toBe('wamid.test')
        ->and($deliveries->first()->refresh()->status)->toBe(DeliveryStatus::Queued);
});

it('preserves the legacy paid email path and queues WhatsApp only for paid registrations with consent', function () {
    openPhase();
    fakeExternalServices();
    $this->post('/register', [
        'agency_suffix' => '12345', 'full_name' => 'Peserta Uji', 'memorial_director_name' => 'Director Uji', 'email' => 'peserta@example.test',
        'phase' => 'early_bird_1', 'proof' => UploadedFile::fake()->image('bukti.png'), 'sender_account_name' => 'Pengirim Uji', 'turnstile_token' => 'dummy',
        'whatsapp_phone' => '081234567890', 'whatsapp_consent' => true,
    ])->assertRedirect('/registered');
    $booking = Booking::query()->sole();
    $legacy = createBooking();
    expect(NotificationDelivery::query()->count())->toBe(0);

    $this->actingAs(User::factory()->mainAdmin()->create())->postJson(route('admin.bookings.bulk-approve'), [
        'ids' => [$booking->id, $legacy->id],
    ])->assertOk();
    expect($booking->deliveries()->pluck('channel')->sort()->values()->all())->toBe(['email', 'whatsapp'])
        ->and($legacy->deliveries()->pluck('channel')->all())->toBe(['email']);
});

it('suppresses a queued WhatsApp ticket after the participant opts out', function () {
    $booking = createBooking('pending', ['whatsapp_phone' => '6281234567890', 'whatsapp_opt_in' => true]);
    $this->actingAs(User::factory()->mainAdmin()->create())->post(route('admin.bookings.approve', $booking))->assertRedirect();
    $whatsapp = $booking->deliveries()->where('channel', 'whatsapp')->sole();

    $this->patch(route('admin.bookings.update', $booking), [
        'full_name' => $booking->full_name, 'email' => $booking->email, 'remove_whatsapp' => true,
    ])->assertRedirect();
    Http::fake();
    app()->call([new SendNotification($whatsapp->id), 'handle']);
    Http::assertNothingSent();

    expect($booking->refresh()->whatsapp_phone)->toBe('6281234567890')
        ->and($booking->whatsapp_opt_in)->toBeFalse()
        ->and($whatsapp->refresh()->status)->toBe(DeliveryStatus::Suppressed);
});

it('skips the queued ticket for a corrected number and uses the new number on explicit resend', function () {
    $booking = createBooking('pending', ['whatsapp_phone' => '6281234567890', 'whatsapp_opt_in' => true]);
    $this->actingAs(User::factory()->mainAdmin()->create())->post(route('admin.bookings.approve', $booking))->assertRedirect();
    $previous = $booking->deliveries()->where('channel', 'whatsapp')->sole();

    $this->patch(route('admin.bookings.update', $booking), [
        'full_name' => $booking->full_name, 'email' => $booking->email, 'whatsapp_phone' => '+62 813-4567-8901',
    ])->assertSessionHasNoErrors();

    expect($booking->refresh()->whatsapp_phone)->toBe('6281345678901')
        ->and($booking->memorial_director_name)->toBe('-')
        ->and($booking->whatsapp_opt_in)->toBeTrue()
        ->and($booking->deliveries()->count())->toBe(2);

    Http::fake();
    app()->call([new SendNotification($previous->id), 'handle']);
    Http::assertNothingSent();
    expect($previous->refresh()->status)->toBe(DeliveryStatus::Suppressed)
        ->and($previous->last_error_code)->toBe('whatsapp_recipient_changed');

    $this->post(route('admin.bookings.resend', $booking))->assertSessionHasNoErrors();
    expect($booking->deliveries()->where('channel', 'whatsapp')->latest('id')->firstOrFail()->recipient)->toBe('6281345678901');
});
