<?php

use App\Enums\BookingStatus;
use App\Jobs\SendNotification;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\NotificationDelivery;
use App\Models\TicketType;
use App\Models\User;
use App\Services\TicketQr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    fakeExternalServices();
    Queue::fake();
    eligible(['AZHR000123' => ['Budi Santoso', 'Gold'], 'AZHR000200' => ['Siti Aminah', 'Platinum']]);
});

/** @param  array<string, mixed>  $overrides */
function lookupInput(array $overrides = []): array
{
    return ['agency_suffix' => '000123', 'turnstile_token' => 'ok-token', ...$overrides];
}

/** @param  array<string, mixed>  $overrides */
function freeInput(array $overrides = []): array
{
    return ['agency_suffix' => '000123', 'memorial_director_name' => 'Director Uji', 'email' => 'Budi@Example.test', 'whatsapp_phone' => '081234567890', 'turnstile_token' => 'ok-token', ...$overrides];
}

describe('lookup', function () {
    it('uses the complete BASIC code for free eligibility, paid and closed phases', function () {
        $basic = lookupInput(['agency_prefix' => 'BASIC']);
        $this->postJson('/lookup', $basic)->assertJsonPath('status', 'closed');
        openPhase('early_bird_1');
        $this->postJson('/lookup', $basic)->assertJsonPath('status', 'paid');

        eligible(['BASIC000123' => ['Nama Basic', 'Gold']]);
        $this->postJson('/lookup', $basic)->assertExactJson(['status' => 'eligible', 'name' => 'Nama Basic']);
        $this->postJson('/lookup', lookupInput())->assertJsonPath('name', 'Budi Santoso');
    });

    it('rejects an unknown prefix', function () {
        $this->postJson('/lookup', lookupInput(['agency_prefix' => 'OTHER']))
            ->assertUnprocessable()->assertJsonValidationErrors('agency_prefix');
    });

    it('shows the name of an eligible agency and nothing else, never the level', function () {
        $response = $this->postJson('/lookup', lookupInput())->assertOk()->assertExactJson(['status' => 'eligible', 'name' => 'Budi Santoso']);

        expect($response->getContent())->not->toContain('Gold')->and($response->headers->get('Cache-Control'))->toContain('no-store');
    });

    it('offers a listed code for free at any time: before, during and after the paid phases', function () {
        $this->postJson('/lookup', lookupInput())->assertJsonPath('status', 'eligible'); // nothing scheduled

        openPhase('early_bird_1');
        $this->postJson('/lookup', lookupInput())->assertJsonPath('status', 'eligible');

        TicketType::where('code', 'early_bird_1')->update(['starts_at' => now()->subDays(10), 'ends_at' => now()->subDays(5)]); // already priced by openPhase
        $this->postJson('/lookup', lookupInput())->assertJsonPath('status', 'eligible');
    });

    it('sends a code that is not on the list to the paid form while a paid phase is open', function () {
        openPhase('early_bird_1');

        $this->postJson('/lookup', lookupInput(['agency_suffix' => '999']))->assertOk()->assertExactJson(['status' => 'paid', 'name' => null]);
    });

    it('closes registration for a code that is not on the list when no paid phase is open', function () {
        $this->postJson('/lookup', lookupInput(['agency_suffix' => '999']))->assertOk()->assertExactJson(['status' => 'closed', 'name' => null]);

        // Early Bird 2 is over: still closed for everyone who is not listed.
        TicketType::where('code', 'early_bird_2')->update(['price_idr' => 175000, 'starts_at' => now()->subDays(10), 'ends_at' => now()->subDays(5)]);
        $this->postJson('/lookup', lookupInput(['agency_suffix' => '999']))->assertJsonPath('status', 'closed');
    });

    it('does not offer a code that already has an active booking, in any phase', function (string $status) {
        createBooking($status, ['agency_code' => 'AZHR000123']);

        $this->postJson('/lookup', lookupInput())->assertOk()->assertExactJson(['status' => 'taken', 'name' => null]);
    })->with(['pending', 'approved', 'checked_in']);

    it('offers a code again after its earlier attempt was rejected or cancelled', function (string $status) {
        createBooking($status, ['agency_code' => 'AZHR000123']);

        $this->postJson('/lookup', lookupInput())->assertJsonPath('status', 'eligible');
    })->with(['rejected', 'cancelled']);

    it('validates the code', function (string $code) {
        $this->postJson('/lookup', lookupInput(['agency_suffix' => $code]))->assertUnprocessable()->assertJsonValidationErrors('agency_suffix');
    })->with(['', 'AZHR123', '12ab', '12345678901']);

    it('needs a Turnstile token that belongs to the lookup action', function () {
        fakeTurnstile(['success' => true, 'action' => 'register']);

        $this->postJson('/lookup', lookupInput())->assertUnprocessable()->assertJsonValidationErrors('turnstile_token');
        $this->postJson('/lookup', lookupInput(['turnstile_token' => '']))->assertUnprocessable()->assertJsonValidationErrors('turnstile_token');
    });

    it('refuses when Turnstile fails', function () {
        fakeExternalServices(turnstileOk: false);

        $this->postJson('/lookup', lookupInput())->assertUnprocessable()->assertJsonValidationErrors('turnstile_token');
    });

    it('limits guessing: 100 a minute per IP, 5 per code', function () {
        Cache::flush(); // forget every counter

        foreach (range(1, 5) as $_) {
            $this->postJson('/lookup', lookupInput())->assertOk();
        }
        $this->postJson('/lookup', lookupInput())->assertStatus(429);
        $this->postJson('/lookup', lookupInput(['agency_prefix' => 'BASIC']))->assertOk();

        // Other codes are still allowed until the per-IP ceiling.
        Cache::flush(); // forget every counter
        foreach (range(1, 100) as $i) {
            $this->postJson('/lookup', lookupInput(['agency_suffix' => (string) (5000 + $i)]))->assertOk();
        }
        $this->postJson('/lookup', lookupInput(['agency_suffix' => '9999']))->assertStatus(429);
    });
});

