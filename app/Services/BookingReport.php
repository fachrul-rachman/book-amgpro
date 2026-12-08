<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\TicketCode;
use App\Models\Booking;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;

/**
 * Totals over the bookings that match the filters. The screen, the dashboard and the Excel export all read from
 * here, so a number and its definition are written once. Money is whole rupiah and always says what it is:
 * pending payments are never counted as income.
 */
final class BookingReport
{
    /** key => [label, definition, kind (count | idr | percent)] */
    public const METRICS = [
        'attempts' => ['Percobaan pemesanan', 'Semua pemesanan dalam cakupan, termasuk yang ditolak dan dibatalkan.', 'count'],
        'registrants' => ['Total pendaftar', 'Menunggu persetujuan, disetujui, dan sudah check-in. Tidak termasuk yang ditolak atau dibatalkan.', 'count'],
        'pending' => ['Menunggu persetujuan', 'Belum disetujui. Belum dihitung sebagai pendapatan.', 'count'],
        'rejected' => ['Ditolak', 'Pemesanan yang ditolak.', 'count'],
        'cancelled' => ['Dibatalkan', 'Tiket yang sudah disetujui lalu dibatalkan.', 'count'],
        'valid_tickets' => ['Tiket valid', 'Disetujui ditambah sudah check-in.', 'count'],
        'present' => ['Hadir', 'Berstatus sudah check-in.', 'count'],
        'not_present' => ['Belum hadir', 'Berstatus disetujui, belum check-in.', 'count'],
        'attendance_rate' => ['Tingkat kehadiran', 'Hadir dibagi tiket valid (Hadir + Belum hadir). N/A bila belum ada tiket valid.', 'percent'],
        'receipts' => ['Penerimaan tercatat', 'Jumlah harga tiket berbayar yang pernah disetujui, termasuk yang kemudian dibatalkan. Bukan saldo rekening.', 'idr'],
        'cancelled_amount' => ['Nominal dibatalkan', 'Harga tiket berbayar yang sebelumnya disetujui lalu dibatalkan. Bukan bukti pengembalian dana.', 'idr'],
        'active_revenue' => ['Pendapatan tiket aktif', 'Jumlah harga tiket berbayar yang berstatus disetujui atau sudah check-in. Bukan saldo bank dan bukan kas bersih setelah pengembalian dana.', 'idr'],
    ];

    /** The columns of the breakdown tables (a subset of the metrics above). */
    public const BREAKDOWN = ['attempts', 'pending', 'rejected', 'cancelled', 'valid_tickets', 'present', 'not_present', 'active_revenue'];

    /** @param  array<string, mixed>  $filters  validated ReportFilterRequest data */
    public function __construct(private readonly array $filters = []) {}

    /** @return array{statuses: array<int, array{value: string, label: string}>, tickets: array<int, array{value: string, label: string}>, levels: array<int, string>} the choices of the filter forms */
    public static function options(): array
    {
        return [
            'statuses' => array_map(fn (BookingStatus $s) => ['value' => $s->value, 'label' => $s->label()], BookingStatus::cases()),
            'tickets' => self::ticketOptions(),
            'levels' => Booking::query()->distinct()->orderBy('level')->pluck('level')->map(fn ($level) => (string) $level)->values()->all(),
        ];
    }

    /** @return list<array{value: string, label: string}> */
    public static function ticketOptions(): array
    {
        return array_map(fn (TicketCode $code) => ['value' => $code->value, 'label' => $code->label()], TicketCode::cases());
    }

    /** @return Builder<Booking> */
    public function scope(): Builder
    {
        return Booking::query()->filtered($this->filters);
    }

    /** @return array<string, int|float|null> */
    public function totals(): array
    {
        return $this->derive((array) $this->aggregate()->first());
    }

    /** @return array<int, array{key: string, label: string, definition: string, kind: string, value: int|float|null, of: int|null}> */
    public function metrics(): array
    {
        $totals = $this->totals();

        return collect(self::METRICS)->map(fn (array $meta, string $key) => [
            'key' => $key,
            'label' => $meta[0],
            'definition' => $meta[1],
            'kind' => $meta[2],
            'value' => $totals[$key],
            // The denominator is shown next to the rate so a small number is not mistaken for a trend.
            'of' => $key === 'attendance_rate' ? (int) $totals['valid_tickets'] : null,
        ])->values()->all();
    }

