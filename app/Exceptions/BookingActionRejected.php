<?php

namespace App\Exceptions;

use RuntimeException;

/** An admin action the booking's current state does not allow (message is Indonesian, safe to show). */
class BookingActionRejected extends RuntimeException
{
    /** Someone else (or an earlier click) already moved the booking on. */
    public static function stale(): self
    {
        return new self('Status pemesanan sudah berubah. Muat ulang halaman untuk melihat kondisi terbaru.');
    }

    public static function notResendable(): self
    {
        return new self('Hanya tiket yang disetujui atau sudah check-in yang bisa dikirim ulang.');
    }
}
