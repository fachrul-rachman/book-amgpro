<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\TicketCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The Excel file of a report: a summary sheet (filters, the same metrics and breakdowns as the screen) and a data
 * sheet with one row per booking in scope. Every text cell is stored as a string, never as a formula, so a name
 * like "=HYPERLINK(...)" stays text. Proof links give temporary read access to individual objects.
 */
final class BookingReportExport
{
    private const DATETIME_FORMAT = 'dd/mm/yyyy hh:mm:ss';

    private const DATE_FORMAT = 'dd/mm/yyyy';

    private const COUNT_FORMAT = '#,##0';

    private const IDR_FORMAT = '"Rp" #,##0';

    /** Header, row key (null for the sequential number), type, width. */
    private const COLUMNS = [
        ['No.', null, 'number', 8],
        ['Kode agency', 'agency_code', 'text', 14],
        ['Nama lengkap', 'full_name', 'text', 28],
        ['Nama Memorial Director', 'memorial_director_name', 'text', 28],
        ['Email', 'email', 'text', 30],
        ['Jenis tiket', 'ticket', 'text', 14],
        ['Level', 'level', 'text', 18],
        ['Harga (Rp)', 'price_idr', 'number', 14],
        ['Status', 'status', 'text', 16],
        ['Waktu daftar', 'created_at', 'time', 20],
        ['Waktu disetujui', 'approved_at', 'time', 20],
        ['Disetujui oleh', 'approved_by', 'text', 20],
        ['Waktu ditolak', 'rejected_at', 'time', 20],
        ['Ditolak oleh', 'rejected_by', 'text', 20],
        ['Alasan penolakan', 'rejection_reason', 'text', 30],
        ['Waktu dibatalkan', 'cancelled_at', 'time', 20],
        ['Dibatalkan oleh', 'cancelled_by', 'text', 20],
        ['Alasan pembatalan', 'cancellation_reason', 'text', 30],
        ['Waktu check-in', 'checked_in_at', 'time', 20],
        ['Check-in oleh', 'checked_in_by', 'text', 20],
        ['Cara check-in', 'check_in_method', 'text', 18],
        ['Nama pemilik rekening pengirim', 'sender_account_name', 'text', 34],
        ['Bukti transfer', 'proof_url', 'link', 22],
    ];

    private const METHODS = ['scan' => 'Pemindai QR', 'manual' => 'Manual (pencarian)'];

    public function __construct(private readonly BookingReport $report) {}

    public function rowCount(): int
    {
        return $this->report->scope()->count();
    }