    /** @return array<int, array{label: string, values: array<string, int|float|null>}> one row per ticket type that has bookings in scope */
    public function byTicket(): array
    {
        $order = array_map(fn (TicketCode $code) => $code->value, TicketCode::cases());

        return $this->aggregate()->addSelect('ticket_types.code as group_key')
            ->join('ticket_types', 'ticket_types.id', '=', 'bookings.ticket_type_id')
            ->groupBy('ticket_types.code')->get()
            ->sortBy(fn ($row) => array_search($row->group_key, $order, true))
            ->map(fn ($row) => ['label' => TicketCode::from($row->group_key)->label(), 'values' => $this->derive((array) $row)])
            ->values()->all();
    }

    /** @return array<int, array{label: string, values: array<string, int|float|null>}> */
    public function byLevel(): array
    {
        return $this->aggregate()->addSelect('bookings.level as group_key')->groupBy('bookings.level')->orderBy('bookings.level')->get()
            ->map(fn ($row) => ['label' => (string) $row->group_key, 'values' => $this->derive((array) $row)])
            ->values()->all();
    }

    /**
     * Check-ins per local (WIB) day, only the days that have one (the Excel summary prints this table). The date
     * basis is the check-in time, not the registration time.
     *
     * @return array<int, array{date: string, label: string, total: int}>
     */
    public function attendanceByDay(): array
    {
        return $this->checkedIn()
            ->selectRaw('(bookings.checked_in_at at time zone ?)::date as day, count(*) as total', [config('event.timezone')])
            ->groupByRaw('1')->orderByRaw('1')->get()
            ->map(fn ($row) => ['date' => (string) $row->day, 'label' => CarbonImmutable::parse($row->day)->format('d/m/Y'), 'total' => (int) $row->total])
            ->values()->all();
    }

    /**
     * Bookings signed up per local (WIB) day, for the chart. Days without one are included as 0, so the bars are
     * evenly spaced; the range is the registration date filter (or the first and last day that has a booking).
     *
     * @return array<int, array{key: string, label: string, full: string, total: int}>
     */
    public function registrationsByDay(): array
    {
        $days = $this->scope()->toBase()
            ->selectRaw('(bookings.created_at at time zone ?)::date as day, count(*) as total', [config('event.timezone')])
            ->groupByRaw('1')->orderByRaw('1')->get()
            ->mapWithKeys(fn ($row) => [(string) $row->day => (int) $row->total]);

        return $this->dailySeries($days, $this->filters['from'] ?? null, $this->filters['to'] ?? null);
    }

    /**
     * Check-ins for the chart, inside the check-in date filter: per hour when exactly one day is chosen (the
     * arrivals at the door), otherwise per day.
     *
     * @return array{granularity: string, total: int, points: array<int, array{key: string, label: string, full: string, total: int}>}
     */
    public function attendance(): array
    {
        $from = $this->filters['att_from'] ?? null;
        $to = $this->filters['att_to'] ?? null;

        if ($from !== null && $from === $to) {
            $hours = $this->checkedIn()
                ->selectRaw('extract(hour from bookings.checked_in_at at time zone ?)::int as hour, count(*) as total', [config('event.timezone')])
                ->groupByRaw('1')->orderByRaw('1')->get()
                ->mapWithKeys(fn ($row) => [(int) $row->hour => (int) $row->total]);

            $points = [];
            if ($hours->isNotEmpty()) {
                // From the first to the last hour that has an arrival, so quiet hours in between show as 0.
                for ($hour = (int) $hours->keys()->first(); $hour <= (int) $hours->keys()->last(); $hour++) {
                    $points[] = ['key' => (string) $hour, 'label' => sprintf('%02d', $hour), 'full' => sprintf('%02d.00 - %02d.59', $hour, $hour), 'total' => $hours->get($hour, 0)];
                }
            }

            return ['granularity' => 'hour', 'total' => (int) $hours->sum(), 'points' => $points];
        }

        $days = $this->checkedIn()
            ->selectRaw('(bookings.checked_in_at at time zone ?)::date as day, count(*) as total', [config('event.timezone')])
            ->groupByRaw('1')->orderByRaw('1')->get()
            ->mapWithKeys(fn ($row) => [(string) $row->day => (int) $row->total]);

        return ['granularity' => 'day', 'total' => (int) $days->sum(), 'points' => $this->dailySeries($days, $from, $to)];
    }

