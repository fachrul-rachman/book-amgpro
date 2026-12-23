<?php

use App\Enums\BookingStatus;
use App\Enums\PaymentProofReview;
use App\Jobs\ReviewPaymentProof;
use App\Models\Booking;
use App\Models\TicketType;
use App\Models\User;
use App\Services\PaymentProofReader;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

const PROOF_RESPONSE_URL = 'https://api.openai.com/v1/responses';

beforeEach(function () {
    config(['services.openai.proof_review_enabled' => true, 'services.openai.api_key' => 'test-proof-key']);
    Storage::fake(config('filesystems.objects'));
    Http::preventStrayRequests();
});

function proofWithImage(): Booking
{
    $booking = createBooking('pending', [
        'price_idr' => 300_000,
        'proof_review_status' => 'queued',
    ]);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jYIoAAAAASUVORK5CYII=');
    Storage::disk(config('filesystems.objects'))->put($booking->proof_object_key, $png);

    return $booking;
}

function fakeProofResponse(string $text): void
{
    Http::fake([PROOF_RESPONSE_URL => Http::response([
        'status' => 'completed',
        'output' => [
            ['type' => 'reasoning', 'summary' => []],
            ['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => $text]]],
        ],
    ])]);
}

it('queues existing and new pending paid proofs once and bounds the backlog', function () {
    config(['queue.default' => 'database', 'queue.connections.database.queue' => 'test-notifications']);
    $old = createBooking();
    $approved = createBooking('approved');
    $free = createBooking('approved', [
        'ticket_type_id' => TicketType::query()->where('code', 'free')->value('id'),
        'price_idr' => 0,
        'proof_object_key' => null,
    ]);
    $rejected = createBooking('rejected');
    $new = createBooking();
    for ($i = 0; $i < 12; $i++) {
        createBooking();
    }

    $this->artisan('payments:queue-proof-reviews')->expectsOutput('Diantrekan: 12')->assertSuccessful();
    $this->artisan('payments:queue-proof-reviews')->assertSuccessful();

    expect(DB::table('jobs')->pluck('queue')->unique()->all())->toBe(['test-notifications-proof-reviews'])
        ->and(DB::table('jobs')->count())->toBe(12)
        ->and($old->refresh()->proof_review_status)->toBe(PaymentProofReview::Queued)
        ->and($new->refresh()->proof_review_status)->toBe(PaymentProofReview::Queued)
        ->and($approved->refresh()->proof_review_status)->toBeNull()
        ->and($free->refresh()->proof_review_status)->toBeNull()
        ->and($rejected->refresh()->proof_review_status)->toBeNull();
    Http::assertNothingSent();
});

it('leaves bookings untouched when the key is empty', function () {
    config(['services.openai.api_key' => null, 'queue.default' => 'database']);
    $booking = createBooking();

    $this->artisan('payments:queue-proof-reviews')->assertSuccessful();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and($booking->refresh()->proof_review_status)->toBeNull();
    Http::assertNothingSent();
});

it('does not queue or send proof images when disabled even with an API key', function () {
    config(['services.openai.proof_review_enabled' => false, 'queue.default' => 'database']);
    $pending = createBooking();
    $previouslyQueued = proofWithImage();

    $this->artisan('payments:queue-proof-reviews')->assertSuccessful();
    expect(PaymentProofReader::enabled())->toBeFalse()
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and($pending->refresh()->proof_review_status)->toBeNull();

    $reader = app(PaymentProofReader::class);
    expect($reader->read($previouslyQueued->proof_object_key))->toBeNull();
    (new ReviewPaymentProof($previouslyQueued->id))->handle($reader);
    expect($previouslyQueued->refresh()->proof_review_status)->toBeNull()
        ->and($previouslyQueued->status)->toBe(BookingStatus::Pending);
    Http::assertNothingSent();
});

it('hides proof reviews from the admin while disabled and preserves past results', function () {
    config(['services.openai.proof_review_enabled' => false]);
    $booking = createBooking('pending', [
        'price_idr' => 300_000,
        'proof_review_status' => 'amount_mismatch',
        'proof_review_amount_idr' => 250_000,
    ]);

    $this->actingAs(User::factory()->mainAdmin()->create());
    $this->get('/admin/bookings')->assertInertia(fn ($page) => $page
        ->where('proof_review_enabled', false)
        ->where('bookings.data.0.proof_review_status', null));
    $this->get("/admin/bookings/{$booking->id}")->assertInertia(fn ($page) => $page
        ->where('proof_review_enabled', false)
        ->where('booking.proof_review_status', null)
        ->where('booking.proof_review_amount_idr', null));

    expect($booking->refresh()->proof_review_status)->toBe(PaymentProofReview::AmountMismatch)
        ->and($booking->proof_review_amount_idr)->toBe(250_000);
});

it('checks the booked price snapshot and keeps payment approval and deliveries untouched', function (string $output, PaymentProofReview $expected, ?int $amount) {
    $booking = proofWithImage();
    $booking->ticketType->update(['price_idr' => 250_000]);
    fakeProofResponse($output);
    $job = new ReviewPaymentProof($booking->id);

    $job->handle(app(PaymentProofReader::class));
    $job->handle(app(PaymentProofReader::class));

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->url() === PROOF_RESPONSE_URL
        && $request->hasHeader('Authorization', 'Bearer test-proof-key')
        && $request['store'] === false
        && $request['text']['format']['strict'] === true
        && str_starts_with($request['input'][0]['content'][0]['image_url'], 'data:image/png;base64,')
        && ! str_contains($request->body(), $booking->email)
        && ! str_contains($request->body(), $booking->agency_code));

    expect($booking->refresh()->proof_review_status)->toBe($expected)
        ->and($booking->proof_review_amount_idr)->toBe($amount)
        ->and($booking->status)->toBe(BookingStatus::Pending)
        ->and($booking->price_idr)->toBe(300_000)
        ->and($booking->qr_token_hash)->toBeNull()
        ->and($booking->deliveries()->count())->toBe(0);
})->with([
    'matching snapshot' => ['{"kind":"transfer","amount_idr":300000}', PaymentProofReview::Matched, 300_000],
    'matches current price only' => ['{"kind":"transfer","amount_idr":250000}', PaymentProofReview::AmountMismatch, 250_000],
    'unrelated image' => ['{"kind":"not_transfer","amount_idr":null}', PaymentProofReview::NotTransfer, null],
    'ambiguous record' => ['{"kind":"uncertain","amount_idr":null}', PaymentProofReview::ManualReview, null],
    'transfer without amount' => ['{"kind":"transfer","amount_idr":null}', PaymentProofReview::ManualReview, null],
    'untrusted amount' => ['{"kind":"transfer","amount_idr":"300000"}', PaymentProofReview::ManualReview, null],
]);

