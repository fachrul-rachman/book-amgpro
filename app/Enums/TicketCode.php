<?php

namespace App\Enums;

enum TicketCode: string
{
    case EarlyBird1 = 'early_bird_1';
    case EarlyBird2 = 'early_bird_2';
    case Free = 'free';

    public function isPaid(): bool
    {
        return $this !== self::Free;
    }

    /**
     * The phases that have a schedule and a price. The free ticket has neither.
     *
     * @return list<self>
     */
    public static function paid(): array
    {
        return array_values(array_filter(self::cases(), fn (self $code) => $code->isPaid()));
    }

    /** Indonesian label shown in the UI. */
    public function label(): string
    {
        return match ($this) {
            self::EarlyBird1 => 'Early Bird 1',
            self::EarlyBird2 => 'Early Bird 2',
            self::Free => 'Gratis',
        };
    }
}