    /**
     * What was filtered, in words (the Excel summary prints it so a file explains itself).
     *
     * @return list<array{0: string, 1: string}>
     */
    public function filterLines(): array
    {
        return [
            ['Tanggal daftar (WIB)', $this->range($this->filters['from'] ?? null, $this->filters['to'] ?? null)],
            ['Tanggal check-in (WIB), hanya untuk tabel kehadiran per hari', $this->range($this->filters['att_from'] ?? null, $this->filters['att_to'] ?? null)],
            ['Status pemesanan', ($this->filters['status'] ?? null) ? BookingStatus::from($this->filters['status'])->label() : 'Semua status'],
            ['Jenis tiket', ($this->filters['ticket'] ?? null) ? TicketCode::from($this->filters['ticket'])->label() : 'Semua jenis tiket'],
        ];
    }

    /** @return array<string, mixed> only the filters that are set (kept in the audit entry of an export) */
    public function activeFilters(): array
    {
        return array_filter($this->filters, fn ($value) => filled($value));
    }

    /**
     * The checked-in bookings of the scope, within the check-in date filter (whole local days, inclusive).
     */
    private function checkedIn(): QueryBuilder
    {
        return Booking::query()->filtered(array_diff_key($this->filters, ['status' => true]))->toBase()
            ->where('bookings.status', BookingStatus::CheckedIn->value)
            ->when($this->filters['att_from'] ?? null, fn ($q, string $from) => $q->where('bookings.checked_in_at', '>=', LocalTime::dayStart($from)))
            ->when($this->filters['att_to'] ?? null, fn ($q, string $to) => $q->where('bookings.checked_in_at', '<', LocalTime::dayStart($to)->addDay()));
    }

    /**
     * One point per day from the first to the last day (the filter bounds when given), 0 where nothing happened.
     * At most a year of days, counted back from the last day, so an absurd range cannot produce a huge answer.
     *
     * @param  Collection<string, int>  $byDay  'Y-m-d' => count
     * @return array<int, array{key: string, label: string, full: string, total: int}>
     */
    private function dailySeries(Collection $byDay, ?string $from, ?string $to): array
    {
        if ($byDay->isEmpty() && ($from === null || $to === null)) {
            return [];
        }

        $first = $from ?? (string) $byDay->keys()->first();
        $last = $to ?? (string) $byDay->keys()->last();
        $end = CarbonImmutable::parse($last);
        $start = max(CarbonImmutable::parse($first), $end->subDays(365));
        $points = [];

        for ($day = $start; $day <= $end; $day = $day->addDay()) {
            $key = $day->format('Y-m-d');
            $points[] = ['key' => $key, 'label' => $day->format('d/m'), 'full' => $day->format('d/m/Y'), 'total' => $byDay->get($key, 0)];
        }

        return $points;
    }

    /** One aggregate row over the scope (add a group to split it). */
    private function aggregate(): QueryBuilder
    {
        return $this->scope()->toBase()->selectRaw(<<<'SQL'
            count(*) as attempts,
            count(*) filter (where bookings.status = 'pending') as pending,
            count(*) filter (where bookings.status = 'approved') as not_present,
            count(*) filter (where bookings.status = 'checked_in') as present,
            count(*) filter (where bookings.status = 'rejected') as rejected,
            count(*) filter (where bookings.status = 'cancelled') as cancelled,
            coalesce(sum(bookings.price_idr) filter (where bookings.approved_at is not null), 0) as receipts,
            coalesce(sum(bookings.price_idr) filter (where bookings.status = 'cancelled'), 0) as cancelled_amount,
            coalesce(sum(bookings.price_idr) filter (where bookings.status in ('approved', 'checked_in')), 0) as active_revenue
            SQL);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, int|float|null>
     */
    private function derive(array $row): array
    {
        $totals = [];

        foreach (['attempts', 'pending', 'not_present', 'present', 'rejected', 'cancelled', 'receipts', 'cancelled_amount', 'active_revenue'] as $key) {
            $totals[$key] = (int) ($row[$key] ?? 0);
        }

        $totals['valid_tickets'] = $totals['not_present'] + $totals['present'];
        // Everyone who signed up and was not turned down or cancelled (the dashboard's "total pendaftar").
        $totals['registrants'] = $totals['pending'] + $totals['valid_tickets'];
        $totals['attendance_rate'] = $totals['valid_tickets'] > 0 ? $totals['present'] / $totals['valid_tickets'] : null;

        return $totals;
    }

    private function range(?string $from, ?string $to): string
    {
        $show = fn (string $date) => CarbonImmutable::createFromFormat('Y-m-d', $date)->format('d/m/Y');

        return match (true) {
            $from && $to => $show($from).' s.d. '.$show($to),
            (bool) $from => 'mulai '.$show($from),
            (bool) $to => 'sampai '.$show($to),
            default => 'Semua tanggal',
        };
    }
}
