<?php

use App\Models\AuditLog;
use App\Models\NotificationDelivery;
use App\Models\TicketType;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    fakeExternalServices();
    Queue::fake();
});

/** @param array<string, mixed> $overrides */
function completionInput(array $overrides = []): array
{
    return ['agency_suffix' => '000123', 'turnstile_token' => 'test-token', ...$overrides];
}

it('opens one public page without caching it', function () {
    $response = $this->get('/lengkapi-data')->assertInertia(
        fn ($page) => $page->component('registration/complete'),
    );

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('completes BASIC without changing an AZHR booking with the same suffix', function () {
    $azhr = createBooking('pending', ['agency_code' => 'AZHR000123']);
    $basic = createBooking('pending', ['agency_code' => 'BASIC000123']);
    $this->postJson('/lengkapi-data/cek', completionInput(['agency_prefix' => 'BASIC']))->assertJsonPath('status', 'missing');
    $this->postJson('/lengkapi-data', completionInput([
        'agency_prefix' => 'BASIC', 'memorial_director_name' => 'MD Basic', 'sender_account_name' => 'Pengirim Basic',
    ]))->assertExactJson(['status' => 'saved']);

    expect($basic->refresh()->memorial_director_name)->toBe('MD Basic')
        ->and($azhr->refresh()->memorial_director_name)->toBe('-');
    Queue::assertNothingPushed();
});

it('returns only the names of missing applicable fields', function (int $price, string $director, ?string $sender, array $answer) {
    $type = TicketType::query()->where('code', $price === 0 ? 'free' : 'early_bird_1')->sole();
    createBooking('approved', [
        'agency_code' => 'AZHR000123',
        'ticket_type_id' => $type->id,
        'price_idr' => $price,
        'memorial_director_name' => $director,
        'sender_account_name' => $sender,
    ]);

    $response = $this->postJson('/lengkapi-data/cek', completionInput())->assertOk()->assertExactJson($answer);
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
})->with([
    'paid missing both' => [150000, '-', null, ['status' => 'missing', 'fields' => ['memorial_director_name', 'sender_account_name']]],
    'paid missing director' => [150000, '-', 'Pengirim Uji', ['status' => 'missing', 'fields' => ['memorial_director_name']]],
    'paid missing sender' => [150000, 'Director Uji', null, ['status' => 'missing', 'fields' => ['sender_account_name']]],
    'paid complete' => [150000, 'Director Uji', 'Pengirim Uji', ['status' => 'complete']],
    'free missing director' => [0, '-', null, ['status' => 'missing', 'fields' => ['memorial_director_name']]],
    'free complete' => [0, 'Director Uji', null, ['status' => 'complete']],
]);

it('only offers completion for active bookings', function (string $status) {
    $booking = $status === 'absent' ? null : createBooking($status, ['agency_code' => 'AZHR000123']);

    $this->postJson('/lengkapi-data/cek', completionInput())->assertExactJson(['status' => 'unavailable']);
    $this->postJson('/lengkapi-data', completionInput([
        'memorial_director_name' => 'Director Uji', 'sender_account_name' => 'Pengirim Uji',
    ]))->assertExactJson(['status' => 'unavailable']);

    if ($booking !== null) {
        expect($booking->refresh()->memorial_director_name)->toBe('-')->and($booking->sender_account_name)->toBeNull();
    }
})->with(['absent', 'rejected', 'cancelled']);

it('fills all missing fields without issuing a ticket or sending a message', function (string $status) {
    $booking = createBooking($status, ['agency_code' => 'AZHR000123']);
    $qr = $booking->qr_token_hash;

    $this->postJson('/lengkapi-data/cek', completionInput())->assertExactJson([
        'status' => 'missing',
        'fields' => ['memorial_director_name', 'sender_account_name'],
    ]);

    $this->postJson('/lengkapi-data', completionInput(['memorial_director_name' => 'Director Uji']))
        ->assertUnprocessable()->assertJsonValidationErrors('sender_account_name');
    expect($booking->refresh()->memorial_director_name)->toBe('-');

    $this->postJson('/lengkapi-data', completionInput([
        'memorial_director_name' => 'Director Uji',
        'sender_account_name' => 'Pengirim Uji',
        'status' => 'cancelled',
        'email' => 'lain@example.test',
        'price_idr' => 0,
    ]))->assertExactJson(['status' => 'saved']);

    $fresh = $booking->fresh();
    expect($fresh->memorial_director_name)->toBe('Director Uji')
        ->and($fresh->sender_account_name)->toBe('Pengirim Uji')
        ->and($fresh->status)->toBe($booking->status)
        ->and($fresh->qr_token_hash)->toBe($qr)
        ->and($fresh->qr_token_ciphertext)->toBe($booking->qr_token_ciphertext)
        ->and($fresh->price_idr)->toBe($booking->price_idr)
        ->and($fresh->email)->toBe($booking->email)
        ->and(NotificationDelivery::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'booking.data_completed')->sole()->changes)
        ->toBe(['fields' => ['memorial_director_name', 'sender_account_name']]);
    Queue::assertNothingPushed();
})->with(['pending', 'approved']);

it('preserves a field filled since lookup and accepts the remaining field on a checked-in ticket', function () {
    $booking = createBooking('checked_in', ['agency_code' => 'AZHR000123']);
    $this->postJson('/lengkapi-data/cek', completionInput())->assertJsonCount(2, 'fields');
    $booking->update(['memorial_director_name' => 'Director Tercatat']);

    $input = completionInput(['memorial_director_name' => 'Director Pengganti', 'sender_account_name' => 'Pengirim Uji']);
    $this->postJson('/lengkapi-data', $input)->assertExactJson(['status' => 'saved']);
    $this->postJson('/lengkapi-data', $input)->assertExactJson(['status' => 'complete']);

    $fresh = $booking->fresh();
    expect($fresh->memorial_director_name)->toBe('Director Tercatat')
        ->and($fresh->sender_account_name)->toBe('Pengirim Uji')
        ->and($fresh->checked_in_at->eq($booking->checked_in_at))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'booking.data_completed')->count())->toBe(1);
});