    public function build(): Spreadsheet
    {
        $proofExpiresAt = CarbonImmutable::now()->addDay();
        $spreadsheet = new Spreadsheet;
        $summary = $spreadsheet->getActiveSheet()->setTitle('Ringkasan');
        $this->summary($summary, $proofExpiresAt);
        $this->data($spreadsheet->createSheet()->setTitle('Data'), $proofExpiresAt);
        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    private function summary(Worksheet $sheet, CarbonImmutable $proofExpiresAt): void
    {
        $row = 1;
        $this->text($sheet, 1, $row, 'Laporan pemesanan')->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $this->text($sheet, 1, ++$row, 'Dibuat (WIB)');
        $this->time($sheet, 2, $row, CarbonImmutable::now());
        $this->text($sheet, 1, ++$row, 'Tautan bukti berlaku sampai (WIB)');
        $this->time($sheet, 2, $row, $proofExpiresAt);

        $row += 2;
        $this->heading($sheet, $row, 'Filter');
        foreach ($this->report->filterLines() as [$label, $value]) {
            $this->text($sheet, 1, ++$row, $label);
            $this->text($sheet, 2, $row, $value);
        }

        $row += 2;
        $this->heading($sheet, $row, 'Ringkasan');
        $this->header($sheet, ++$row, ['Metrik', 'Nilai', 'Keterangan']);
        $totals = $this->report->totals();
        foreach ($this->report->metrics() as $metric) {
            $this->text($sheet, 1, ++$row, $metric['label']);
            $this->number($sheet, 2, $row, $metric['value'], $metric['kind']);
            $note = $metric['definition'].($metric['of'] !== null ? " Saat ini {$totals['present']} dari {$metric['of']} tiket valid." : '');
            $this->text($sheet, 3, $row, $note);
        }

        $row += 2;
        $row = $this->breakdown($sheet, $row, 'Per jenis tiket', 'Jenis tiket', $this->report->byTicket(), $totals);
        $row = $this->breakdown($sheet, $row + 2, 'Per level', 'Level', $this->report->byLevel(), $totals);

        $row += 2;
        $this->heading($sheet, $row, 'Check-in per hari (berdasarkan waktu check-in, WIB)');
        $this->header($sheet, ++$row, ['Tanggal', 'Jumlah check-in']);
        foreach ($this->report->attendanceByDay() as $day) {
            $sheet->setCellValue([1, ++$row], Date::PHPToExcel(CarbonImmutable::parse($day['date'])));
            $sheet->getStyle([1, $row])->getNumberFormat()->setFormatCode(self::DATE_FORMAT);
            $this->number($sheet, 2, $row, $day['total'], 'count');
        }

        $sheet->getColumnDimension('A')->setWidth(48);
        $sheet->getColumnDimension('B')->setWidth(22);
        $sheet->getColumnDimension('C')->setWidth(18);
        foreach (range('D', 'I') as $column) {
            $sheet->getColumnDimension($column)->setWidth(18);
        }
    }

    /**
     * @param  array<int, array{label: string, values: array<string, int|float|null>}>  $rows
     * @param  array<string, int|float|null>  $totals
     */
    private function breakdown(Worksheet $sheet, int $row, string $title, string $first, array $rows, array $totals): int
    {
        $this->heading($sheet, $row, $title);
        $this->header($sheet, ++$row, [$first, ...array_map(fn (string $key) => BookingReport::METRICS[$key][0], BookingReport::BREAKDOWN)]);

        foreach ([...$rows, ['label' => 'Total', 'values' => $totals]] as $line) {
            $this->text($sheet, 1, ++$row, $line['label']);
            foreach (BookingReport::BREAKDOWN as $index => $key) {
                $this->number($sheet, $index + 2, $row, $line['values'][$key], BookingReport::METRICS[$key][2]);
            }
        }

        return $row;
    }

    private function data(Worksheet $sheet, CarbonImmutable $proofExpiresAt): void
    {
        foreach (self::COLUMNS as $index => [$header, , , $width]) {
            $this->text($sheet, $index + 1, 1, $header);
            $sheet->getColumnDimensionByColumn($index + 1)->setWidth($width);
        }
        $sheet->getStyle([1, 1, count(self::COLUMNS), 1])->getFont()->setBold(true);
        $sheet->freezePane('A2');

        $row = 1;
        // Read in steps so the database result never sits in memory all at once.
        foreach ($this->rows($proofExpiresAt) as $record) {
            $row++;
            foreach (self::COLUMNS as $index => [, $key, $type]) {
                $value = $key === null ? $row - 1 : ($record->{$key} ?? null);

                if ($value === null || $value === '') {
                    continue;
                }

                match ($type) {
                    'number' => $sheet->setCellValueExplicit([$index + 1, $row], (int) $value, DataType::TYPE_NUMERIC),
                    'time' => $sheet->setCellValue([$index + 1, $row], $this->serial(CarbonImmutable::parse($value))),
                    'link' => $this->proofLink($sheet, $index + 1, $row, (string) $value),
                    default => $this->text($sheet, $index + 1, $row, (string) $value),
                };
            }
        }

        if ($row > 1) {
            $sheet->setAutoFilter([1, 1, count(self::COLUMNS), $row]);
            foreach (self::COLUMNS as $index => [, , $type]) {
                $format = match ($type) {
                    'number' => self::COUNT_FORMAT,
                    'time' => self::DATETIME_FORMAT,
                    default => null,
                };

                if ($format !== null) {
                    $sheet->getStyle([$index + 1, 2, $index + 1, $row])->getNumberFormat()->setFormatCode($format);
                }
            }
        }
    }

    /** @return \Generator<int, object> one record per booking, with names instead of user ids */
    private function rows(CarbonImmutable $proofExpiresAt): \Generator
    {
        $disk = Storage::disk(config('filesystems.objects'));
        $query = $this->report->scope()->toBase()
            ->join('ticket_types', 'ticket_types.id', '=', 'bookings.ticket_type_id')
            ->leftJoin('users as approver', 'approver.id', '=', 'bookings.approved_by')
            ->leftJoin('users as rejecter', 'rejecter.id', '=', 'bookings.rejected_by')
            ->leftJoin('users as canceller', 'canceller.id', '=', 'bookings.cancelled_by')
            ->leftJoin('users as operator', 'operator.id', '=', 'bookings.checked_in_by')
            ->select([
                'bookings.id', 'bookings.agency_code', 'bookings.full_name', 'bookings.memorial_director_name', 'bookings.email', 'bookings.level', 'bookings.price_idr',
                'bookings.status', 'bookings.created_at', 'bookings.approved_at', 'bookings.rejected_at', 'bookings.rejection_reason',
                'bookings.cancelled_at', 'bookings.cancellation_reason', 'bookings.checked_in_at', 'bookings.check_in_method',
                'bookings.sender_account_name', 'bookings.proof_object_key',
                'ticket_types.code as ticket_code', 'approver.name as approver_name', 'rejecter.name as rejecter_name',
                'canceller.name as canceller_name', 'operator.name as operator_name',
            ]);

        foreach ($query->lazyById(500, 'bookings.id', 'id') as $r) {
            yield (object) [
                'agency_code' => $r->agency_code, 'full_name' => $r->full_name, 'memorial_director_name' => $r->memorial_director_name,
                'email' => $r->email, 'level' => $r->level,
                'ticket' => TicketCode::from($r->ticket_code)->label(), 'price_idr' => $r->price_idr,
                'status' => BookingStatus::from($r->status)->label(), 'created_at' => $r->created_at,
                'approved_at' => $r->approved_at,
                // A free ticket is approved by the system, not by a person.
                'approved_by' => $r->approved_at !== null ? ($r->approver_name ?? 'Otomatis (peserta gratis)') : null,
                'rejected_at' => $r->rejected_at, 'rejected_by' => $r->rejecter_name, 'rejection_reason' => $r->rejection_reason,
                'cancelled_at' => $r->cancelled_at, 'cancelled_by' => $r->canceller_name, 'cancellation_reason' => $r->cancellation_reason,
                'checked_in_at' => $r->checked_in_at, 'checked_in_by' => $r->operator_name,
                'check_in_method' => self::METHODS[$r->check_in_method ?? ''] ?? null,
                'sender_account_name' => $r->sender_account_name,
                'proof_url' => $r->proof_object_key === null ? null : $disk->temporaryUrl($r->proof_object_key, $proofExpiresAt),
            ];
        }
    }

    private function proofLink(Worksheet $sheet, int $column, int $row, string $url): void
    {
        $this->text($sheet, $column, $row, 'Lihat bukti transfer');
        $sheet->getCell([$column, $row])->getHyperlink()->setUrl($url);
        $sheet->getStyle([$column, $row])->getFont()->setHyperlinkTheme();
    }

    /** Always a string cell: an "=", "+", "-" or "@" at the start is never read as a formula. */
    private function text(Worksheet $sheet, int $column, int $row, string $value): Worksheet
    {
        $sheet->setCellValueExplicit([$column, $row], $value, DataType::TYPE_STRING);

        return $sheet;
    }

    /** The Excel serial number of the local (WIB) wall-clock time: a real date-time cell, as Excel expects. */
    private function serial(CarbonImmutable $utc): float
    {
        $serial = Date::PHPToExcel($utc->setTimezone(config('event.timezone')));

        if ($serial === false) {
            throw new \UnexpectedValueException('A booking time could not be converted to an Excel date.');
        }

        return $serial;
    }

    /** A single date-time cell (the data sheet formats whole columns at once instead). */
    private function time(Worksheet $sheet, int $column, int $row, CarbonImmutable $utc): void
    {
        $sheet->setCellValue([$column, $row], $this->serial($utc));
        $sheet->getStyle([$column, $row])->getNumberFormat()->setFormatCode(self::DATETIME_FORMAT);
    }

    private function number(Worksheet $sheet, int $column, int $row, int|float|null $value, string $kind): void
    {
        if ($value === null) {
            $this->text($sheet, $column, $row, 'N/A');

            return;
        }

        $sheet->setCellValueExplicit([$column, $row], $value, DataType::TYPE_NUMERIC);
        $sheet->getStyle([$column, $row])->getNumberFormat()->setFormatCode(match ($kind) {
            'idr' => self::IDR_FORMAT,
            'percent' => '0.0%',
            default => self::COUNT_FORMAT,
        });
    }

    private function heading(Worksheet $sheet, int $row, string $title): void
    {
        $this->text($sheet, 1, $row, $title)->getStyle([1, $row])->getFont()->setBold(true)->setSize(12);
    }

    /** @param  list<string>  $columns */
    private function header(Worksheet $sheet, int $row, array $columns): void
    {
        foreach ($columns as $index => $label) {
            $this->text($sheet, $index + 1, $row, $label)->getStyle([$index + 1, $row])->getFont()->setBold(true);
        }
    }
}
