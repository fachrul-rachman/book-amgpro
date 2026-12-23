<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => fakeExternalServices());

/** @param  array<string, mixed>  $overrides */
function registrationInput(array $overrides = []): array
{
    return [
        'agency_suffix' => '000123',
        'full_name' => 'Budi  Santoso',
        'memorial_director_name' => 'Director Uji',
        'email' => 'Budi@Example.test',
        'whatsapp_phone' => '+62 812-3456-7890',
        'sender_account_name' => '  Budi Pengirim  ',
        'proof' => UploadedFile::fake()->image('bukti.jpg', 60, 40),
        'phase' => 'early_bird_1',
        'turnstile_token' => 'ok-token',
        ...$overrides,
    ];
}

function activeBooking(string $code, string $status = 'pending', string $phase = 'early_bird_1'): void
{
    $now = now();
    DB::table('bookings')->insert([
        'agency_code' => $code, 'full_name' => 'Lama', 'email' => 'lama@example.test', 'level' => 'Memorial Partner',
        'ticket_type_id' => TicketType::where('code', $phase)->value('id'), 'price_idr' => 1, 'status' => $status,
        'proof_object_key' => 'proofs/lama.jpg', 'created_at' => $now, 'updated_at' => $now,
        ...match ($status) {
            'rejected' => ['rejected_at' => $now, 'rejection_reason' => 'Tidak jelas'],
            default => [],
        },
    ]);
}

function proofCount(): int
{
    return count(Storage::disk(config('filesystems.objects'))->allFiles('proofs'));
}

describe('public page', function () {
    it('shows the closed state when no phase is open', function () {
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->component('registration/show')->where('phase', null)->where('bank', null));
    });

    it('shows the open paid phase with price and transfer details, never the level', function () {
        openPhase('early_bird_2', 175000);

        $this->get('/')->assertInertia(fn ($page) => $page
            ->where('phase.code', 'early_bird_2')->where('phase.label', 'Early Bird 2')
            ->where('phase.price_idr', 175000)->where('phase.paid', true)
            ->where('bank.name', 'Bank Uji')->where('bank.account_number', '1234567890')
            ->missing('level'));
    });

    it('shows no transfer details when no paid phase is open', function () {
        completeEventDetails();

        $this->get('/')->assertInertia(fn ($page) => $page->where('phase', null)->where('bank', null));
    });

    it('treats phase boundaries as half-open: open at the start instant, closed at the end instant', function () {
        completeEventDetails();
        TicketType::where('code', 'early_bird_1')->update(['price_idr' => 100000, 'starts_at' => '2026-12-10 03:00:00+00', 'ends_at' => '2026-12-20 03:00:00+00']);
        TicketType::where('code', 'early_bird_2')->update(['price_idr' => 120000, 'starts_at' => '2026-12-20 03:00:00+00', 'ends_at' => '2026-12-30 03:00:00+00']);

        $this->travelTo('2026-12-10 02:59:59');
        $this->get('/')->assertInertia(fn ($page) => $page->where('phase', null));

        $this->travelTo('2026-12-10 03:00:00');
        $this->get('/')->assertInertia(fn ($page) => $page->where('phase.code', 'early_bird_1'));

        $this->travelTo('2026-12-20 02:59:59');
        $this->get('/')->assertInertia(fn ($page) => $page->where('phase.code', 'early_bird_1'));

        $this->travelTo('2026-12-20 03:00:00');
        $this->get('/')->assertInertia(fn ($page) => $page->where('phase.code', 'early_bird_2'));

        $this->travelTo('2026-12-30 03:00:00');
        $this->get('/')->assertInertia(fn ($page) => $page->where('phase', null));
    });

    it('serves the confirmation page only right after a registration', function () {
        $this->get('/registered')->assertRedirect('/');
    });
});

