<?php

namespace App\Exceptions;

use RuntimeException;

/** A registration the server refuses; shown to the participant as an error on $field. */
class RegistrationRejected extends RuntimeException
{
    private function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }

    public static function closed(): self
    {
        return new self('phase', 'Pendaftaran sedang ditutup.');
    }

    public static function phaseChanged(): self
    {
        return new self('phase', 'Fase pendaftaran telah berubah. Muat ulang halaman untuk melihat harga terbaru.');
    }

    public static function duplicate(): self
    {
        return new self('agency_suffix', 'Kode agency ini sudah terdaftar. Hubungi panitia jika ada kendala.');
    }

    public static function notEligible(): self
    {
        return new self('agency_suffix', 'Kode agency tidak ditemukan di daftar peserta gratis.');
    }

    public static function uploadFailed(): self
    {
        return new self('proof', 'Bukti transfer gagal diunggah. Silakan coba lagi.');
    }
}
