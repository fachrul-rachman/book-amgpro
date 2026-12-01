<?php

use App\Enums\BookingStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\User;
use App\Services\TicketQr;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Queue::fake();
    $this->operator = User::factory()->eventAdmin()->create(['name' => 'Petugas Pintu']);
    $this->admin = User::factory()->mainAdmin()->create();
});

function tokenOf(Booking $booking): string
{
    return app(TicketQr::class)->decrypt($booking->qr_token_ciphertext);
}

function scanAs(User $user, string $token): TestResponse
{
    return test()->actingAs($user)->postJson('/checkin/scan', ['token' => $token]);
}

describe('access', function () {
    it('keeps the door for Event Admins only', function () {
        $booking = createBooking('approved');
        $requests = [['get', '/checkin'], ['get', '/checkin/search'], ['post', '/checkin/scan'], ['post', "/checkin/bookings/{$booking->id}"]];

        foreach ($requests as [$method, $url]) {
            $this->{$method.'Json'}($url, ['token' => tokenOf($booking)])->assertUnauthorized();
        }

        $this->actingAs($this->admin);
        foreach ($requests as [$method, $url]) {
            $this->{$method.'Json'}($url, ['token' => tokenOf($booking)])->assertForbidden();
        }

        expect($booking->fresh()->status)->toBe(BookingStatus::Approved);
    });

    it('shows each role its own page and sends Event Admins to the scanner after login', function () {
        $this->actingAs($this->operator)->get('/checkin')->assertOk()->assertInertia(fn ($page) => $page->component('checkin/index'));
        $this->get('/checkin/search')->assertOk()->assertInertia(fn ($page) => $page->component('checkin/search')->where('results', null));
        $this->get('/admin')->assertForbidden();
    });

    it('stops a deactivated operator at once', function () {
        $booking = createBooking('approved');
        $this->actingAs($this->operator);
        User::whereKey($this->operator->id)->update(['is_active' => false]);
        app('auth')->forgetGuards();

        $this->postJson('/checkin/scan', ['token' => tokenOf($booking)])->assertUnauthorized();

        expect($booking->fresh()->status)->toBe(BookingStatus::Approved);
    });
});

