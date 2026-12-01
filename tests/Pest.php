<?php

use App\Mail\BookingNotification;
use App\Models\Booking;
use App\Models\EventSetting;
use App\Models\TicketType;
use App\Models\User;
use App\Services\TicketQr;
use App\Support\EligibilitySheet;
use Illuminate\Contracts\Mail\Factory as MailFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => $this->withoutVite())
    ->in('Feature');

// Race tests really commit their data (other processes must see it), so they do not use RefreshDatabase.
pest()->extend(TestCase::class)->in('Concurrency');

/**
 * Empties every table the app writes to and puts back the rows the migrations seed (the three ticket types and the
 * settings row). Only for tests that really commit; always against a *_test database (see tests/TestCase.php).
 */
function resetDatabase(): void
{
    DB::unprepared('TRUNCATE TABLE notification_deliveries, audit_logs, bookings, eligible_agencies, ticket_types, event_settings, users, sessions, jobs, failed_jobs, job_batches, cache, cache_locks RESTART IDENTITY CASCADE');

    DB::table('event_settings')->insert(['id' => 1]);
    foreach (['early_bird_1', 'early_bird_2', 'free'] as $code) {
        DB::table('ticket_types')->insert(['code' => $code, 'price_idr' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }
}

/** Event name and bank details filled in, so paid phases can be scheduled. */
function completeEventDetails(): void
{
    EventSetting::current()->update([
        'event_name' => 'Acara Uji',
        'bank_name' => 'Bank Uji',
        'bank_account_number' => '1234567890',
        'bank_account_holder' => 'PT Uji',
    ]);
}

/** Schedules one phase around "now" (a day before to a day after) with a price. */
function openPhase(string $code = 'early_bird_1', int $price = 150000): void
{
    completeEventDetails();

    TicketType::query()->where('code', $code)->update([
        'price_idr' => $code === 'free' ? 0 : $price,
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addDay(),
    ]);
}

/**
 * Replace the Cloudflare Turnstile answer. Starts from a clean HTTP fake each time:
 * Http::fake() calls stack up and the first matching stub would win.
 *
 * @param  array<string, mixed>|Closure  $response  JSON body, or a closure that returns/throws
 */
function fakeTurnstile(array|Closure $response = ['success' => true]): void
{
    Http::swap(new HttpFactory);
    Http::fake(['challenges.cloudflare.com/*' => is_array($response) ? Http::response($response) : $response]);
}

/** Fake object storage and a Turnstile that approves (or refuses) every token. */
function fakeExternalServices(bool $turnstileOk = true): void
{
    Storage::fake(config('filesystems.objects'));
    config(['services.turnstile.secret_key' => 'test-secret', 'services.turnstile.check_hostname' => false]);
    fakeTurnstile(['success' => $turnstileOk]);
}

/**
 * A booking in the given state, inserted the way the app would leave it (QR, timestamps, reasons).
 *
 * @param  array<string, mixed>  $overrides
 */
function createBooking(string $status = 'pending', array $overrides = []): Booking
{
    static $sequence = 0;
    $sequence++;
    $qr = app(TicketQr::class);
    $now = now();
    $admin = User::query()->where('role', 'main_admin')->value('id') ?? User::factory()->mainAdmin()->create()->id;
    $hasQr = in_array($status, ['approved', 'checked_in', 'cancelled'], true);

    $row = [
        'agency_code' => 'AZHR'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT),
        'full_name' => 'Peserta '.$sequence,
        'email' => "peserta{$sequence}@example.test",
        'level' => 'Memorial Partner',
        'ticket_type_id' => TicketType::query()->where('code', 'early_bird_1')->value('id'),
        'price_idr' => 150000,
        'status' => $status,
        'proof_object_key' => 'proofs/bukti-'.$sequence.'.jpg',
        'created_at' => $now,
        'updated_at' => $now,
    ];

    if ($hasQr) {
        $token = $qr->newToken();
        $row += ['approved_at' => $now, 'approved_by' => $admin, 'qr_token_hash' => $qr->hash($token), 'qr_token_ciphertext' => $qr->encrypt($token)];
    }

    $row += match ($status) {
        'rejected' => ['rejected_at' => $now, 'rejected_by' => $admin, 'rejection_reason' => 'Bukti tidak jelas'],
        'cancelled' => ['cancelled_at' => $now, 'cancelled_by' => $admin, 'cancellation_reason' => 'Permintaan peserta'],
        'checked_in' => ['checked_in_at' => $now, 'checked_in_by' => User::factory()->eventAdmin()->create()->id, 'check_in_method' => 'scan'],
        default => [],
    };

    $id = DB::table('bookings')->insertGetId([...$row, ...$overrides]);

    return Booking::query()->findOrFail($id);
}

/** Email goes to an in-memory mailer with a configured sender; read what was sent with sentMails(). */
function fakeMail(): void
{
    config(['mail.default' => 'array', 'mail.from.address' => 'tiket@acara.test', 'mail.from.name' => 'Panitia Uji']);
    Mail::fake();
    // Bind the fake to the contract the app asks for (a failMail() earlier in the same test may have replaced it).
    app()->instance(MailFactory::class, Mail::getFacadeRoot());
}

/** @return Collection<int, BookingNotification> */
function sentMails(): Collection
{
    return Mail::sent(BookingNotification::class);
}

/** Make the mail server fail the way a real one would (e.g. TransportException with SMTP code 550, or code 0 for a timeout). */
function failMail(Throwable $error): void
{
    config(['mail.default' => 'array', 'mail.from.address' => 'tiket@acara.test', 'mail.from.name' => 'Panitia Uji']);

    $pending = Mockery::mock(PendingMail::class);
    $pending->shouldReceive('send')->andThrow($error);
    $mailer = Mockery::mock(Mailer::class);
    $mailer->shouldReceive('to')->andReturn($pending);
    $factory = Mockery::mock(MailFactory::class);
    $factory->shouldReceive('mailer')->andReturn($mailer);

    app()->instance(MailFactory::class, $factory);
}

/**
 * A real .xlsx upload for the eligibility import. A cell value can be a string (stored as text), an int/float
 * (stored as a number, like Excel does with 000123), null (left empty) or "=..." (a formula).
 *
 * @param  list<list<string|int|float|null>>  $rows  data rows, starting at Excel row 2
 * @param  list<string>|null  $headers
 */
function xlsxUpload(array $rows, ?array $headers = null, ?Closure $tweak = null): UploadedFile
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();

    foreach ($headers ?? EligibilitySheet::HEADERS as $column => $header) {
        $sheet->setCellValueExplicit([$column + 1, 1], $header, DataType::TYPE_STRING);
    }

    foreach ($rows as $index => $row) {
        foreach ($row as $column => $value) {
            if ($value === null) {
                continue;
            }

            $type = match (true) {
                is_int($value), is_float($value) => DataType::TYPE_NUMERIC,
                str_starts_with($value, '=') => DataType::TYPE_FORMULA,
                default => DataType::TYPE_STRING,
            };
            $sheet->setCellValueExplicit([$column + 1, $index + 2], $value, $type);
        }
    }

    if ($tweak) {
        $tweak($spreadsheet);
    }

    $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return new UploadedFile($path, 'peserta.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

/** @param  array<string, array{0: string, 1: string}>  $agencies  code => [name, level] */
function eligible(array $agencies): void
{
    foreach ($agencies as $code => [$name, $level]) {
        DB::table('eligible_agencies')->insert(['agency_code' => $code, 'full_name' => $name, 'level' => $level, 'created_at' => now(), 'updated_at' => now()]);
    }
}
