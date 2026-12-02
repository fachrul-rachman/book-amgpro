<?php

namespace App\Http\Controllers\CheckIn;

use App\Actions\CheckInBooking;
use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkBookingRequest;
use App\Models\Booking;
use App\Support\LocalTime;
use App\Support\Search;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Check-in by hand when a QR cannot be scanned. Shows names and attendance, never contact details or payments. */
class AssistedController extends Controller
{
    private const MIN_QUERY = 2;

    public function index(Request $request): Response
    {
        $term = trim($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '');
        $results = null;

        if (mb_strlen($term) >= self::MIN_QUERY) {
            $like = Search::like($term);

            $results = Booking::query()->with('ticketType')
                ->where(fn (Builder $q) => $q->where('agency_code', 'ilike', $like)->orWhere('full_name', 'ilike', $like))
                // A code can have old attempts: the live booking comes first, finished attempts after it.
                ->orderByRaw("CASE WHEN status IN ('approved', 'checked_in', 'pending') THEN 0 ELSE 1 END")
                ->orderBy('agency_code')->orderByDesc('id')
                ->paginate(15)->withQueryString()
                ->through(fn (Booking $b) => [
                    'id' => $b->id,
                    'agency_code' => $b->agency_code,
                    'full_name' => $b->full_name,
                    'ticket' => $b->ticketType->code->label(),
                    'status' => $b->status->value,
                    'status_label' => $b->status->label(),
                    'can_check_in' => $b->status === BookingStatus::Approved,
                    'finished' => in_array($b->status, [BookingStatus::Rejected, BookingStatus::Cancelled], true),
                    'checked_in_at' => LocalTime::display($b->checked_in_at, 'd/m/Y H:i:s'),
                ]);
        }

        return Inertia::render('checkin/search', ['q' => $term, 'results' => $results, 'min_query' => self::MIN_QUERY]);
    }

    public function store(int $booking, Request $request, CheckInBooking $checkIn): JsonResponse
    {
        return response()->json($checkIn->manual($booking, $request->user()), headers: ['Cache-Control' => 'no-store']);
    }

    public function bulkStore(BulkBookingRequest $request, CheckInBooking $checkIn): JsonResponse
    {
        $results = [];

        foreach ($checkIn->manualMany($request->bookingIds(), $request->user()) as $id => $answer) {
            $results[] = ['id' => $id, 'outcome' => $answer['outcome']];
        }

        return response()->json(['results' => $results]);
    }
}
