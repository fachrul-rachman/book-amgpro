<?php

use App\Actions\BookingTransitions;
use App\Enums\BookingStatus;
use App\Exceptions\BookingActionRejected;
use App\Jobs\SendNotification;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\Outbox;
use App\Services\TicketQr;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Queue::fake();
    $this->admin = User::factory()->mainAdmin()->create();
});

function post_action(string $action, Booking $booking, array $data = []): TestResponse
{
    return test()->actingAs(test()->admin)->from('/admin/bookings/'.$booking->id)->post("/admin/bookings/{$booking->id}/{$action}", $data);
}

describe('approve', function () {
    it('issues the QR, queues the ticket email and records who did it', function () {
        $booking = createBooking('pending', ['email' => 'budi@example.test']);

        post_action('approve', $booking)->assertRedirect('/admin/bookings/'.$booking->id)->assertSessionHas('status');

        $fresh = $booking->fresh();
        $token = app(TicketQr::class)->decrypt($fresh->qr_token_ciphertext);
        expect($fresh->status)->toBe(BookingStatus::Approved)
            ->and($fresh->approved_by)->toBe($this->admin->id)
            ->and($fresh->approved_at)->not->toBeNull()
            ->and($token)->toMatch(TicketQr::FORMAT)
            ->and($fresh->qr_token_hash)->toBe(hash('sha256', $token));

        $delivery = NotificationDelivery::sole();
        expect($delivery->kind->value)->toBe('approved')->and($delivery->status->value)->toBe('queued')
            ->and($delivery->recipient)->toBe('budi@example.test')
            ->and($delivery->deduplication_key)->toBe("booking:{$booking->id}:approved");
        Queue::assertPushed(SendNotification::class, fn ($job) => $job->deliveryId === $delivery->id);

        $log = AuditLog::where('action', 'booking.approved')->sole();
        expect($log->actor_id)->toBe($this->admin->id)->and($log->entity_id)->toBe((string) $booking->id);
    });

    it('never exposes the QR secret to the browser', function () {
        $booking = createBooking('approved');
        $token = app(TicketQr::class)->decrypt($booking->qr_token_ciphertext);

        $page = $this->actingAs($this->admin)->get('/admin/bookings/'.$booking->id)->assertOk();

        expect($page->getContent())->not->toContain($token)->not->toContain($booking->qr_token_hash)
            ->not->toContain($booking->qr_token_ciphertext)->not->toContain('proofs/');
    });

    it('applies once even when clicked twice', function () {
        $booking = createBooking('pending');

        post_action('approve', $booking);
        post_action('approve', $booking)->assertSessionHasErrors('action');

        expect(NotificationDelivery::count())->toBe(1)->and(AuditLog::where('action', 'booking.approved')->count())->toBe(1);
    });

    it('refuses a booking another admin already moved on, using no stale data', function () {
        $booking = createBooking('pending');
        Booking::whereKey($booking->id)->update(['status' => 'rejected', 'rejected_at' => now(), 'rejection_reason' => 'x']);

        expect(fn () => app(BookingTransitions::class)->approve($booking, $this->admin))->toThrow(BookingActionRejected::class);

        $fresh = $booking->fresh();
        expect($fresh->status)->toBe(BookingStatus::Rejected)->and($fresh->qr_token_hash)->toBeNull()
            ->and(NotificationDelivery::count())->toBe(0);
    });

    it('only works on pending bookings', function (string $status) {
        $booking = createBooking($status);

        post_action('approve', $booking)->assertSessionHasErrors('action');
        expect($booking->fresh()->status->value)->toBe($status)->and(NotificationDelivery::count())->toBe(0);
    })->with(['approved', 'rejected', 'cancelled', 'checked_in']);

    it('rolls everything back if the email intent cannot be recorded', function () {
        $booking = createBooking('pending');
        $this->partialMock(Outbox::class)->shouldReceive('queue')->andThrow(new RuntimeException('db down'));

        expect(fn () => app(BookingTransitions::class)->approve($booking, $this->admin))->toThrow(RuntimeException::class);

        $fresh = $booking->fresh();
        expect($fresh->status)->toBe(BookingStatus::Pending)->and($fresh->qr_token_hash)->toBeNull()
            ->and(AuditLog::where('action', 'booking.approved')->count())->toBe(0);
    });
});

