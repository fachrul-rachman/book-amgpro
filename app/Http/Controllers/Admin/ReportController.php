<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReportFilterRequest;
use App\Models\AuditLog;
use App\Services\BookingReport;
use App\Services\BookingReportExport;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    private const FILTERS = ['status', 'ticket', 'from', 'to', 'att_from', 'att_to'];

    /** The attendance numbers that do not depend on any date: how many are in, how many are still to come. */
    private const ATTENDANCE_KEYS = ['present', 'not_present', 'attendance_rate'];

    public function index(ReportFilterRequest $request): Response
    {
        $filters = $request->validated();
        $report = new BookingReport($filters);

        return Inertia::render('admin/reports/index', [
            'filters' => collect(self::FILTERS)->mapWithKeys(fn (string $key) => [$key => $filters[$key] ?? ''])->all(),
            'statuses' => array_map(fn (BookingStatus $status) => ['value' => $status->value, 'label' => $status->label()], BookingStatus::cases()),
            'tickets' => BookingReport::ticketOptions(),
            // Bookings tab: everything inside the registration date range.
            'metrics' => $report->metrics(),
            'byTicket' => collect($report->byTicket())->map(fn (array $row) => ['label' => $row['label'], 'registrants' => $row['values']['registrants']])->all(),
            'registrations' => $report->registrationsByDay(),
            // Attendance totals follow the ticket filter, independently of the date and status filters.
            'attendanceMetrics' => collect((new BookingReport(['ticket' => $filters['ticket'] ?? null]))->metrics())->whereIn('key', self::ATTENDANCE_KEYS)->values()->all(),
            'attendance' => $report->attendance(),
        ]);
    }

    /** Every booking that matches the filters (not just one page), with the same numbers as the screen. */
    public function export(ReportFilterRequest $request): StreamedResponse|RedirectResponse
    {
        $report = new BookingReport($request->validated());
        $export = new BookingReportExport($report);
        $rows = $export->rowCount();
        $max = (int) config('reports.max_export_rows');

        if ($rows > $max) {
            return back()->withErrors(['export' => 'Terlalu banyak data untuk satu file ('.number_format($rows, 0, ',', '.').' baris, maksimum '.number_format($max, 0, ',', '.').'). Persempit filter lalu coba lagi.']);
        }

        $spreadsheet = $export->build();
        // Who took personal data out, and with which filters; never the data itself.
        AuditLog::record('report.exported', 'report', 'bookings', ['rows' => $rows, 'filters' => $report->activeFilters()]);

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, 'laporan-pemesanan-'.LocalTime::display(now(), 'Ymd-His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
