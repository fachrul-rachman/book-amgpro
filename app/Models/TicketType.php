<?php

namespace App\Models;

use App\Enums\TicketCode;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property TicketCode $code
 * @property int $price_idr
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 */
#[Fillable(['price_idr', 'starts_at', 'ends_at'])]
class TicketType extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'code' => TicketCode::class,
            'price_idr' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * The paid phase open at $now, or null (no paid registration). Half-open interval [starts_at, ends_at).
     * The free ticket has no schedule: it is available to listed agencies at any time (see FreeEligibility).
     */
    public static function activeAt(CarbonInterface $now): ?self
    {
        return static::query()
            ->where('code', '!=', TicketCode::Free->value)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now)
            ->first();
    }
}
