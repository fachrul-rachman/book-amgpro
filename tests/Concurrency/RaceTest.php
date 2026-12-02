<?php

/*
 * Real competition: each contender is a separate PHP process with its own database connection, all released at the
 * same instant. Nothing here is wrapped in a transaction (the data really is committed), so the database itself has
 * to decide who wins. Sequential duplicate requests would prove nothing about that.
 */

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\TicketQr;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

beforeEach(function () {
    resetDatabase();
    $this->operator = User::factory()->eventAdmin()->create();
    $this->admin = User::factory()->mainAdmin()->create();
});

afterEach(fn () => resetDatabase()); // leave a clean, seeded database for whatever runs next

/**
 * Runs the given [action, argument] pairs as simultaneous processes.
 *
 * @param  list<array{0: string, 1: string}>  $contenders
 * @return list<array<string, mixed>>
 */
function race(array $contenders): array
{
    $startAt = microtime(true) + 3.0; // everyone is booted by then
    $processes = array_map(
        fn (array $c) => new Process([PHP_BINARY, __DIR__.'/probe.php', $c[0], $c[1], sprintf('%.4F', $startAt)], base_path(), timeout: 90),
        $contenders,
    );

    foreach ($processes as $process) {
        $process->start();
    }

    return array_map(function (Process $process) {
        $process->wait();

        return json_decode(trim($process->getOutput()), true) ?? ['outcome' => 'PROBE FAILED: '.$process->getErrorOutput().$process->getOutput()];
    }, $processes);
}

function outcomes(array $results): array
{
    $counts = array_count_values(array_column($results, 'outcome'));
    ksort($counts);

    return $counts;
}

it('admits a person exactly once when eight scanners read the same QR at the same moment', function () {
    $booking = createBooking('approved');
    $token = app(TicketQr::class)->decrypt($booking->qr_token_ciphertext);

    $results = race(array_fill(0, 8, ['scan', $token]));

    expect(outcomes($results))->toBe(['success' => 1, 'used' => 7]);
    expect(Booking::find($booking->id)->status->value)->toBe('checked_in')
        ->and(AuditLog::where('action', 'booking.checked_in')->count())->toBe(1);
    // Everyone told "used" saw the same moment, the one the winner committed.
    expect(collect($results)->where('outcome', 'used')->pluck('at')->unique()->count())->toBe(1);
});

it('admits once when scanners and manual check-ins compete for the same person', function () {
    $booking = createBooking('approved');
    $token = app(TicketQr::class)->decrypt($booking->qr_token_ciphertext);

    $results = race([['scan', $token], ['manual', (string) $booking->id], ['scan', $token], ['manual', (string) $booking->id], ['scan', $token], ['manual', (string) $booking->id]]);

    expect(outcomes($results))->toBe(['success' => 1, 'used' => 5]);
    expect(AuditLog::where('action', 'booking.checked_in')->count())->toBe(1);
});

it('admits each person once when two bulk groups overlap in reverse order and a scanner joins', function () {
    $first = createBooking('approved');
    $second = createBooking('approved');
    $token = app(TicketQr::class)->decrypt($first->qr_token_ciphertext);

    [$one, $two, $scan] = race([
        ['bulk-check-in', "{$first->id},{$second->id}"],
        ['bulk-check-in', "{$second->id},{$first->id}"],
        ['scan', $token],
    ]);

    expect(outcomes([...$one['results'], ...$two['results'], $scan]))->toBe(['success' => 2, 'used' => 3])
        ->and(AuditLog::where('action', 'booking.checked_in')->count())->toBe(2);
});

it('lets two different people in at the same time: contention is per ticket', function () {
    $one = createBooking('approved');
    $two = createBooking('approved');
    $qr = app(TicketQr::class);

    $results = race([['scan', $qr->decrypt($one->qr_token_ciphertext)], ['scan', $qr->decrypt($two->qr_token_ciphertext)]]);

    expect(outcomes($results))->toBe(['success' => 2]);
});

it('produces exactly one winner when a cancellation and four check-ins collide', function () {
    $booking = createBooking('approved');
    $token = app(TicketQr::class)->decrypt($booking->qr_token_ciphertext);

    $results = race([['cancel', (string) $booking->id], ['cancel', (string) $booking->id], ['scan', $token], ['scan', $token], ['manual', (string) $booking->id], ['scan', $token]]);

    $final = Booking::find($booking->id)->status->value;
    $successes = collect($results)->where('outcome', 'success')->count();
    expect($successes)->toBe(1)->and($final)->toBeIn(['checked_in', 'cancelled']);

    if ($final === 'checked_in') {
        expect(collect($results)->where('outcome', 'cancelled')->count())->toBe(0);
        expect(collect($results)->whereIn('outcome', ['used', 'refused'])->count())->toBe(5); // the cancellations were refused
    } else {
        // Cancelled first: nobody was admitted, and the late scanners were told the ticket is void.
        expect(NotificationDelivery::where('kind', 'cancelled')->count())->toBe(1)->and(AuditLog::where('action', 'booking.checked_in')->count())->toBe(0);
    }
});

it('approves a pending booking once, however many admins click at the same moment', function () {
    $booking = createBooking('pending');

    $results = race(array_fill(0, 6, ['approve', (string) $booking->id]));

    expect(outcomes($results))->toBe(['refused' => 5, 'success' => 1]);
    expect(Booking::find($booking->id)->status->value)->toBe('approved')
        ->and(NotificationDelivery::where('booking_id', $booking->id)->count())->toBe(1)
        ->and(AuditLog::where('action', 'booking.approved')->count())->toBe(1);
});

it('lets exactly one of approve and reject win', function () {
    $booking = createBooking('pending');

    $results = race([['approve', (string) $booking->id], ['reject', (string) $booking->id], ['approve', (string) $booking->id], ['reject', (string) $booking->id]]);

    expect(outcomes($results)['success'])->toBe(1);
    $status = Booking::find($booking->id)->status->value;
    expect($status)->toBeIn(['approved', 'rejected'])->and(NotificationDelivery::where('booking_id', $booking->id)->count())->toBe(1);
    // The loser left no trace: no QR on a rejected booking, no rejection data on an approved one.
    $row = Booking::find($booking->id);
    expect($status === 'rejected' ? $row->qr_token_hash : $row->rejection_reason)->toBeNull();
});

it('lets one of several simultaneous free registrations for the same agency through', function () {
    DB::table('eligible_agencies')->insert(['agency_code' => 'AZHR000123', 'full_name' => 'Budi Santoso', 'level' => 'Gold', 'created_at' => now(), 'updated_at' => now()]);

    $results = race(array_fill(0, 6, ['register-free', '000123']));

    expect(outcomes($results))->toBe(['refused' => 5, 'success' => 1]);
    expect(Booking::where('agency_code', 'AZHR000123')->count())->toBe(1)->and(NotificationDelivery::count())->toBe(1);
});
