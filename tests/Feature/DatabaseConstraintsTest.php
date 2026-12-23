<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** The database itself must refuse the statement (savepoint keeps the test transaction usable). */
function rejects(Closure $statement): void
{
    expect(fn () => DB::transaction($statement))->toThrow(QueryException::class);
}

function ticketTypeId(string $code): int
{
    return DB::table('ticket_types')->where('code', $code)->value('id');
}

function schedule(string $code, string $start, string $end, int $price = 100000): void
{
    DB::table('ticket_types')->where('code', $code)->update([
        'starts_at' => $start, 'ends_at' => $end, 'price_idr' => $code === 'free' ? 0 : $price,
    ]);
}

/** @param  array<string, mixed>  $overrides */
function insertBooking(array $overrides = []): void
{
    DB::table('bookings')->insert([
        'agency_code' => 'AZHR0001',
        'full_name' => 'Peserta Uji',
        'email' => 'uji@example.test',
        'level' => 'Memorial Partner',
        'ticket_type_id' => ticketTypeId('free'),
        'price_idr' => 0,
        'status' => 'pending',
        'created_at' => now(),
        'updated_at' => now(),
        ...$overrides,
    ]);
}

/** Columns that make a booking a valid "approved" one. */
function approved(): array
{
    return ['status' => 'approved', 'approved_at' => now(), 'qr_token_hash' => bin2hex(random_bytes(16)), 'qr_token_ciphertext' => 'cipher'];
}

describe('seed data', function () {
    it('has the three fixed ticket types, unscheduled, and one empty settings row', function () {
        expect(DB::table('ticket_types')->orderBy('code')->pluck('code')->all())->toBe(['early_bird_1', 'early_bird_2', 'free'])
            ->and(DB::table('ticket_types')->whereNotNull('starts_at')->count())->toBe(0)
            ->and(DB::table('event_settings')->pluck('id')->all())->toBe([1]);
    });

    it('allows only one settings row and only the three ticket types', function () {
        rejects(fn () => DB::table('event_settings')->insert(['id' => 2]));
        rejects(fn () => DB::table('ticket_types')->insert(['code' => 'vip', 'price_idr' => 0]));
    });
});

describe('ticket phases', function () {
    it('allows adjacent phases and many unscheduled ones', function () {
        schedule('early_bird_1', '2026-12-01 00:00:00+00', '2026-12-10 00:00:00+00');
        schedule('early_bird_2', '2026-12-10 00:00:00+00', '2026-12-20 00:00:00+00', 150000);

        expect(DB::table('ticket_types')->whereNotNull('starts_at')->count())->toBe(2);
    });

    it('rejects overlapping phases', function () {
        schedule('early_bird_1', '2026-12-01 00:00:00+00', '2026-12-10 00:00:00+00');

        rejects(fn () => schedule('early_bird_2', '2026-12-09 23:59:59+00', '2026-12-20 00:00:00+00'));
    });

    it('rejects bad intervals', function (?string $start, ?string $end) {
        rejects(fn () => DB::table('ticket_types')->where('code', 'early_bird_1')
            ->update(['starts_at' => $start, 'ends_at' => $end, 'price_idr' => 1000]));
    })->with([
        'end before start' => ['2026-12-10 00:00:00+00', '2026-12-01 00:00:00+00'],
        'zero length' => ['2026-12-10 00:00:00+00', '2026-12-10 00:00:00+00'],
        'start only' => ['2026-12-10 00:00:00+00', null],
        'end only' => [null, '2026-12-10 00:00:00+00'],
    ]);

    it('enforces price rules', function () {
        rejects(fn () => DB::table('ticket_types')->where('code', 'free')->update(['price_idr' => 1]));
        rejects(fn () => DB::table('ticket_types')->where('code', 'early_bird_1')->update(['price_idr' => -1]));
        rejects(fn () => schedule('early_bird_1', '2026-12-01 00:00:00+00', '2026-12-10 00:00:00+00', 0));
    });
});

describe('eligible agencies', function () {
    it('accepts canonical codes only', function (string $code, bool $valid) {
        $insert = fn () => DB::table('eligible_agencies')->insert([
            'agency_code' => $code, 'full_name' => 'Nama', 'level' => 'Gold', 'created_at' => now(), 'updated_at' => now(),
        ]);

        if ($valid) {
            expect($insert())->toBeTrue();
            insertBooking(['agency_code' => $code]);
            expect(DB::table('bookings')->where('agency_code', $code)->exists())->toBeTrue();
        } else {
            rejects($insert);
            rejects(fn () => insertBooking(['agency_code' => $code]));
        }
    })->with([
        'leading zeros kept' => ['AZHR000123', true],
        'ten digits' => ['AZHR1234567890', true],
        'eleven digits' => ['AZHR12345678901', false],
        'no digits' => ['AZHR', false],
        'lowercase prefix' => ['azhr123', false],
        'basic with leading zeros' => ['BASIC000123', true],
        'basic ten digits' => ['BASIC1234567890', true],
        'basic eleven digits' => ['BASIC12345678901', false],
        'basic no digits' => ['BASIC', false],
        'basic with hyphen' => ['BASIC-1234', false],
        'basic lowercase' => ['Basic123', false],
        'whitespace' => [' AZHR123', false],
        'wrong prefix' => ['ABCD123', false],
    ]);

    it('rejects blank name or level', function () {
        rejects(fn () => DB::table('eligible_agencies')->insert(['agency_code' => 'AZHR1', 'full_name' => ' ', 'level' => 'Gold', 'created_at' => now(), 'updated_at' => now()]));
        rejects(fn () => DB::table('eligible_agencies')->insert(['agency_code' => 'AZHR2', 'full_name' => 'Nama', 'level' => '', 'created_at' => now(), 'updated_at' => now()]));
    });
});