describe('scanning a QR', function () {
    it('admits an approved ticket and says who it was', function () {
        $booking = createBooking('approved', ['full_name' => 'Budi Santoso']);

        $response = scanAs($this->operator, tokenOf($booking))->assertOk()->assertJson(['outcome' => 'success', 'name' => 'Budi Santoso']);

        $fresh = $booking->fresh();
        expect($fresh->status)->toBe(BookingStatus::CheckedIn)->and($fresh->checked_in_by)->toBe($this->operator->id)
            ->and($fresh->check_in_method)->toBe('scan')->and($fresh->checked_in_at)->not->toBeNull()
            ->and($fresh->qr_token_hash)->toBe($booking->qr_token_hash);
        expect($response->json('at'))->toMatch('#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}:\d{2}$#')->and($response->headers->get('Cache-Control'))->toContain('no-store');

        $log = AuditLog::where('action', 'booking.checked_in')->sole();
        expect($log->actor_id)->toBe($this->operator->id)->and($log->entity_id)->toBe((string) $booking->id)->and($log->changes)->toBe(['method' => 'scan']);
    });

    it('turns the same QR away the second time, with the time of the first', function () {
        $booking = createBooking('approved');
        $first = scanAs($this->operator, tokenOf($booking))->json();

        $second = scanAs($this->operator, tokenOf($booking))->assertOk();

        expect($second->json('outcome'))->toBe('used')->and($second->json('at'))->toBe($first['at'])->and($second->json('name'))->toBeNull();
        expect(AuditLog::where('action', 'booking.checked_in')->count())->toBe(1);
    });

    it('does not admit a cancelled ticket', function () {
        $booking = createBooking('cancelled');

        scanAs($this->operator, tokenOf($booking))->assertJson(['outcome' => 'cancelled', 'name' => null]);

        expect($booking->fresh()->status)->toBe(BookingStatus::Cancelled);
    });

    it('does not know QR codes that were never issued', function (string $token) {
        scanAs($this->operator, $token)->assertOk()->assertJson(['outcome' => 'invalid', 'name' => null, 'at' => null]);

        expect(AuditLog::where('action', 'booking.checked_in')->count())->toBe(0);
    })->with([
        'right shape, never issued' => ['AZQ1.'.'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNO1'],
        'too short' => ['AZQ1.short'],
        'wrong prefix' => ['XXXX.abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNO1'],
        'a web address' => ['https://example.test/ticket/123'],
        'a code number' => ['AZHR000123'],
        'trailing newline' => ["AZQ1.abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNO1\n"],
    ]);

    it('refuses a missing or oversized token without looking anything up', function () {
        $this->actingAs($this->operator)->postJson('/checkin/scan', [])->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->postJson('/checkin/scan', ['token' => str_repeat('a', 201)])->assertUnprocessable();
        $this->postJson('/checkin/scan', ['token' => ['AZQ1.x']])->assertUnprocessable();
        $this->postJson('/checkin/scan', ['token' => '    '])->assertUnprocessable(); // blank after trimming
    });

    it('never admits a person whose booking has no ticket yet or was refused', function (string $status) {
        $booking = createBooking($status);

        expect($booking->qr_token_hash)->toBeNull();
        scanAs($this->operator, app(TicketQr::class)->newToken())->assertJson(['outcome' => 'invalid']);
        expect($booking->fresh()->status->value)->toBe($status);
    })->with(['pending', 'rejected']);

    it('admits again after a Main Admin undid the check-in, with the very same QR', function () {
        $booking = createBooking('approved');
        $token = tokenOf($booking);
        scanAs($this->operator, $token)->assertJson(['outcome' => 'success']);

        $this->actingAs($this->admin)->post("/admin/bookings/{$booking->id}/undo-check-in", ['reason' => 'Salah orang'])->assertSessionHasNoErrors();

        scanAs($this->operator, $token)->assertJson(['outcome' => 'success']);
        expect($booking->fresh()->status)->toBe(BookingStatus::CheckedIn);
    });

    it('limits one operator to 120 scans a minute', function () {
        Cache::flush();

        foreach (range(1, 120) as $_) {
            scanAs($this->operator, 'AZQ1.abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNO1')->assertOk();
        }

        scanAs($this->operator, 'AZQ1.abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNO1')->assertStatus(429);
    });
});

describe('checking in from the list', function () {
    it('admits like a scan but records the manual method', function () {
        $booking = createBooking('approved', ['full_name' => 'Siti Aminah']);

        $this->actingAs($this->operator)->postJson("/checkin/bookings/{$booking->id}")->assertOk()->assertJson(['outcome' => 'success', 'name' => 'Siti Aminah']);

        $fresh = $booking->fresh();
        expect($fresh->status)->toBe(BookingStatus::CheckedIn)->and($fresh->check_in_method)->toBe('manual')->and($fresh->checked_in_by)->toBe($this->operator->id);
        expect(AuditLog::where('action', 'booking.checked_in')->sole()->changes)->toBe(['method' => 'manual']);
    });

    it('gives the same answers for used, cancelled and impossible cases', function () {
        $used = createBooking('checked_in');
        $cancelled = createBooking('cancelled');
        $pending = createBooking('pending');
        $rejected = createBooking('rejected');
        $this->actingAs($this->operator);

        $this->postJson("/checkin/bookings/{$used->id}")->assertJson(['outcome' => 'used']);
        $this->postJson("/checkin/bookings/{$cancelled->id}")->assertJson(['outcome' => 'cancelled']);
        $this->postJson("/checkin/bookings/{$pending->id}")->assertJson(['outcome' => 'invalid']);
        $this->postJson("/checkin/bookings/{$rejected->id}")->assertJson(['outcome' => 'invalid']);
        $this->postJson('/checkin/bookings/999999')->assertJson(['outcome' => 'invalid']);
        $this->postJson('/checkin/bookings/abc')->assertNotFound();

        expect(AuditLog::where('action', 'booking.checked_in')->count())->toBe(0)->and($pending->fresh()->status)->toBe(BookingStatus::Pending);
    });

    it('admits only once when a scan and a manual check-in arrive for the same person', function () {
        $booking = createBooking('approved');
        $this->actingAs($this->operator);

        $manual = $this->postJson("/checkin/bookings/{$booking->id}")->json('outcome');
        $scan = $this->postJson('/checkin/scan', ['token' => tokenOf($booking)])->json('outcome');

        expect([$manual, $scan])->toBe(['success', 'used']);
        expect(AuditLog::where('action', 'booking.checked_in')->count())->toBe(1);
    });
});