describe('paid registration', function () {
    it('accepts BASIC as a paid code independent of AZHR, but refuses a listed BASIC code', function () {
        openPhase('early_bird_1', 150000);
        eligible(['AZHR000123' => ['Gratis AZHR', 'Gold'], 'BASIC000777' => ['Gratis BASIC', 'Gold']]);
        $this->post('/register', registrationInput(['agency_prefix' => 'BASIC']))->assertRedirect('/registered');
        $booking = Booking::sole();
        expect($booking->agency_code)->toBe('BASIC000123')
            ->and($booking->status)->toBe(BookingStatus::Pending)
            ->and($booking->price_idr)->toBe(150000);

        $this->post('/register', registrationInput(['agency_prefix' => 'BASIC', 'agency_suffix' => '000777']))
            ->assertSessionHasErrors('agency_suffix');
        expect(Booking::count())->toBe(1);
    });

    it('creates a pending booking with server-side snapshots and no email', function () {
        openPhase('early_bird_1', 150000);
        Mail::fake();
        Notification::fake();

        $this->post('/register', registrationInput())->assertRedirect('/registered');

        $booking = Booking::sole();
        expect($booking->agency_code)->toBe('AZHR000123') // leading zeros kept
            ->and($booking->full_name)->toBe('Budi Santoso')
            ->and($booking->memorial_director_name)->toBe('Director Uji')
            ->and($booking->sender_account_name)->toBe('Budi Pengirim')
            ->and($booking->email)->toBe('budi@example.test')
            ->and($booking->status)->toBe(BookingStatus::Pending)
            ->and($booking->price_idr)->toBe(150000)
            ->and($booking->level)->toBe('Memorial Partner')
            ->and($booking->ticket_type_id)->toBe(TicketType::where('code', 'early_bird_1')->value('id'))
            ->and($booking->proof_object_key)->toStartWith('proofs/')->toEndWith('.jpg');

        Storage::disk(config('filesystems.objects'))->assertExists($booking->proof_object_key);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
        expect(DB::table('notification_deliveries')->count())->toBe(0);
    });

    it('shows the confirmation page once, without any personal data', function () {
        openPhase();

        $this->followingRedirects()->post('/register', registrationInput())
            ->assertInertia(fn ($page) => $page->component('registration/done')->missing('booking')->missing('email'));

        $this->get('/registered')->assertRedirect('/');
    });

    it('keeps the price agreed at registration when settings change later', function () {
        openPhase('early_bird_1', 150000);
        $this->post('/register', registrationInput());

        TicketType::where('code', 'early_bird_1')->update(['price_idr' => 999000]);

        expect(Booking::sole()->price_idr)->toBe(150000);
    });

    it('ignores any price or level sent by the client', function () {
        openPhase('early_bird_1', 150000);

        $this->post('/register', registrationInput(['price_idr' => 1, 'level' => 'Diamond']))->assertRedirect('/registered');

        expect(Booking::sole())->price_idr->toBe(150000)->level->toBe('Memorial Partner');
    });

    it('refuses when registration is closed', function () {
        $this->post('/register', registrationInput())->assertSessionHasErrors(['phase' => 'Pendaftaran sedang ditutup.']);

        expect(Booking::count())->toBe(0)->and(proofCount())->toBe(0);
    });

    it('refuses a stale form after the phase changed, with nothing stored', function () {
        openPhase('early_bird_2', 175000);

        $this->post('/register', registrationInput(['phase' => 'early_bird_1']))->assertSessionHasErrors('phase');

        expect(Booking::count())->toBe(0)->and(proofCount())->toBe(0);
    });

    it('refuses a code that is on the free list, with nothing stored: it must take the free ticket', function () {
        openPhase('early_bird_1');
        eligible(['AZHR000123' => ['Budi Santoso', 'Gold']]);

        $this->post('/register', registrationInput())->assertSessionHasErrors(['agency_suffix' => 'Kode agency ini berhak atas tiket gratis. Muat ulang halaman, lalu tekan Lanjut.']);

        expect(Booking::count())->toBe(0)->and(proofCount())->toBe(0);
    });

    it('still takes a code that is not on the free list while other codes are', function () {
        openPhase('early_bird_1');
        eligible(['AZHR000999' => ['Orang Lain', 'Gold']]);

        $this->post('/register', registrationInput())->assertRedirect('/registered');
    });

    it('refuses the free phase on this form', function () {
        openPhase('free');

        $this->post('/register', registrationInput(['phase' => 'free']))->assertSessionHasErrors('phase');
        expect(Booking::count())->toBe(0);
    });

    it('rejects bad input', function (array $override, string $field) {
        openPhase();

        $this->post('/register', registrationInput($override))->assertSessionHasErrors($field);

        expect(Booking::count())->toBe(0)->and(proofCount())->toBe(0);
    })->with([
        'letters in code' => [['agency_suffix' => '12AB'], 'agency_suffix'],
        'code with the prefix' => [['agency_suffix' => 'AZHR123'], 'agency_suffix'],
        'eleven digits' => [['agency_suffix' => '12345678901'], 'agency_suffix'],
        'empty code' => [['agency_suffix' => ''], 'agency_suffix'],
        'empty name' => [['full_name' => ''], 'full_name'],
        'empty director name' => [['memorial_director_name' => ' '], 'memorial_director_name'],
        'placeholder director name' => [['memorial_director_name' => '-'], 'memorial_director_name'],
        'bad email' => [['email' => 'bukan-email'], 'email'],
        'four-digit phone' => [['whatsapp_phone' => '0812'], 'whatsapp_phone'],
        'empty sender name' => [['sender_account_name' => ' '], 'sender_account_name'],
        'placeholder sender name' => [['sender_account_name' => '-'], 'sender_account_name'],
        'oversized sender name' => [['sender_account_name' => str_repeat('a', 256)], 'sender_account_name'],
        'no proof' => [['proof' => null], 'proof'],
        'text file as proof' => [['proof' => UploadedFile::fake()->createWithContent('bukti.jpg', 'bukan gambar')], 'proof'],
        'pdf as proof' => [['proof' => UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf')], 'proof'],
        'gif as proof' => [['proof' => UploadedFile::fake()->image('bukti.gif')], 'proof'],
        'proof over 4 MB' => [['proof' => UploadedFile::fake()->image('besar.jpg')->size(4097)], 'proof'],
        'no token' => [['turnstile_token' => ''], 'turnstile_token'],
    ]);

    it('rejects a disguised file whose content is not an image', function () {
        openPhase();
        $fake = UploadedFile::fake()->createWithContent('bukti.png', "\x89PNG\r\n\x1a\n-not really-");

        $this->post('/register', registrationInput(['proof' => $fake]))->assertSessionHasErrors('proof');

        expect(Booking::count())->toBe(0)->and(proofCount())->toBe(0);
    });

    it('blocks a second booking for the same code in any phase, without storing the new proof', function () {
        openPhase('early_bird_1');
        $this->post('/register', registrationInput())->assertRedirect('/registered');
        expect(proofCount())->toBe(1);

        // Phase 2 opens later; the same agency tries again.
        TicketType::where('code', 'early_bird_1')->update(['starts_at' => null, 'ends_at' => null]);
        openPhase('early_bird_2', 175000);

        $this->post('/register', registrationInput(['phase' => 'early_bird_2']))
            ->assertSessionHasErrors('agency_suffix');

        expect(Booking::count())->toBe(1)->and(proofCount())->toBe(1);
    });

    it('blocks approved and checked-in agencies too', function (string $status) {
        openPhase();
        $extra = $status === 'checked_in' ? ['checked_in_at' => now(), 'check_in_method' => 'scan'] : [];
        $operator = User::factory()->eventAdmin()->create()->id;
        DB::table('bookings')->insert([
            'agency_code' => 'AZHR000123', 'full_name' => 'Lama', 'email' => 'l@example.test', 'level' => 'Memorial Partner',
            'ticket_type_id' => TicketType::where('code', 'early_bird_1')->value('id'), 'price_idr' => 1,
            'status' => $status, 'proof_object_key' => 'p', 'approved_at' => now(),
            'qr_token_hash' => 'h', 'qr_token_ciphertext' => 'c', 'created_at' => now(), 'updated_at' => now(),
            ...$extra, ...($status === 'checked_in' ? ['checked_in_by' => $operator] : []),
        ]);

        $this->post('/register', registrationInput())->assertSessionHasErrors('agency_suffix');

        expect(Booking::count())->toBe(1);
    })->with(['approved', 'checked_in']);

    it('lets an agency register again after a rejection, keeping the history', function () {
        openPhase();
        activeBooking('AZHR000123', 'rejected');

        $this->post('/register', registrationInput())->assertRedirect('/registered');

        expect(Booking::count())->toBe(2)
            ->and(Booking::where('status', 'pending')->count())->toBe(1);
    });

    it('survives two simultaneous registrations: the database lets one through and the proof is cleaned up', function () {
        openPhase();

        // A competing request commits its booking after our duplicate check but before our insert.
        Booking::creating(function () {
            Booking::withoutEvents(fn () => activeBooking('AZHR000123'));
        });

        $this->post('/register', registrationInput())->assertSessionHasErrors('agency_suffix');

        // (The competing row shares this test's transaction and is rolled back with it; in production it is committed.)
        expect(proofCount())->toBe(0);
    });

    it('answers a failed upload with a friendly error and creates no booking', function () {
        openPhase();
        $broken = Mockery::mock(Filesystem::class);
        $broken->shouldReceive('put')->andThrow(new RuntimeException('R2 unreachable'));
        Storage::set(config('filesystems.objects'), $broken);

        $this->post('/register', registrationInput())->assertSessionHasErrors('proof');

        expect(Booking::count())->toBe(0);
    });
});

describe('abuse protection', function () {
    it('refuses without a valid Turnstile token and stores nothing', function () {
        openPhase();
        fakeExternalServices(turnstileOk: false);

        $this->post('/register', registrationInput())->assertSessionHasErrors('turnstile_token');

        expect(Booking::count())->toBe(0)->and(proofCount())->toBe(0);
    });

    it('verifies the token for the register action only', function () {
        openPhase();
        fakeTurnstile(['success' => true, 'action' => 'lookup']);

        $this->post('/register', registrationInput())->assertSessionHasErrors('turnstile_token');
        expect(Booking::count())->toBe(0);
    });

    it('rate limits submissions per IP', function () {
        openPhase();
        RateLimiter::clear('register-ip|127.0.0.1');

        foreach (range(1, 50) as $i) {
            $this->post('/register', registrationInput(['agency_suffix' => (string) $i, 'turnstile_token' => '']));
        }

        $this->post('/register', registrationInput())->assertStatus(429);
        expect(Booking::count())->toBe(0);
    });
});
