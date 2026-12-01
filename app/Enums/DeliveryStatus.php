<?php

namespace App\Enums;

enum DeliveryStatus: string
{
    case Queued = 'queued';
    case Accepted = 'accepted';
    case Failed = 'failed';
    case Unknown = 'unknown';
    case Suppressed = 'suppressed';

    /** Honest wording: "accepted" means the email service took it, not that it reached the inbox. */
    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Dalam antrean',
            self::Accepted => 'Diterima layanan email',
            self::Failed => 'Gagal terkirim',
            self::Unknown => 'Belum pasti (waktu habis)',
            self::Suppressed => 'Tidak dikirim (tiket sudah dibatalkan)',
        };
    }
}