describe('searching for a participant', function () {
    beforeEach(fn () => $this->actingAs($this->operator));

    function found(TestResponse $response): array
    {
        return collect($response->original->getData()['page']['props']['results']['data'] ?? [])->pluck('id')->all();
    }

    it('needs at least two characters', function () {
        $this->get('/checkin/search?q=a')->assertInertia(fn ($page) => $page->where('results', null)->where('min_query', 2));
        $this->get('/checkin/search')->assertInertia(fn ($page) => $page->where('results', null));
    });

    it('finds by name or code without caring about case, and escapes wildcards', function () {
        $budi = createBooking('approved', ['full_name' => 'Budi Santoso', 'agency_code' => 'AZHR004242']);
        createBooking('approved', ['full_name' => 'Orang Lain']);

        expect(found($this->get('/checkin/search?q=budi')))->toBe([$budi->id])
            ->and(found($this->get('/checkin/search?q=azhr004242')))->toBe([$budi->id])
            ->and(found($this->get('/checkin/search?q=SANTOSO')))->toBe([$budi->id])
            ->and(found($this->get('/checkin/search?q=%25%25')))->toBe([])
            ->and(found($this->get('/checkin/search?q=tidak-ada')))->toBe([]);
    });

    it('shows attendance state but never contact details, payments or secrets', function () {
        $booking = createBooking('checked_in', ['full_name' => 'Budi Santoso', 'email' => 'rahasia@example.test']);

        $response = $this->get('/checkin/search?q=budi');

        $response->assertInertia(fn ($page) => $page
            ->where('results.data.0.status', 'checked_in')->where('results.data.0.can_check_in', false)
            ->where('results.data.0.ticket', 'Early Bird 1')->has('results.data.0.checked_in_at'));
        $content = $response->getContent();
        foreach (['rahasia@example.test', 'proofs/', $booking->qr_token_hash, 'price_idr', '150000', 'Memorial Partner'] as $private) {
            expect($content)->not->toContain($private);
        }
    });

    it('lets only approved tickets be checked in, and labels the rest', function () {
        $approved = createBooking('approved', ['full_name' => 'Peserta Uji A']);
        createBooking('pending', ['full_name' => 'Peserta Uji B']);
        createBooking('cancelled', ['full_name' => 'Peserta Uji C']);

        $this->get('/checkin/search?q=Peserta Uji')->assertInertia(function ($page) use ($approved) {
            $rows = collect($page->toArray()['props']['results']['data'])->keyBy('full_name');

            expect($rows['Peserta Uji A']['can_check_in'])->toBeTrue()->and($rows['Peserta Uji A']['id'])->toBe($approved->id)
                ->and($rows['Peserta Uji B']['can_check_in'])->toBeFalse()->and($rows['Peserta Uji C']['finished'])->toBeTrue();
        });
    });

    it('puts the live booking of a code before its finished attempts', function () {
        $old = createBooking('rejected', ['agency_code' => 'AZHR000777']);
        $live = createBooking('approved', ['agency_code' => 'AZHR000777']);
        $cancelled = createBooking('cancelled', ['agency_code' => 'AZHR000777']);

        expect(found($this->get('/checkin/search?q=AZHR000777')))->toBe([$live->id, $cancelled->id, $old->id]);
        $this->get('/checkin/search?q=AZHR000777')->assertInertia(fn ($page) => $page
            ->where('results.data.0.finished', false)->where('results.data.1.finished', true)->where('results.data.1.status_label', 'Dibatalkan'));
    });

    it('pages 15 at a time and keeps the search in the links', function () {
        foreach (range(1, 17) as $_) {
            createBooking('approved', ['full_name' => 'Peserta Banyak']);
        }

        $this->get('/checkin/search?q=Banyak')->assertInertia(fn ($page) => $page
            ->has('results.data', 15)->where('results.total', 17)
            ->where('results.next_page_url', fn ($url) => str_contains($url, 'q=Banyak') && str_contains($url, 'page=2')));
    });
});