describe('reject', function () {
    it('needs a reason, stores it, queues the email and frees the agency code', function () {
        $booking = createBooking('pending', ['agency_code' => 'AZHR000777']);

        post_action('reject', $booking, ['reason' => ''])->assertSessionHasErrors('reason');
        post_action('reject', $booking, ['reason' => 'ab'])->assertSessionHasErrors('reason');
        expect($booking->fresh()->status)->toBe(BookingStatus::Pending);

        post_action('reject', $booking, ['reason' => 'Nominal transfer tidak sesuai'])->assertSessionHasNoErrors();

        $fresh = $booking->fresh();
        expect($fresh->status)->toBe(BookingStatus::Rejected)->and($fresh->rejection_reason)->toBe('Nominal transfer tidak sesuai')
            ->and($fresh->rejected_by)->toBe($this->admin->id)->and($fresh->qr_token_hash)->toBeNull();
        expect(NotificationDelivery::sole()->kind->value)->toBe('rejected');
        expect(AuditLog::where('action', 'booking.rejected')->sole()->changes)->toBe(['reason' => 'Nominal transfer tidak sesuai']);

        // The code is free again: a new attempt for the same agency is allowed, history is kept.
        createBooking('pending', ['agency_code' => 'AZHR000777']);
        expect(Booking::where('agency_code', 'AZHR000777')->count())->toBe(2);
    });

    it('only works on pending bookings', function (string $status) {
        $booking = createBooking($status);

        post_action('reject', $booking, ['reason' => 'Alasan apa pun'])->assertSessionHasErrors('action');
        expect($booking->fresh()->status->value)->toBe($status);
    })->with(['approved', 'rejected', 'cancelled', 'checked_in']);
});

describe('cancel', function () {
    it('needs a reason, invalidates the ticket, queues the email and frees the agency code', function () {
        $booking = createBooking('approved', ['agency_code' => 'AZHR000888']);

        post_action('cancel', $booking, ['reason' => ''])->assertSessionHasErrors('reason');
        post_action('cancel', $booking, ['reason' => 'Peserta berhalangan'])->assertSessionHasNoErrors();

        $fresh = $booking->fresh();
        expect($fresh->status)->toBe(BookingStatus::Cancelled)->and($fresh->cancellation_reason)->toBe('Peserta berhalangan')
            ->and($fresh->cancelled_by)->toBe($this->admin->id);
        expect(NotificationDelivery::sole()->kind->value)->toBe('cancelled');

        createBooking('pending', ['agency_code' => 'AZHR000888']);
        expect(Booking::where('agency_code', 'AZHR000888')->count())->toBe(2);
    });

    it('only works on approved tickets: checked-in is final', function (string $status) {
        $booking = createBooking($status);

        post_action('cancel', $booking, ['reason' => 'Alasan apa pun'])->assertSessionHasErrors('action');
        expect($booking->fresh()->status->value)->toBe($status);
    })->with(['pending', 'rejected', 'cancelled', 'checked_in']);
});

