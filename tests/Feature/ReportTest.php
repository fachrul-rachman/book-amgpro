<?php

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

beforeEach(function () {
    $this->admin = User::factory()->mainAdmin()->create();
});

/**
 * Eight bookings with numbers worked out by hand (the expected values below come from this table, not from the code):
 *
 *   A approved   Early Bird 1  150.000  Memorial Partner  signed up 2 Dec
 *   B checked_in Early Bird 1  150.000  Memorial Partner  signed up 1 Dec  check-in 1 Dec 23:59:59 WIB
 *   C checked_in Early Bird 2  200.000  Gold              signed up 1 Dec  check-in 2 Dec 00:00:00 WIB
 *   D cancelled  Early Bird 1  150.000  Memorial Partner  signed up 4 Dec  (was approved)
 *   E pending    Early Bird 1  150.000  Memorial Partner  signed up 4 Dec
 *   F rejected   Early Bird 2  200.000  Memorial Partner  signed up 2 Dec
 *   G approved   Gratis          0      Gold              signed up 2 Dec  (approved by the system)
 *   H checked_in Gratis          0      Gold              signed up 1 Dec  check-in 2 Dec 10:00:00 WIB
 *
 * Sign-ups per day: 1 Dec = 3 (B, C, H), 2 Dec = 3 (A, F, G), 3 Dec = 0, 4 Dec = 2 (D, E).
 *
 * @return array<string, Booking>
 */
function reportFixture(): array
{
    $type = fn (string $code) => TicketType::query()->where('code', $code)->value('id');
    $eb2 = ['ticket_type_id' => $type('early_bird_2'), 'price_idr' => 200000];
    $free = ['ticket_type_id' => $type('free'), 'price_idr' => 0, 'proof_object_key' => null, 'level' => 'Gold'];

    return [
        'A' => createBooking('approved', ['created_at' => '2026-12-02 03:00:00+00']),
        'B' => createBooking('checked_in', ['created_at' => '2026-12-01 03:00:00+00', 'checked_in_at' => '2026-12-01 16:59:59+00']),
        'C' => createBooking('checked_in', [...$eb2, 'level' => 'Gold', 'created_at' => '2026-12-01 05:00:00+00', 'checked_in_at' => '2026-12-01 17:00:00+00']),
        'D' => createBooking('cancelled', ['created_at' => '2026-12-04 03:00:00+00']),
        'E' => createBooking('pending', ['created_at' => '2026-12-04 04:00:00+00']),
        'F' => createBooking('rejected', [...$eb2, 'created_at' => '2026-12-02 04:00:00+00']),
        'G' => createBooking('approved', [...$free, 'approved_by' => null, 'created_at' => '2026-12-02 05:00:00+00']),
        'H' => createBooking('checked_in', [...$free, 'approved_by' => null, 'created_at' => '2026-12-01 06:00:00+00', 'checked_in_at' => '2026-12-02 03:00:00+00']),
    ];
}

/** @return array<string, mixed> metric key => value, as the screen receives them */
function metricsOf(TestResponse $response): array
{
    return collect($response->original->getData()['page']['props']['metrics'])->pluck('value', 'key')->all();
}

/** The downloaded file, opened again the way Excel would read it. */
function openExport(TestResponse $response): Spreadsheet
{
    $path = tempnam(sys_get_temp_dir(), 'rep').'.xlsx';
    file_put_contents($path, $response->streamedContent());
    $spreadsheet = IOFactory::load($path);
    unlink($path);

    return $spreadsheet;
}

/** @return array<string, mixed> Excel summary rows: label in column A => value in column B */
function summaryValues(Spreadsheet $spreadsheet): array
{
    $values = [];
    foreach ($spreadsheet->getSheetByName('Ringkasan')->toArray(null, true, false, false) as $row) {
        $values[$row[0]] ??= $row[1];
    }

    return $values;
}