describe('bookings', function () {
    it('allows one active booking per agency code across ticket types', function (string $status) {
        $extra = match ($status) {
            'pending' => ['qr_token_hash' => null, 'qr_token_ciphertext' => null, 'approved_at' => null],
            'approved' => [],
            'checked_in' => ['checked_in_at' => now(), 'check_in_method' => 'scan', 'checked_in_by' => User::factory()->eventAdmin()->create()->id],
        };
        insertBooking([...approved(), 'status' => $status, ...$extra]);

        rejects(fn () => insertBooking(['ticket_type_id' => ticketTypeId('early_bird_1'), 'price_idr' => 1, 'proof_object_key' => 'k']));
    })->with(['pending', 'approved', 'checked_in']);

    it('releases the code after rejection or cancellation', function () {
        $admin = User::factory()->mainAdmin()->create()->id;
        insertBooking(['status' => 'rejected', 'rejected_at' => now(), 'rejected_by' => $admin, 'rejection_reason' => 'Bukti tidak jelas']);
        insertBooking([...approved(), 'status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $admin, 'cancellation_reason' => 'Permintaan peserta']);

        insertBooking(); // a fresh attempt is allowed

        expect(DB::table('bookings')->where('agency_code', 'AZHR0001')->count())->toBe(3);
    });

    it('rejects unknown statuses and non-canonical codes', function () {
        rejects(fn () => insertBooking(['status' => 'waiting']));
        rejects(fn () => insertBooking(['agency_code' => 'azhr0001']));
    });

    it('requires a transfer proof for paid bookings', function () {
        rejects(fn () => insertBooking(['price_idr' => 100000, 'ticket_type_id' => ticketTypeId('early_bird_1')]));

        insertBooking(['price_idr' => 100000, 'ticket_type_id' => ticketTypeId('early_bird_1'), 'proof_object_key' => 'proofs/abc']);
        expect(DB::table('bookings')->count())->toBe(1);
    });

    it('issues a QR exactly for approved, checked-in and cancelled tickets', function () {
        rejects(fn () => insertBooking(['status' => 'approved', 'approved_at' => now()])); // no QR
        rejects(fn () => insertBooking(['qr_token_hash' => 'x', 'qr_token_ciphertext' => 'y'])); // pending with QR
        rejects(fn () => insertBooking([...approved(), 'qr_token_ciphertext' => null])); // half a QR
    });

    it('does not allow the same QR twice', function () {
        insertBooking([...approved(), 'qr_token_hash' => 'same']);

        rejects(fn () => insertBooking([...approved(), 'agency_code' => 'AZHR0002', 'qr_token_hash' => 'same']));
    });

    it('requires reasons and timestamps for rejection and cancellation', function () {
        $admin = User::factory()->mainAdmin()->create()->id;

        rejects(fn () => insertBooking(['status' => 'rejected', 'rejected_at' => now(), 'rejected_by' => $admin]));
        rejects(fn () => insertBooking(['status' => 'rejected', 'rejected_at' => now(), 'rejection_reason' => '  ']));
        rejects(fn () => insertBooking(['status' => 'rejected', 'rejection_reason' => 'x']));
        rejects(fn () => insertBooking([...approved(), 'status' => 'cancelled', 'cancelled_at' => now()]));
    });

    it('requires operator, time and method for check-in', function () {
        $operator = User::factory()->eventAdmin()->create()->id;
        $checkedIn = [...approved(), 'status' => 'checked_in', 'checked_in_at' => now(), 'checked_in_by' => $operator, 'check_in_method' => 'manual'];

        rejects(fn () => insertBooking([...$checkedIn, 'checked_in_by' => null]));
        rejects(fn () => insertBooking([...$checkedIn, 'check_in_method' => 'telepathy']));
        rejects(fn () => insertBooking([...$checkedIn, 'checked_in_at' => null]));

        insertBooking($checkedIn);
        expect(DB::table('bookings')->count())->toBe(1);
    });

    it('lets an undone check-in go back to approved with the same QR', function () {
        $operator = User::factory()->eventAdmin()->create()->id;
        insertBooking([...approved(), 'status' => 'checked_in', 'checked_in_at' => now(), 'checked_in_by' => $operator, 'check_in_method' => 'scan']);

        DB::table('bookings')->update(['status' => 'approved', 'checked_in_at' => null, 'checked_in_by' => null, 'check_in_method' => null]);

        expect(DB::table('bookings')->value('status'))->toBe('approved');
    });
});

describe('audit logs', function () {
    it('are append-only', function () {
        DB::table('audit_logs')->insert(['action' => 'test', 'entity_type' => 'booking', 'entity_id' => '1', 'created_at' => now()]);

        rejects(fn () => DB::table('audit_logs')->update(['action' => 'edited']));
        rejects(fn () => DB::table('audit_logs')->delete());
        expect(DB::table('audit_logs')->value('action'))->toBe('test');
    });
});

it('keeps users that have history: no deleting a booking operator', function () {
    $operator = User::factory()->eventAdmin()->create();
    insertBooking([...approved(), 'status' => 'checked_in', 'checked_in_at' => now(), 'checked_in_by' => $operator->id, 'check_in_method' => 'scan']);

    rejects(fn () => $operator->delete());
});
