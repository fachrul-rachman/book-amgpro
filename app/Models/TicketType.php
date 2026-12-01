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

    /** The phase open at $now, or null (registration closed). Half-open interval [starts_at, ends_at). */
    public static function activeAt(CarbonInterface $now): ?self
    {
        return static::query()
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now)
            ->first();
    }
}