describe('access', function () {
    it('is for the Main Admin only', function () {
        foreach (['/admin', '/admin/reports', '/admin/reports/export'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        $this->actingAs(User::factory()->eventAdmin()->create());
        foreach (['/admin', '/admin/reports', '/admin/reports/export'] as $url) {
            $this->get($url)->assertForbidden();
        }
    });

    it('rejects a malformed filter instead of guessing', function () {
        $this->actingAs($this->admin);

        $this->get('/admin/reports?from=bogus')->assertSessionHasErrors('from');
        $this->get('/admin/reports?ticket=unknown')->assertSessionHasErrors('ticket');
        $this->get('/admin/reports?from=2026-12-05&to=2026-12-01')->assertSessionHasErrors('to');
        $this->get('/admin/reports/export?att_from=nope')->assertSessionHasErrors('att_from');
        $this->get('/admin/reports/export?ticket=unknown')->assertSessionHasErrors('ticket');
    });
});

describe('numbers', function () {
    beforeEach(fn () => $this->actingAs($this->admin));

    it('gives exact totals with the documented definitions', function () {
        reportFixture();

        $m = metricsOf($this->get('/admin/reports'));

        expect($m)->toMatchArray([
            'attempts' => 8,
            'pending' => 1,
            'rejected' => 1,
            'cancelled' => 1,
            'valid_tickets' => 5,        // A, G approved + B, C, H checked in
            'present' => 3,
            'not_present' => 2,
            'receipts' => 650000,        // A + B + C + D (cancelled later) ; pending E and rejected F never count
            'cancelled_amount' => 150000, // D only, kept apart from the receipts
            'active_revenue' => 500000,  // A + B + C
        ]);
        expect($m['attendance_rate'])->toEqualWithDelta(0.6, 0.00001);
    });

    it('shows N/A, not zero or a crash, when there is nobody to divide by', function () {
        reportFixture();

        // 4 Dec holds only a cancelled and a waiting booking: no valid ticket, so no rate.
        $response = $this->get('/admin/reports?from=2026-12-04&to=2026-12-04');

        expect(metricsOf($response))->toMatchArray(['attempts' => 2, 'valid_tickets' => 0, 'attendance_rate' => null, 'active_revenue' => 0]);
    });

    it('counts the sign-ups per ticket type (not turned down, not cancelled)', function () {
        reportFixture();

        $byTicket = $this->get('/admin/reports')->original->getData()['page']['props']['byTicket'];

        // Early Bird 1: A, B, E. Early Bird 2: C (F was rejected). Gratis: G, H. D was cancelled.
        expect($byTicket)->toBe([
            ['label' => 'Early Bird 1', 'registrants' => 3],
            ['label' => 'Early Bird 2', 'registrants' => 1],
            ['label' => 'Gratis', 'registrants' => 2],
        ]);
    });

    it('draws the sign-ups per Jakarta day, with the empty days as zero', function () {
        reportFixture();

        $days = fn (string $query) => collect($this->get("/admin/reports{$query}")->original->getData()['page']['props']['registrations'])->pluck('total', 'key')->all();

        expect($days(''))->toBe(['2026-12-01' => 3, '2026-12-02' => 3, '2026-12-03' => 0, '2026-12-04' => 2])
            // The chosen range decides the span, even where nothing happened.
            ->and($days('?from=2026-12-03&to=2026-12-05'))->toBe(['2026-12-03' => 0, '2026-12-04' => 2, '2026-12-05' => 0])
            ->and($days('?from=2026-12-02&to=2026-12-02'))->toBe(['2026-12-02' => 3]);
    });

    it('treats registration dates as whole Jakarta days, inclusive at both ends', function () {
        createBooking('pending', ['created_at' => '2026-12-02 16:59:59+00']); // 23:59:59 on 2 Dec WIB
        createBooking('pending', ['created_at' => '2026-12-02 17:00:00+00']); // 00:00:00 on 3 Dec WIB
        createBooking('pending', ['created_at' => '2026-12-01 16:59:59+00']); // 23:59:59 on 1 Dec WIB

        expect(metricsOf($this->get('/admin/reports?from=2026-12-02&to=2026-12-02'))['attempts'])->toBe(1)
            ->and(metricsOf($this->get('/admin/reports?from=2026-12-02'))['attempts'])->toBe(2)
            ->and(metricsOf($this->get('/admin/reports?to=2026-12-02'))['attempts'])->toBe(2);
    });

    it('draws the check-ins per Jakarta day, or per hour when one day is chosen', function () {
        reportFixture();

        $attendance = fn (string $query) => $this->get("/admin/reports{$query}")->original->getData()['page']['props']['attendance'];
        $totals = fn (array $a) => collect($a['points'])->pluck('total', 'key')->all();

        // B at 23:59:59 on 1 Dec and C at 00:00:00 on 2 Dec fall on different Jakarta days; H is on 2 Dec at 10:00.
        $all = $attendance('');
        expect($all['granularity'])->toBe('day')->and($all['total'])->toBe(3)->and($totals($all))->toBe(['2026-12-01' => 1, '2026-12-02' => 2]);

        expect($totals($attendance('?att_from=2026-12-02')))->toBe(['2026-12-02' => 2])
            ->and($totals($attendance('?att_from=2026-12-01&att_to=2026-12-04')))->toBe(['2026-12-01' => 1, '2026-12-02' => 2, '2026-12-03' => 0, '2026-12-04' => 0]);

        // One day: the arrivals per hour, quiet hours in between as 0 (C at hour 0, H at hour 10).
        $hours = $attendance('?att_from=2026-12-02&att_to=2026-12-02');
        expect($hours['granularity'])->toBe('hour')->and($hours['total'])->toBe(2)->and($hours['points'])->toHaveCount(11)
            ->and($hours['points'][0])->toBe(['key' => '0', 'label' => '00', 'full' => '00.00 - 00.59', 'total' => 1])
            ->and($hours['points'][5]['total'])->toBe(0)
            ->and($hours['points'][10])->toBe(['key' => '10', 'label' => '10', 'full' => '10.00 - 10.59', 'total' => 1]);

        expect($attendance('?att_from=2026-12-04&att_to=2026-12-04')['points'])->toBe([]);
    });

    it('keeps the attendance numbers for the whole event, whatever dates are chosen', function () {
        reportFixture();

        $page = fn (string $query) => $this->get("/admin/reports{$query}")->original->getData()['page']['props'];
        $present = fn (array $props) => collect($props['attendanceMetrics'])->pluck('value', 'key')->all();

        expect($present($page('')))->toMatchArray(['present' => 3, 'not_present' => 2])
            ->and($present($page('?from=2026-12-04&to=2026-12-04&att_from=2026-12-01&att_to=2026-12-01')))->toMatchArray(['present' => 3, 'not_present' => 2]);
    });

    it('shows on the dashboard who signed up, what waits for a decision and who is in', function () {
        reportFixture();

        // Signed up = waiting 1 + approved 2 + checked in 3; the rejected and the cancelled one do not count.
        $this->get('/admin')->assertInertia(fn ($page) => $page
            ->component('admin/dashboard')
            ->where('counts', ['registrants' => 6, 'pending' => 1, 'present' => 3]));
    });

    it('tells the admin menu how many bookings are waiting, and nobody else', function () {
        reportFixture(); // one pending booking

        $this->get('/admin/reports')->assertInertia(fn ($page) => $page->where('pending_count', 1));

        // The minute-by-minute refresh asks for just the counts and sees a booking that arrived meanwhile.
        createBooking('pending');
        $this->get('/admin')->assertInertia(fn ($page) => $page
            ->reloadOnly(['pending_count', 'counts'], fn ($reload) => $reload->where('pending_count', 2)->where('counts.pending', 2)));

        $this->actingAs(User::factory()->eventAdmin()->create())
            ->get('/checkin')->assertInertia(fn ($page) => $page->where('pending_count', null));
    });
});

describe('Excel export', function () {
    beforeEach(function () {
        $this->actingAs($this->admin);
        // Use the real S3 signer with dummy credentials. Signing makes no network requests.
        config(['filesystems.objects' => 'r2', 'filesystems.disks.r2' => [
            'driver' => 's3',
            'key' => 'test-access-key',
            'secret' => 'test-secret-key',
            'endpoint' => 'https://test-account.r2.cloudflarestorage.com',
            'region' => 'auto',
            'bucket' => 'test-bucket',
            'use_path_style_endpoint' => true,
        ]]);
    });

    it('downloads a real .xlsx that is never cached', function () {
        reportFixture();

        $response = $this->get('/admin/reports/export');

        $response->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        expect($response->headers->get('Cache-Control'))->toContain('no-store')
            ->and($response->headers->get('Content-Disposition'))->toMatch('/laporan-pemesanan-\d{8}-\d{6}\.xlsx/');
        expect(openExport($response)->getSheetNames())->toBe(['Ringkasan', 'Data']);
    });

    it('exports every matching booking, not just the first page', function () {
        foreach (range(1, 52) as $ignored) {
            createBooking('pending');
        }

        $data = openExport($this->get('/admin/reports/export'))->getSheetByName('Data');

        expect($data->getHighestDataRow())->toBe(53)
            ->and($data->getCell('A1')->getValue())->toBe('No.')
            ->and($data->getCell('A2')->getValue())->toBe(1)
            ->and($data->getCell('A53')->getValue())->toBe(52)
            ->and($data->getCell('D1')->getValue())->toBe('Nama Memorial Director')
            ->and($data->getCell('D2')->getValue())->toBe('-')
            ->and($data->getAutoFilter()->getRange())->toBe('A1:W53');
    });

    it('applies the same date range as the screen and says so on the summary sheet', function () {
        reportFixture();

        $spreadsheet = openExport($this->get('/admin/reports/export?from=2026-12-01&to=2026-12-01'));
        $summary = summaryValues($spreadsheet);

        expect($spreadsheet->getSheetByName('Data')->getHighestDataRow())->toBe(4) // header + B, C, H
            ->and($summary['Tanggal daftar (WIB)'])->toBe('01/12/2026 s.d. 01/12/2026')
            ->and(summaryValues(openExport($this->get('/admin/reports/export')))['Tanggal daftar (WIB)'])->toBe('Semua tanggal');
    });

    it('combines status and WIB dates and exports a temporary direct link to the matching proof', function () {
        $booking = createBooking('pending', ['created_at' => '2026-12-01 17:00:00+00', 'sender_account_name' => 'Pengirim Uji']);
        createBooking('approved', ['created_at' => '2026-12-01 17:00:00+00']);
        createBooking('pending', ['created_at' => '2026-12-01 16:59:59+00']);
        $filters = 'status=pending&from=2026-12-02&to=2026-12-02';

        $this->get('/admin/reports?'.$filters)->assertInertia(fn ($page) => $page
            ->where('filters.status', 'pending')->where('metrics.0.value', 1));
        $spreadsheet = openExport($this->get('/admin/reports/export?'.$filters));
        $data = $spreadsheet->getSheetByName('Data');
        expect($data->getHighestDataRow())->toBe(2)
            ->and($data->getCell('B2')->getValue())->toBe($booking->agency_code)
            ->and($data->getCell('V1')->getValue())->toBe('Nama pemilik rekening pengirim')
            ->and($data->getCell('V2')->getValue())->toBe('Pengirim Uji')
            ->and(summaryValues($spreadsheet)['Status pemesanan'])->toBe('Menunggu');

        $proof = $data->getCell('W2');
        $proofUrl = $proof->getHyperlink()->getUrl();
        parse_str(parse_url($proofUrl, PHP_URL_QUERY), $query);
        expect($proof->getValue())->toBe('Lihat bukti transfer')
            ->and($proof->isFormula())->toBeFalse()
            ->and($proofUrl)->toStartWith("https://test-account.r2.cloudflarestorage.com/test-bucket/{$booking->proof_object_key}?")
            ->and($query['X-Amz-Signature'])->toMatch('/^[a-f0-9]{64}$/')
            ->and((int) $query['X-Amz-Expires'])->toBeBetween(86395, 86400)
            ->and(summaryValues($spreadsheet)['Tautan bukti berlaku sampai (WIB)'])->toBeNumeric();
    });

    it('separates approved bookings by ticket for the screen and export while keeping the date filter', function () {
        $bookings = reportFixture();
        $type = TicketType::query()->where('code', 'early_bird_2')->sole();
        $options = ['ticket_type_id' => $type->id, 'price_idr' => 200000];
        createBooking('approved', [...$options, 'created_at' => '2026-12-01 16:59:59+00']);
        $earlyBird2 = createBooking('approved', [...$options, 'created_at' => '2026-12-01 17:00:00+00']);

        foreach ([
            'early_bird_1' => ['Early Bird 1', $bookings['A']],
            'early_bird_2' => ['Early Bird 2', $earlyBird2],
            'free' => ['Gratis', $bookings['G']],
        ] as $ticket => [$label, $booking]) {
            $filters = "ticket={$ticket}&status=approved&from=2026-12-02&to=2026-12-02";
            $this->get('/admin/reports?'.$filters)->assertInertia(fn ($page) => $page
                ->where('filters.ticket', $ticket)
                ->where('metrics.0.value', 1)
                ->where('attendanceMetrics.0.value', 1)
                ->where('byTicket', [['label' => $label, 'registrants' => 1]]));

            $spreadsheet = openExport($this->get('/admin/reports/export?'.$filters));
            $data = $spreadsheet->getSheetByName('Data');
            expect($data->getHighestDataRow())->toBe(2)
                ->and($data->getCell('A2')->getValue())->toBe(1)
                ->and($data->getCell('B2')->getValue())->toBe($booking->agency_code)
                ->and(summaryValues($spreadsheet)['Jenis tiket'])->toBe($label);
        }
    });

    it('carries the same numbers as the screen', function () {
        reportFixture();

        foreach (['', '?from=2026-12-02&to=2026-12-02', '?from=2026-12-01&to=2026-12-01'] as $query) {
            $screen = $this->get("/admin/reports{$query}");
            $labels = collect($screen->original->getData()['page']['props']['metrics'])->keyBy('label');
            $excel = summaryValues(openExport($this->get("/admin/reports/export{$query}")));

            foreach ($labels as $label => $metric) {
                $expected = $metric['value'];
                expect($excel[$label])->toEqualWithDelta($expected ?? 'N/A', 0.00001, "{$label} {$query}");
            }
        }
    });

    it('writes N/A for an attendance rate with nothing to divide', function () {
        reportFixture();

        $summary = summaryValues(openExport($this->get('/admin/reports/export?from=2026-12-04&to=2026-12-04')));

        expect($summary['Tingkat kehadiran'])->toBe('N/A')->and($summary['Percobaan pemesanan'])->toBe(2);
    });

    it('stores codes as text and times as real dates in Jakarta time', function () {
        $booking = createBooking('checked_in', ['agency_code' => 'AZHR000042', 'created_at' => '2026-12-01 03:00:00+00', 'checked_in_at' => '2026-12-01 05:30:15+00']);
        $operator = User::query()->whereKey($booking->checked_in_by)->value('name');

        $data = openExport($this->get('/admin/reports/export'))->getSheetByName('Data');
        $headers = $data->rangeToArray('A1:W1')[0];
        $cell = fn (string $header) => $data->getCell([array_search($header, $headers, true) + 1, 2]);

        expect($cell('Kode agency')->getValue())->toBe('AZHR000042')->and($cell('Kode agency')->getDataType())->toBe('s')
            ->and($cell('Harga (Rp)')->getValue())->toBe(150000)
            ->and(Date::excelToDateTimeObject($cell('Waktu daftar')->getValue())->format('Y-m-d H:i:s'))->toBe('2026-12-01 10:00:00')
            ->and(Date::excelToDateTimeObject($cell('Waktu check-in')->getValue())->format('Y-m-d H:i:s'))->toBe('2026-12-01 12:30:15')
            ->and($cell('Check-in oleh')->getValue())->toBe($operator)
            ->and($cell('Cara check-in')->getValue())->toBe('Pemindai QR')
            ->and($cell('Status')->getValue())->toBe('Sudah check-in')
            ->and($cell('Disetujui oleh')->getValue())->toBe($this->admin->name);
    });

    it('marks a free ticket as approved by the system', function () {
        createBooking('approved', ['approved_by' => null, 'price_idr' => 0, 'proof_object_key' => null, 'ticket_type_id' => TicketType::query()->where('code', 'free')->value('id')]);

        $data = openExport($this->get('/admin/reports/export'))->getSheetByName('Data');

        expect($data->getCell('L2')->getValue())->toBe('Otomatis (peserta gratis)')
            ->and($data->getCell('V2')->getValue())->toBeNull()
            ->and($data->getCell('W2')->getValue())->toBeNull();
    });

    it('keeps formula-looking text as plain text', function () {
        $evil = '=HYPERLINK("http://attacker.test","klik")';
        createBooking('rejected', ['full_name' => $evil, 'memorial_director_name' => '=1+2', 'email' => '+cmd@example.test', 'rejection_reason' => '@SUM(1+1)', 'level' => '-2+3', 'sender_account_name' => '=2+3']);

        $data = openExport($this->get('/admin/reports/export'))->getSheetByName('Data');

        foreach (['C2' => $evil, 'D2' => '=1+2', 'E2' => '+cmd@example.test', 'O2' => '@SUM(1+1)', 'G2' => '-2+3', 'V2' => '=2+3'] as $address => $text) {
            $cell = $data->getCell($address);
            expect($cell->getValue())->toBe($text)->and($cell->getDataType())->toBe('s')->and($cell->isFormula())->toBeFalse();
        }
    });

    it('keeps QR secrets and raw object paths out of displayed worksheet cells', function () {
        reportFixture();

        $spreadsheet = openExport($this->get('/admin/reports/export'));
        $text = '';
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $text .= json_encode($sheet->toArray(), JSON_UNESCAPED_SLASHES);
        }
        $headers = $spreadsheet->getSheetByName('Data')->rangeToArray('A1:W1')[0];

        expect($text)->not->toContain('AZQ1.')->not->toContain('proofs/')
            ->and(implode(' ', $headers))->not->toMatch('/qr|token/i');
    });

    it('is recorded in the audit log with the filters and the row count, never the data', function () {
        reportFixture();

        $this->get('/admin/reports/export?from=2026-12-02&to=2026-12-02&att_from=2026-12-02&ticket=early_bird_1')->assertOk();

        $log = AuditLog::query()->where('action', 'report.exported')->sole();
        $filters = $log->changes['filters'];
        ksort($filters); // the order the browser sent them in is not what matters

        expect($log->actor_id)->toBe($this->admin->id)->and($log->changes['rows'])->toBe(1)
            ->and($filters)->toBe(['att_from' => '2026-12-02', 'from' => '2026-12-02', 'ticket' => 'early_bird_1', 'to' => '2026-12-02']);
    });

    it('refuses a file larger than the memory limit and asks to narrow the filters', function () {
        config(['reports.max_export_rows' => 3]);
        foreach (range(1, 4) as $ignored) {
            createBooking('pending');
        }

        $this->get('/admin/reports/export')->assertSessionHasErrors('export');
        expect(AuditLog::query()->where('action', 'report.exported')->count())->toBe(0);
    });
});