describe('registration', function () {
    it('issues a free BASIC ticket independently of AZHR with the same suffix', function () {
        eligible(['BASIC000123' => ['Nama Basic', 'Silver']]);
        $this->post('/register/free', freeInput())->assertRedirect('/registered');
        $this->post('/register/free', freeInput(['agency_prefix' => 'BASIC']))->assertRedirect('/registered');

        $booking = Booking::where('agency_code', 'BASIC000123')->sole();
        expect($booking->status)->toBe(BookingStatus::Approved)
            ->and($booking->full_name)->toBe('Nama Basic')
            ->and($booking->price_idr)->toBe(0)
            ->and(NotificationDelivery::count())->toBe(2);
        $this->post('/register/free', freeInput(['agency_prefix' => 'BASIC']))->assertSessionHasErrors('agency_suffix');
    });

    it('approves at once, taking name and level from the eligibility list and queuing the ticket email', function () {
        $this->post('/register/free', freeInput())->assertRedirect('/registered');

        $booking = Booking::sole();
        $token = app(TicketQr::class)->decrypt($booking->qr_token_ciphertext);
        expect($booking->agency_code)->toBe('AZHR000123')->and($booking->full_name)->toBe('Budi Santoso')->and($booking->level)->toBe('Gold')
            ->and($booking->memorial_director_name)->toBe('Director Uji')
            ->and($booking->email)->toBe('budi@example.test')->and($booking->status)->toBe(BookingStatus::Approved)
            ->and($booking->price_idr)->toBe(0)->and($booking->proof_object_key)->toBeNull()
            ->and($booking->approved_at)->not->toBeNull()->and($booking->approved_by)->toBeNull()
            ->and($booking->ticket_type_id)->toBe(TicketType::where('code', 'free')->value('id'))
            ->and($token)->toMatch(TicketQr::FORMAT)->and($booking->qr_token_hash)->toBe(hash('sha256', $token));

        $delivery = NotificationDelivery::sole();
        expect($delivery->kind->value)->toBe('approved')->and($delivery->status->value)->toBe('queued')->and($delivery->recipient)->toBe('budi@example.test');
        Queue::assertPushed(SendNotification::class, fn ($job) => $job->deliveryId === $delivery->id);
        expect(AuditLog::where('entity_id', (string) $booking->id)->orderBy('id')->pluck('action')->all())->toBe(['booking.created', 'booking.auto_approved']);
    });

    it('ignores a name, level or price sent by the form', function () {
        $this->post('/register/free', freeInput(['full_name' => 'Orang Lain', 'level' => 'Diamond', 'price_idr' => 99999, 'sender_account_name' => 'Pengirim Uji']))->assertRedirect('/registered');

        expect(Booking::sole())->full_name->toBe('Budi Santoso')->level->toBe('Gold')->price_idr->toBe(0)->sender_account_name->toBeNull();
    });

    it('shows the free confirmation once, without personal data', function () {
        $this->followingRedirects()->post('/register/free', freeInput())
            ->assertInertia(fn ($page) => $page->component('registration/done')->where('kind', 'free')->missing('email')->missing('booking'));

        $this->get('/registered')->assertRedirect('/');
    });

    it('keeps the booking as it was accepted when the eligibility record changes or disappears later', function () {
        $this->post('/register/free', freeInput());

        DB::table('eligible_agencies')->where('agency_code', 'AZHR000123')->update(['full_name' => 'Nama Baru', 'level' => 'Silver']);
        expect(Booking::sole())->full_name->toBe('Budi Santoso')->level->toBe('Gold');

        DB::table('eligible_agencies')->where('agency_code', 'AZHR000123')->delete();
        expect(Booking::sole())->full_name->toBe('Budi Santoso')->status->toBe(BookingStatus::Approved);
    });

    it('rechecks eligibility on submit: a record removed after the lookup no longer works', function () {
        $this->postJson('/lookup', lookupInput())->assertJsonPath('status', 'eligible');
        DB::table('eligible_agencies')->where('agency_code', 'AZHR000123')->delete();

        $this->post('/register/free', freeInput())->assertSessionHasErrors(['agency_suffix' => 'Kode agency tidak ditemukan di daftar peserta gratis.']);

        expect(Booking::count())->toBe(0)->and(NotificationDelivery::count())->toBe(0);
    });

    it('refuses a code that is not on the list', function () {
        $this->post('/register/free', freeInput(['agency_suffix' => '777']))->assertSessionHasErrors('agency_suffix');

        expect(Booking::count())->toBe(0);
    });

    it('allows one active booking per agency across every phase', function (string $status) {
        createBooking($status, ['agency_code' => 'AZHR000123']);

        $this->post('/register/free', freeInput())->assertSessionHasErrors(['agency_suffix' => 'Kode agency ini sudah terdaftar. Hubungi panitia jika ada kendala.']);

        expect(Booking::count())->toBe(1)->and(NotificationDelivery::count())->toBe(0);
    })->with(['pending', 'approved', 'checked_in']);

    it('lets an agency register again after a rejection or cancellation', function (string $status) {
        createBooking($status, ['agency_code' => 'AZHR000123']);

        $this->post('/register/free', freeInput())->assertRedirect('/registered');

        expect(Booking::where('agency_code', 'AZHR000123')->count())->toBe(2)->and(Booking::where('status', 'approved')->where('agency_code', 'AZHR000123')->count())->toBe(1);
    })->with(['rejected', 'cancelled']);

    it('registers only once when the same form is sent twice', function () {
        $this->post('/register/free', freeInput())->assertRedirect('/registered');
        $this->post('/register/free', freeInput())->assertSessionHasErrors('agency_suffix');

        expect(Booking::count())->toBe(1)->and(NotificationDelivery::count())->toBe(1);
    });

    it('survives two simultaneous registrations: the database lets one through', function () {
        Booking::creating(function () {
            DB::table('bookings')->insert([
                'agency_code' => 'AZHR000123', 'full_name' => 'Pesaing', 'email' => 'p@example.test', 'level' => 'Gold',
                'ticket_type_id' => TicketType::where('code', 'free')->value('id'), 'price_idr' => 0, 'status' => 'pending',
                'proof_object_key' => 'x', 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $this->post('/register/free', freeInput())->assertSessionHasErrors('agency_suffix');

        expect(NotificationDelivery::count())->toBe(0);
    });

    it('has no schedule of its own: it works before, during and after the paid phases', function (Closure $setup) {
        $setup();

        $this->post('/register/free', freeInput())->assertRedirect('/registered');

        expect(Booking::sole())->status->toBe(BookingStatus::Approved);
    })->with([
        'nothing scheduled' => [fn () => null],
        'Early Bird 1 is open' => [fn () => openPhase('early_bird_1')],
        'Early Bird 2 is over' => [fn () => TicketType::where('code', 'early_bird_2')->update(['price_idr' => 175000, 'starts_at' => now()->subDays(10), 'ends_at' => now()->subDays(5)])],
    ]);

    it('rejects bad input', function (array $override, string $field) {
        $this->post('/register/free', freeInput($override))->assertSessionHasErrors($field);

        expect(Booking::count())->toBe(0);
    })->with([
        'letters in code' => [['agency_suffix' => '12AB'], 'agency_suffix'],
        'empty code' => [['agency_suffix' => ''], 'agency_suffix'],
        'bad email' => [['email' => 'bukan-email'], 'email'],
        'no email' => [['email' => ''], 'email'],
        'empty director name' => [['memorial_director_name' => ' '], 'memorial_director_name'],
        'placeholder director name' => [['memorial_director_name' => '-'], 'memorial_director_name'],
        'no token' => [['turnstile_token' => ''], 'turnstile_token'],
    ]);

    it('refuses without a valid Turnstile token', function () {
        fakeExternalServices(turnstileOk: false);

        $this->post('/register/free', freeInput())->assertSessionHasErrors('turnstile_token');

        expect(Booking::count())->toBe(0);
    });

    it('needs the register action, not a lookup token', function () {
        fakeTurnstile(['success' => true, 'action' => 'lookup']);

        $this->post('/register/free', freeInput())->assertSessionHasErrors('turnstile_token');
    });
});

describe('the Main Admin sees free bookings', function () {
    it('labels the automatic approval and offers no proof or approve button data', function () {
        $this->post('/register/free', freeInput());
        $booking = Booking::sole();

        $this->actingAs(User::factory()->mainAdmin()->create())->get("/admin/bookings/{$booking->id}")->assertInertia(fn ($page) => $page
            ->where('booking.status', 'approved')->where('booking.ticket', 'Gratis')->where('booking.has_proof', false)->where('booking.level', 'Gold')
            ->where('history.1.action', 'Disetujui otomatis (peserta gratis)')->where('history.1.actor', 'Peserta'));
    });

    it('can cancel and resend a free ticket like any other', function () {
        $this->post('/register/free', freeInput());
        $booking = Booking::sole();
        $this->actingAs(User::factory()->mainAdmin()->create());

        $this->post("/admin/bookings/{$booking->id}/resend")->assertSessionHasNoErrors();
        $this->post("/admin/bookings/{$booking->id}/cancel", ['reason' => 'Salah daftar'])->assertSessionHasNoErrors();

        expect($booking->fresh()->status)->toBe(BookingStatus::Cancelled);
    });
});

it('shows no phase on the public page when only the free list applies, and never leaks levels', function () {
    $this->get('/')->assertInertia(fn ($page) => $page->where('phase', null)->where('bank', null)->missing('level'));
});

it('ignores a schedule left on the free ticket type by an earlier version', function () {
    openPhase('free');

    $this->get('/')->assertInertia(fn ($page) => $page->where('phase', null)->where('bank', null));
    $this->postJson('/lookup', lookupInput(['agency_suffix' => '999']))->assertJsonPath('status', 'closed');
});
