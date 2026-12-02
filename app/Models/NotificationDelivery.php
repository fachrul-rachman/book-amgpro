<?php

namespace App\Models;

use App\Enums\DeliveryKind;
use App\Enums\DeliveryStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One message the system owes a participant. Written in the same transaction as the booking
 * transition (the "outbox"); sending happens later, outside that transaction.
 *
 * @property int $id
 * @property int $booking_id
 * @property DeliveryKind $kind
 * @property string $channel
 * @property string $recipient
 * @property DeliveryStatus $status
 * @property string $deduplication_key
 * @property string|null $provider_message_id
 * @property int $attempts
 * @property string|null $last_error_code
 * @property Carbon|null $sent_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class NotificationDelivery extends Model
{
    public const WHATSAPP = 'whatsapp';

    public const EMAIL = 'email';

    /** A fresh delivery gets this long for its own job before the scheduler steps in. */
    public const FIRST_GRACE_SECONDS = 60;

    /** Seconds to wait after a failed attempt before the next one: short first, longer later (always above the job timeout). */
    public const RETRY_DELAY_SECONDS = 60;

    public const LATE_RETRY_DELAY_SECONDS = 300;

    protected $guarded = [];

    /** Is it time to (re)queue this delivery? Based on the last attempt, tracked in updated_at. */
    public function isDue(CarbonInterface $now): bool
    {
        $wait = match (true) {
            $this->attempts === 0 => self::FIRST_GRACE_SECONDS,
            $this->attempts === 1 => self::RETRY_DELAY_SECONDS,
            default => self::LATE_RETRY_DELAY_SECONDS,
        };

        return $this->updated_at->addSeconds($wait)->lessThanOrEqualTo($now);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => DeliveryKind::class,
            'status' => DeliveryStatus::class,
            'attempts' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