describe('correct participant data', function () {
    it('changes only name and email and keeps the old values in the history', function () {
        $booking = createBooking('approved', ['full_name' => 'Budi Santso', 'email' => 'budi@salah.test']);

        $this->actingAs($this->admin)->patch("/admin/bookings/{$booking->id}", [
            'full_name' => 'Budi Santoso', 'email' => 'Budi@Benar.test', 'agency_code' => 'AZHR999999', 'price_idr' => 1,
        ])->assertSessionHasNoErrors();

        $fresh = $booking->fresh();
        expect($fresh->full_name)->toBe('Budi Santoso')->and($fresh->email)->toBe('budi@benar.test')
            ->and($fresh->agency_code)->toBe($booking->agency_code)->and($fresh->price_idr)->toBe(150000)
            ->and($fresh->status)->toBe(BookingStatus::Approved);
        expect(AuditLog::where('action', 'booking.corrected')->sole()->changes)->toEqual([
            'full_name' => ['Budi Santso', 'Budi Santoso'], 'email' => ['budi@salah.test', 'budi@benar.test'],
        ]);
    });

    it('writes no history when nothing changed, and rejects a bad email', function () {
        $booking = createBooking('pending', ['full_name' => 'Budi', 'email' => 'budi@example.test']);

        $this->actingAs($this->admin)->patch("/admin/bookings/{$booking->id}", ['full_name' => 'Budi', 'email' => 'budi@example.test']);
        $this->actingAs($this->admin)->patch("/admin/bookings/{$booking->id}", ['full_name' => 'Budi', 'email' => 'bukan-email'])->assertSessionHasErrors('email');

        expect(AuditLog::where('action', 'booking.corrected')->count())->toBe(0);
    });

    it('corrects the director and WhatsApp number without exposing their values in the audit log', function (string $phone) {
        $booking = createBooking();
        expect($booking->memorial_director_name)->toBe('-');
        $url = route('admin.bookings.update', $booking);
        $input = ['full_name' => $booking->full_name, 'email' => $booking->email];

        $this->actingAs($this->admin)->patch($url, [...$input, 'memorial_director_name' => 'Director Baru', 'whatsapp_phone' => $phone])
            ->assertSessionHasNoErrors();

        expect($booking->refresh()->memorial_director_name)->toBe('Director Baru')
            ->and($booking->whatsapp_phone)->toBe('6281234567890')
            ->and($booking->whatsapp_opt_in)->toBeFalse()
            ->and(AuditLog::where('action', 'booking.corrected')->sole()->changes)->toEqual([
                'whatsapp_phone' => true, 'memorial_director_name' => true,
            ]);

        $this->get($url)->assertInertia(fn ($page) => $page
            ->where('booking.memorial_director_name', 'Director Baru')
            ->where('booking.whatsapp_phone', '081234567890')
            ->where('history.0.detail', fn ($detail) => str_contains($detail, 'Nama Memorial Director diperbarui')
                && str_contains($detail, 'Nomor WhatsApp diperbarui')));

        $this->patch($url, [...$input, 'memorial_director_name' => '-', 'whatsapp_phone' => '0812'])
            ->assertSessionHasErrors(['memorial_director_name', 'whatsapp_phone']);
        expect($booking->refresh()->memorial_director_name)->toBe('Director Baru')
            ->and($booking->whatsapp_phone)->toBe('6281234567890');
    })->with(['081234567890', '6281234567890', '+62 812-3456-7890']);
});

describe('resend', function () {
    it('queues the same ticket to the current email without touching status or QR', function () {
        $booking = createBooking('approved', ['email' => 'lama@example.test']);
        Booking::whereKey($booking->id)->update(['email' => 'baru@example.test']);

        post_action('resend', $booking)->assertSessionHasNoErrors();
        post_action('resend', $booking)->assertSessionHasNoErrors();

        $fresh = $booking->fresh();
        expect($fresh->status)->toBe(BookingStatus::Approved)->and($fresh->qr_token_hash)->toBe($booking->qr_token_hash);

        $deliveries = NotificationDelivery::all();
        expect($deliveries)->toHaveCount(2)
            ->and($deliveries->pluck('recipient')->unique()->all())->toBe(['baru@example.test'])
            ->and($deliveries->pluck('kind.value')->unique()->all())->toBe(['resend'])
            ->and($deliveries->pluck('deduplication_key')->unique())->toHaveCount(2);
        expect(AuditLog::where('action', 'booking.ticket_resent')->count())->toBe(2);
    });

    it('works for checked-in tickets and refuses everything else', function () {
        post_action('resend', createBooking('checked_in'))->assertSessionHasNoErrors();

        foreach (['pending', 'rejected', 'cancelled'] as $status) {
            post_action('resend', createBooking($status))->assertSessionHasErrors('action');
        }

        expect(NotificationDelivery::count())->toBe(1);
    });
});

it('keeps every action away from guests and Event Admins', function () {
    $booking = createBooking('pending');
    $routes = ['approve', 'reject', 'cancel', 'resend'];

    foreach ($routes as $route) {
        $this->post("/admin/bookings/{$booking->id}/{$route}", ['reason' => 'abc'])->assertRedirect('/login');
    }

    $this->actingAs(User::factory()->eventAdmin()->create());
    foreach ($routes as $route) {
        $this->post("/admin/bookings/{$booking->id}/{$route}", ['reason' => 'abc'])->assertForbidden();
    }
    $this->patch("/admin/bookings/{$booking->id}", ['full_name' => 'X', 'email' => 'x@example.test'])->assertForbidden();

    expect($booking->fresh()->status)->toBe(BookingStatus::Pending)->and(NotificationDelivery::count())->toBe(0);
});
