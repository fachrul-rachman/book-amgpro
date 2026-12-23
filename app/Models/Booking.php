<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\PaymentProofReview;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $agency_code
 * @property string $full_name
 * @property string $memorial_director_name
 * @property string $email
 * @property string|null $whatsapp_phone
 * @property bool $whatsapp_opt_in
 * @property string $level
 * @property int $ticket_type_id
 * @property int $price_idr
 * @property BookingStatus $status
 * @property string|null $sender_account_name
 * @property string|null $proof_object_key
 * @property PaymentProofReview|null $proof_review_status
 * @property int|null $proof_review_amount_idr
 * @property string|null $qr_token_hash
 * @property string|null $qr_token_ciphertext
 * @property Carbon|null $approved_at
 * @property int|null $approved_by
 * @property Carbon|null $rejected_at
 * @property int|null $rejected_by
 * @property string|null $rejection_reason
 * @property Carbon|null $cancelled_at
 * @property int|null $cancelled_by
 * @property string|null $cancellation_reason
 * @property Carbon|null $checked_in_at
 * @property int|null $checked_in_by
 * @property string|null $check_in_method
 * @property Carbon $created_at
 */
class Booking extends Model
{
    /** Level snapshot for paid registrations (they need no eligibility record). */
    public const PAID_LEVEL = 'Memorial Partner';

    protected $guarded = [];

    /** A code with a booking in one of these states is taken; rejected and cancelled bookings release it. */
    public static function hasActiveFor(string $agencyCode): bool
    {
        return static::query()
            ->where('agency_code', $agencyCode)
            ->whereIn('status', [BookingStatus::Pending, BookingStatus::Approved, BookingStatus::CheckedIn])
            ->exists();
    }

    /**
     * The filters the booking list and the reports share: status, ticket (code), level and registration dates
     * (whole local days, inclusive; stored times are UTC). Missing or empty filters are ignored.
     *
     * @param  Builder<Booking>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeFiltered(Builder $query, array $filters): void
    {
        $query
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('bookings.status', $status))
            ->when($filters['ticket'] ?? null, fn (Builder $q, string $code) => $q->whereIn('bookings.ticket_type_id', TicketType::query()->where('code', $code)->select('id')))
            ->when($filters['level'] ?? null, fn (Builder $q, string $level) => $q->where('bookings.level', $level))
            ->when($filters['from'] ?? null, fn (Builder $q, string $from) => $q->where('bookings.created_at', '>=', LocalTime::dayStart($from)))
            ->when($filters['to'] ?? null, fn (Builder $q, string $to) => $q->where('bookings.created_at', '<', LocalTime::dayStart($to)->addDay()));
    }

    /** @param  Builder<Booking>  $query */
    public function scopeAwaitingProofReview(Builder $query): void
    {
        $query->where('status', BookingStatus::Pending)
            ->where('price_idr', '>', 0)
            ->whereNotNull('proof_object_key');
    }

    /** QR secrets never leave the server: not in JSON, not in logs. */
    protected $hidden = ['qr_token_hash', 'qr_token_ciphertext', 'proof_object_key', 'proof_review_status', 'proof_review_amount_idr', 'whatsapp_phone', 'whatsapp_opt_in', 'sender_account_name'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'price_idr' => 'integer',
            'proof_review_status' => PaymentProofReview::class,
            'proof_review_amount_idr' => 'integer',
            'whatsapp_opt_in' => 'boolean',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'checked_in_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<TicketType, $this> */
    public function ticketType(): BelongsTo
    {
        return $this->belongsTo(TicketType::class);
    }

    /** @return HasMany<NotificationDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class);
    }
}
