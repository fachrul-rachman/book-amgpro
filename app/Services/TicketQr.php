<?php

namespace App\Services;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\Crypt;

/**
 * The ticket secret. The QR holds an opaque random token: no URL, no personal data.
 * The database keeps only its hash (to look a scan up) and an encrypted copy (to resend the same QR).
 */
class TicketQr
{
    /** Fixed prefix + version, so a scanner can reject foreign QR codes immediately. */
    public const PREFIX = 'AZQ1.';

    /** Accepts only well-formed tokens (also used to reject junk before any database lookup). */
    public const FORMAT = '/^AZQ1\.[A-Za-z0-9_-]{43}\z/';

    /** 256 bits of randomness. */
    public function newToken(): string
    {
        return self::PREFIX.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function encrypt(string $token): string
    {
        return Crypt::encryptString($token);
    }

    public function decrypt(string $ciphertext): string
    {
        return Crypt::decryptString($ciphertext);
    }

    /** PNG image of the QR code, generated on demand and never stored. */
    public function png(string $token): string
    {
        return (new Builder(
            writer: new PngWriter,
            data: $token,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: 400,
            margin: 16,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
        ))->build()->getString();
    }
}