it('ignores a sender name supplied for a free ticket', function () {
    $booking = createBooking('approved', ['agency_code' => 'AZHR000123', 'price_idr' => 0]);

    $this->postJson('/lengkapi-data', completionInput([
        'memorial_director_name' => 'Director Uji', 'sender_account_name' => 'Pengirim Uji',
    ]))->assertExactJson(['status' => 'saved']);

    expect($booking->refresh()->memorial_director_name)->toBe('Director Uji')->and($booking->sender_account_name)->toBeNull();
});

it('requires a valid agency suffix, name, and captcha action', function () {
    $booking = createBooking('approved', ['agency_code' => 'AZHR000123']);
    $this->postJson('/lengkapi-data/cek', completionInput(['agency_suffix' => 'AZHR000123']))
        ->assertUnprocessable()->assertJsonValidationErrors('agency_suffix');
    $this->postJson('/lengkapi-data', completionInput(['memorial_director_name' => '-', 'sender_account_name' => ' ']))
        ->assertUnprocessable()->assertJsonValidationErrors(['memorial_director_name', 'sender_account_name']);

    fakeTurnstile(['success' => true, 'action' => 'complete_lookup']);
    $this->postJson('/lengkapi-data/cek', completionInput())->assertOk();
    $this->postJson('/lengkapi-data', completionInput([
        'memorial_director_name' => 'Director Uji', 'sender_account_name' => 'Pengirim Uji',
    ]))->assertUnprocessable()->assertJsonValidationErrors('turnstile_token');
    expect($booking->refresh()->memorial_director_name)->toBe('-');
});