describe('undoing a check-in (Main Admin)', function () {
    beforeEach(fn () => $this->actingAs($this->admin));

    it('returns the ticket to approved, keeps the QR and the agency lock, and remembers the original check-in', function () {
        $booking = createBooking('approved', ['agency_code' => 'AZHR000555']);
        $hash = $booking->qr_token_hash;
        scanAs($this->operator, tokenOf($booking));
        $original = $booking->fresh();
        $this->actingAs($this->admin);

        $this->post("/admin/bookings/{$booking->id}/undo-check-in", ['reason' => 'Salah orang'])->assertSessionHasNoErrors()->assertSessionHas('status');

        $fresh = $booking->fresh();
        expect($fresh->status)->toBe(BookingStatus::Approved)->and($fresh->checked_in_at)->toBeNull()->and($fresh->checked_in_by)->toBeNull()
            ->and($fresh->check_in_method)->toBeNull()->and($fresh->qr_token_hash)->toBe($hash);

        $log = AuditLog::where('action', 'booking.check_in_undone')->sole();
        expect($log->actor_id)->toBe($this->admin->id)->and($log->changes['reason'])->toBe('Salah orang')
            ->and($log->changes['checked_in_by'])->toBe($this->operator->id)->and($log->changes['method'])->toBe('scan')
            ->and($log->changes['checked_in_at'])->toBe($original->checked_in_at->toIso8601String());

        // The code stays reserved: nobody else can take a second booking for it.
        expect(fn () => createBooking('pending', ['agency_code' => 'AZHR000555']))->toThrow(QueryException::class);
    });

    it('needs a reason', function () {
        $booking = createBooking('checked_in');

        $this->post("/admin/bookings/{$booking->id}/undo-check-in", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("/admin/bookings/{$booking->id}/undo-check-in", ['reason' => 'ab'])->assertSessionHasErrors('reason');

        expect($booking->fresh()->status)->toBe(BookingStatus::CheckedIn);
    });

    it('only works on a checked-in ticket', function (string $status) {
        $booking = createBooking($status);

        $this->post("/admin/bookings/{$booking->id}/undo-check-in", ['reason' => 'Alasan apa pun'])->assertSessionHasErrors('action');

        expect($booking->fresh()->status->value)->toBe($status)->and(AuditLog::where('action', 'booking.check_in_undone')->count())->toBe(0);
    })->with(['pending', 'approved', 'rejected', 'cancelled']);

    it('cannot be done by the Event Admin who made the check-in', function () {
        $booking = createBooking('checked_in');

        $this->actingAs($this->operator)->post("/admin/bookings/{$booking->id}/undo-check-in", ['reason' => 'Salah'])->assertForbidden();

        expect($booking->fresh()->status)->toBe(BookingStatus::CheckedIn);
    });

    it('still refuses to cancel a checked-in ticket: undoing is the only way back', function () {
        $booking = createBooking('checked_in');

        $this->post("/admin/bookings/{$booking->id}/cancel", ['reason' => 'Alasan apa pun'])->assertSessionHasErrors('action');

        expect($booking->fresh()->status)->toBe(BookingStatus::CheckedIn);
    });

    it('shows the attendance on the booking page, with who, how and the undo in the history', function () {
        $booking = createBooking('approved');
        scanAs($this->operator, tokenOf($booking));
        $this->actingAs($this->admin)->post("/admin/bookings/{$booking->id}/undo-check-in", ['reason' => 'Salah orang']);
        scanAs($this->operator, tokenOf($booking));
        $this->actingAs($this->admin);

        $this->get("/admin/bookings/{$booking->id}")->assertInertia(fn ($page) => $page
            ->where('booking.status', 'checked_in')->where('booking.checked_in_by', 'Petugas Pintu')->where('booking.check_in_method', 'Pemindai QR')
            ->where('history', fn ($history) => collect($history)->pluck('action')->all() === ['Check-in', 'Check-in dibatalkan', 'Check-in']
                && str_contains($history[1]['detail'], 'Alasan: Salah orang') && str_contains($history[1]['detail'], 'Petugas Pintu')
                && $history[0]['detail'] === 'Cara: Pemindai QR'));
    });
});