it('skips a reviewed-by-admin booking before calling the provider', function () {
    $booking = createBooking('approved', ['proof_review_status' => 'queued']);

    (new ReviewPaymentProof($booking->id))->handle(app(PaymentProofReader::class));

    Http::assertNothingSent();
});

it('allows API failures to retry and falls back to manual when attempts run out', function () {
    $booking = proofWithImage();
    Http::fake([PROOF_RESPONSE_URL => Http::response(['error' => 'untrusted provider error'], 429)]);
    $job = new ReviewPaymentProof($booking->id);

    expect(fn () => $job->handle(app(PaymentProofReader::class)))
        ->toThrow(RuntimeException::class, 'Payment proof API returned HTTP 429.');
    expect($booking->refresh()->proof_review_status)->toBe(PaymentProofReview::Queued);

    $job->failed();

    expect($booking->refresh()->proof_review_status)->toBe(PaymentProofReview::ManualReview);
});

it('returns review notes only to the main admin and excludes object keys', function () {
    $pending = createBooking();
    $mismatch = createBooking('pending', [
        'price_idr' => 300_000,
        'proof_review_status' => 'amount_mismatch',
        'proof_review_amount_idr' => 250_000,
    ]);

    $this->actingAs(User::factory()->eventAdmin()->create())
        ->get("/admin/bookings/{$mismatch->id}")->assertForbidden();
    $this->actingAs(User::factory()->mainAdmin()->create());
    $this->get('/admin/bookings?sort=created_at&dir=asc')->assertInertia(fn ($page) => $page
        ->where('proof_review_enabled', true)
        ->where('bookings.data.0.id', $pending->id)
        ->where('bookings.data.0.proof_review_status', 'queued')
        ->where('bookings.data.1.proof_review_status', 'amount_mismatch')
        ->missing('bookings.data.1.proof_review_amount_idr'));
    $this->get("/admin/bookings/{$mismatch->id}")->assertInertia(fn ($page) => $page
        ->where('booking.status', 'pending')
        ->where('booking.price_idr', 300_000)
        ->where('booking.proof_review_amount_idr', 250_000)
        ->where('booking.proof_review_status', 'amount_mismatch')
        ->missing('booking.proof_object_key'));
});
