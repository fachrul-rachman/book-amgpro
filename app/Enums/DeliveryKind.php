<?php

namespace App\Enums;

enum DeliveryKind: string
{
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Resend = 'resend';

    public function label(): string
    {
        return match ($this) {
            self::Approved => 'Tiket disetujui',
            self::Rejected => 'Pemesanan ditolak',
            self::Cancelled => 'Tiket dibatalkan',
            self::Resend => 'Kirim ulang tiket',
        };
    }
}
