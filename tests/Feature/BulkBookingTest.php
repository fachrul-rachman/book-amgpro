<?php

use App\Models\AuditLog;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\TicketQr;

it('approves pending bookings once and reports stale or absent bookings separately', function () {
    $admin = User::factory()->mainAdmin()->create();
    $first = createBooking();
    $second = createBooking();
    $stale = createBooking('rejected');
    $url = route('admin.bookings.bulk-approve');
    $ids = [$first->id, $stale->id, $second->id, $second->id + 5000];

    $this->actingAs($admin)->postJson($url, ['ids' => $ids])->assertOk()->assertExactJson(['results' => [
        ['id' => $first->id, 'outcome' => 'success'],
        ['id' => $stale->id, 'outcome' => 'skipped'],
        ['id' => $second->id, 'outcome' => 'success'],
        ['id' => $ids[3], 'outcome' => 'skipped'],
    ]]);
    $this->postJson($url, ['ids' => [$first->id]])->assertOk()->assertJsonPath('results.0.outcome', 'skipped');

    expect(NotificationDelivery::query()->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'booking.approved')->count())->toBe(2);
});

it('checks in remaining approved bookings and skips a previously scanned ticket and a cancelled ticket', function () {
    $operator = User::factory()->eventAdmin()->create();
    $scanned = createBooking('approved');
    $ready = createBooking('approved');
    $cancelled = createBooking('cancelled');
    $this->actingAs($operator)->postJson(route('checkin.scan'), [
        'token' => app(TicketQr::class)->decrypt($scanned->qr_token_ciphertext),
    ])->assertJsonPath('outcome', 'success');

    $this->postJson(route('checkin.bulk'), ['ids' => [$scanned->id, $ready->id, $cancelled->id]])->assertOk()->assertExactJson(['results' => [
        ['id' => $scanned->id, 'outcome' => 'used'],
        ['id' => $ready->id, 'outcome' => 'success'],
        ['id' => $cancelled->id, 'outcome' => 'cancelled'],
    ]]);
    expect($ready->refresh()->check_in_method)->toBe('manual')
        ->and(AuditLog::query()->where('action', 'booking.checked_in')->count())->toBe(2);
});

it('enforces each bulk role and refuses repeated IDs', function () {
    $ids = [1, 1];
    $this->actingAs(User::factory()->mainAdmin()->create())
        ->postJson(route('checkin.bulk'), ['ids' => $ids])->assertForbidden();
    $this->postJson(route('admin.bookings.bulk-approve'), ['ids' => $ids])->assertUnprocessable()->assertJsonValidationErrors('ids.0');
    $this->actingAs(User::factory()->eventAdmin()->create())
        ->postJson(route('admin.bookings.bulk-approve'), ['ids' => $ids])->assertForbidden();
    $this->postJson(route('checkin.bulk'), ['ids' => $ids])->assertUnprocessable()->assertJsonValidationErrors('ids.0');
});
