<?php

namespace App\Http\Controllers\Admin;

use App\Actions\BookingTransitions;
use App\Actions\CorrectBooking;
use App\Actions\ResendTicket;
use App\Actions\UndoCheckIn;
use App\Enums\BookingStatus;
use App\Enums\DeliveryStatus;
use App\Enums\PaymentProofReview;
use App\Exceptions\BookingActionRejected;
use App\Http\Controllers\Controller;
use App\Http\Requests\BookingFilterRequest;
use App\Http\Requests\BookingReasonRequest;
use App\Http\Requests\BulkBookingRequest;
use App\Http\Requests\CorrectBookingRequest;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\BookingReport;
use App\Services\PaymentProofReader;
use App\Support\LocalTime;
use App\Support\Phone;
use App\Support\Search;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BookingController extends Controller
{
    private const PER_PAGE = 50;

    private const METHOD_LABELS = ['scan' => 'Pemindai QR', 'manual' => 'Manual (pencarian)'];

    private const HISTORY_LABELS = [
        'booking.checked_in' => 'Check-in',
        'booking.check_in_undone' => 'Check-in dibatalkan',
        'booking.created' => 'Pemesanan dibuat',
        'booking.approved' => 'Disetujui',
        'booking.auto_approved' => 'Disetujui otomatis (peserta gratis)',
        'booking.rejected' => 'Ditolak',
        'booking.cancelled' => 'Dibatalkan',
        'booking.corrected' => 'Data dikoreksi',
        'booking.data_completed' => 'Data dilengkapi',
        'booking.ticket_resent' => 'Tiket dikirim ulang',
        'booking.whatsapp_opt_out' => 'Pengiriman WhatsApp dihentikan',
    ];

    public function index(BookingFilterRequest $request): Response
    {
        $filters = $request->validated();
        $sort = $filters['sort'] ?? 'created_at';
        $direction = $filters['dir'] ?? 'desc';

        $bookings = Booking::query()->with('ticketType')
            ->when($filters['q'] ?? null, fn (Builder $q, string $term) => $this->search($q, $term))
            ->filtered($filters)
            ->orderBy($sort, $direction)->orderBy('id', $direction)
            ->paginate(self::PER_PAGE)->withQueryString()
            ->through(fn (Booking $b) => [
                'id' => $b->id,
                'agency_code' => $b->agency_code,
                'full_name' => $b->full_name,
                'memorial_director_name' => $b->memorial_director_name,
                'email' => $b->email,
                'ticket' => $b->ticketType->code->label(),
                'level' => $b->level,
                'price_idr' => $b->price_idr,
                'status' => $b->status->value,
                'status_label' => $b->status->label(),
                'proof_review_status' => $b->status === BookingStatus::Pending ? $this->proofReviewStatus($b) : null,
                'created_at' => $this->local($b->created_at),
            ]);

        return Inertia::render('admin/bookings/index', [
            'bookings' => $bookings,
            'proof_review_enabled' => PaymentProofReader::enabled(),
            'filters' => [
                'q' => $filters['q'] ?? '', 'status' => $filters['status'] ?? '', 'ticket' => $filters['ticket'] ?? '',
                'level' => $filters['level'] ?? '', 'from' => $filters['from'] ?? '', 'to' => $filters['to'] ?? '',
                'sort' => $sort, 'dir' => $direction,
            ],
            'options' => BookingReport::options(),
        ]);
    }

    public function show(Booking $booking): Response
    {
        $booking->load('ticketType');

        return Inertia::render('admin/bookings/show', [
            'proof_review_enabled' => PaymentProofReader::enabled(),
            'booking' => [
                'id' => $booking->id,
                'agency_code' => $booking->agency_code,
                'full_name' => $booking->full_name,
                'memorial_director_name' => $booking->memorial_director_name,
                'email' => $booking->email,
                'whatsapp_phone' => $booking->whatsapp_phone === null ? null : Phone::display($booking->whatsapp_phone),
                'whatsapp_opt_in' => $booking->whatsapp_opt_in,
                'level' => $booking->level,
                'ticket' => $booking->ticketType->code->label(),
                'price_idr' => $booking->price_idr,
                'status' => $booking->status->value,
                'status_label' => $booking->status->label(),
                'created_at' => $this->local($booking->created_at),
                'has_proof' => filled($booking->proof_object_key),
                'proof_review_status' => $this->proofReviewStatus($booking),
                'proof_review_amount_idr' => PaymentProofReader::enabled() ? $booking->proof_review_amount_idr : null,
                'sender_account_name' => $booking->sender_account_name,
                'rejection_reason' => $booking->rejection_reason,
                'cancellation_reason' => $booking->cancellation_reason,
                'checked_in_at' => $this->local($booking->checked_in_at),
                'checked_in_by' => $booking->checked_in_by ? User::query()->whereKey($booking->checked_in_by)->value('name') : null,
                'check_in_method' => self::METHOD_LABELS[$booking->check_in_method] ?? null,
            ],
            'deliveries' => $booking->deliveries()->latest('id')->get()->map(fn (NotificationDelivery $d) => [
                'id' => $d->id,
                'kind_label' => $d->kind->label(),
                'channel_label' => $d->channel === NotificationDelivery::WHATSAPP ? 'WhatsApp' : 'Email',
                'recipient' => $d->channel === NotificationDelivery::WHATSAPP ? '••••'.substr($d->recipient, -4) : $d->recipient,
                'status' => $d->status->value,
                'status_label' => $d->channel === NotificationDelivery::WHATSAPP ? match ($d->status) {
                    DeliveryStatus::Accepted => 'Diterima WhatsApp',
                    DeliveryStatus::Suppressed => 'Tidak dikirim',
                    default => $d->status->label(),
                } : $d->status->label(),
                'attempts' => $d->attempts,
                'error' => $d->last_error_code,
                'sent_at' => $this->local($d->sent_at),
            ]),
            'history' => $this->history($booking),
            'whatsapp_enabled' => (bool) config('services.whatsapp.enabled'),
        ]);
    }

    public function approve(Booking $booking, BookingTransitions $transitions): RedirectResponse
    {
        return $this->perform(fn () => $transitions->approve($booking, auth()->user()), 'Pemesanan disetujui. Pengiriman tiket masuk antrean.');
    }

    public function bulkApprove(BulkBookingRequest $request, BookingTransitions $transitions): JsonResponse
    {
        $ids = $request->bookingIds();
        $bookings = Booking::query()->findMany($ids)->keyBy('id');
        $results = [];

        foreach ($ids as $id) {
            $booking = $bookings->get($id);
            $outcome = 'skipped';

            if ($booking !== null) {
                try {
                    $transitions->approve($booking, $request->user());
                    $outcome = 'success';
                } catch (BookingActionRejected) {
                    // Another reviewer may have decided this booking while the list was open.
                }
            }

            $results[] = ['id' => $id, 'outcome' => $outcome];
        }

        return response()->json(['results' => $results]);
    }

    public function reject(BookingReasonRequest $request, Booking $booking, BookingTransitions $transitions): RedirectResponse
    {
        return $this->perform(fn () => $transitions->reject($booking, auth()->user(), $request->string('reason')->toString()), 'Pemesanan ditolak. Email pemberitahuan masuk antrean.');
    }

    public function cancel(BookingReasonRequest $request, Booking $booking, BookingTransitions $transitions): RedirectResponse
    {
        return $this->perform(fn () => $transitions->cancel($booking, auth()->user(), $request->string('reason')->toString()), 'Tiket dibatalkan. Email pemberitahuan masuk antrean.');
    }

    public function update(CorrectBookingRequest $request, Booking $booking, CorrectBooking $correct): RedirectResponse
    {
        $correct->handle(
            $booking,
            $request->string('full_name')->toString(),
            $request->string('email')->toString(),
            $request->boolean('remove_whatsapp'),
            memorialDirectorName: $request->has('memorial_director_name') ? $request->string('memorial_director_name')->toString() : null,
            whatsappPhone: $request->has('whatsapp_phone') ? $request->string('whatsapp_phone')->toString() : null,
        );

        return back()->with('status', 'Data peserta disimpan.');
    }

    public function resend(Booking $booking, ResendTicket $resend): RedirectResponse
    {
        return $this->perform(fn () => $resend->handle($booking), 'Pengiriman tiket masuk antrean. Statusnya bisa dilihat di bawah.');
    }

    /** Takes back a mistaken check-in. Only a Main Admin can; the Event Admin who made it cannot. */
    public function undoCheckIn(BookingReasonRequest $request, Booking $booking, UndoCheckIn $undo): RedirectResponse
    {
        return $this->perform(fn () => $undo->handle($booking, $request->string('reason')->toString()), 'Check-in dibatalkan. Tiket kembali berstatus Disetujui dan QR yang sama bisa dipakai lagi.');
    }

    /** The transfer proof: only for a signed-in Main Admin, never cached, never listed. */
    public function proof(Booking $booking): StreamedResponse
    {
        $key = $booking->proof_object_key;
        $disk = Storage::disk(config('filesystems.objects'));

        abort_if(blank($key) || ! $disk->exists($key), 404);

        return $disk->response($key, 'bukti-'.$booking->id.'.'.pathinfo($key, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function perform(callable $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (BookingActionRejected $e) {
            throw ValidationException::withMessages(['action' => $e->getMessage()]);
        }

        return back()->with('status', $success);
    }

    /** @param  Builder<Booking>  $query */
    private function search(Builder $query, string $term): void
    {
        $like = Search::like($term);

        $query->where(fn (Builder $q) => $q->where('agency_code', 'ilike', $like)->orWhere('full_name', 'ilike', $like)->orWhere('email', 'ilike', $like));
    }

    private function local(?\DateTimeInterface $time): ?string
    {
        return LocalTime::display($time);
    }

    private function proofReviewStatus(Booking $booking): ?string
    {
        if (! PaymentProofReader::enabled()) {
            return null;
        }

        $status = $booking->proof_review_status;
        if ($status !== null && $status !== PaymentProofReview::Queued) {
            return $status->value;
        }

        return $booking->status === BookingStatus::Pending && $booking->price_idr > 0
            && filled($booking->proof_object_key)
            ? PaymentProofReview::Queued->value
            : null;
    }

    /** @return array<int, array{at: string|null, action: string, actor: string, detail: string|null}> */
    private function history(Booking $booking): array
    {
        return AuditLog::query()->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id')
            ->where('entity_type', 'booking')->where('entity_id', (string) $booking->id)
            ->orderBy('audit_logs.id')->get(['audit_logs.*', 'users.name as actor_name'])
            ->map(fn (AuditLog $log) => [
                'at' => $this->local($log->created_at),
                'action' => self::HISTORY_LABELS[$log->action] ?? $log->action,
                'actor' => (string) ($log->getAttribute('actor_name') ?? 'Peserta'),
                'detail' => $this->detail($log),
            ])->all();
    }

    /** @param  array<string, mixed>  $changes */
    private function undoneDetail(array $changes): string
    {
        $operator = isset($changes['checked_in_by']) ? User::query()->whereKey($changes['checked_in_by'])->value('name') : null;
        $at = isset($changes['checked_in_at']) ? LocalTime::display(new \DateTimeImmutable((string) $changes['checked_in_at']), 'd/m/Y H:i:s') : null;

        return 'Alasan: '.($changes['reason'] ?? '-')
            .'. Check-in semula: '.($at ?? '-').' oleh '.($operator ?? '-').' ('.(self::METHOD_LABELS[$changes['method'] ?? ''] ?? '-').')';
    }

    private function detail(AuditLog $log): ?string
    {
        $changes = $log->changes ?? [];

        return match ($log->action) {
            'booking.rejected', 'booking.cancelled' => isset($changes['reason']) ? 'Alasan: '.$changes['reason'] : null,
            'booking.corrected' => collect($changes)->map(fn ($change, $field) => match ($field) {
                'email' => "Email: {$change[0]} → {$change[1]}",
                'full_name' => "Nama: {$change[0]} → {$change[1]}",
                'memorial_director_name' => 'Nama Memorial Director diperbarui',
                'whatsapp_phone' => 'Nomor WhatsApp diperbarui',
                default => 'Data diperbarui',
            })->implode('; '),
            'booking.checked_in' => 'Cara: '.(self::METHOD_LABELS[$changes['method'] ?? ''] ?? '-'),
            'booking.check_in_undone' => $this->undoneDetail($changes),
            default => null,
        };
    }
}
