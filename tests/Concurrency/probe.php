<?php

/*
 * One competing request, run as its own PHP process (own database connection) by the race tests.
 *
 *   php probe.php <action> <argument> <start-at-unix-time-with-microseconds>
 *
 * Every process boots, then waits for the same start time, so they hit the database together.
 * It prints one line of JSON and refuses to run on anything but a *_test database.
 */

use App\Actions\BookingTransitions;
use App\Actions\CheckInBooking;
use App\Actions\RegisterFreeBooking;
use App\Exceptions\BookingActionRejected;
use App\Exceptions\RegistrationRejected;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! str_ends_with(DB::connection()->getDatabaseName(), '_test')) {
    fwrite(STDERR, "refusing: not a test database\n");
    exit(2);
}

[, $action, $argument, $startAt] = $argv;

$operator = User::query()->where('role', 'event_admin')->firstOrFail();
$admin = User::query()->where('role', 'main_admin')->firstOrFail();
auth()->login($admin);

while (microtime(true) < (float) $startAt) {
    usleep(100);
}

/** Runs an action that returns nothing; reaching the end means it succeeded. */
$succeeded = function (Closure $action): array {
    $action();

    return ['outcome' => 'success'];
};

try {
    $result = match ($action) {
        'scan' => app(CheckInBooking::class)->scan($argument, $operator),
        'manual' => app(CheckInBooking::class)->manual((int) $argument, $operator),
        'bulk-check-in' => ['results' => app(CheckInBooking::class)->manualMany(array_map('intval', explode(',', $argument)), $operator)],
        'cancel' => $succeeded(fn () => app(BookingTransitions::class)->cancel(Booking::findOrFail((int) $argument), $admin, 'Uji balapan')),
        'approve' => $succeeded(fn () => app(BookingTransitions::class)->approve(Booking::findOrFail((int) $argument), $admin)),
        'reject' => $succeeded(fn () => app(BookingTransitions::class)->reject(Booking::findOrFail((int) $argument), $admin, 'Uji balapan')),
        'register-free' => $succeeded(fn () => app(RegisterFreeBooking::class)->handle($argument, 'Director Uji', 'peserta@example.test', '6281234567890')),
    };
} catch (BookingActionRejected|RegistrationRejected) {
    $result = ['outcome' => 'refused'];
}

echo json_encode($result), "\n";
