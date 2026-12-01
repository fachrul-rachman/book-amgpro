<?php

namespace App\Exceptions;

use RuntimeException;

/** Why the email server did not take a message. The kind decides: retry, give up, or "unknown". */
class EmailFailed extends RuntimeException
{
    public const NOT_CONFIGURED = 'not_configured';

    /** The server refused (SMTP 5xx, or an unusable address): retrying the same message will not help. */
    public const REJECTED = 'rejected';

    /** The server said "try later" (SMTP 4xx): worth retrying. */
    public const TEMPORARY = 'temporary';

    /** No reply (connection problem or timeout): the server may or may not have accepted the message. */
    public const UNREACHABLE = 'unreachable';

    private function __construct(public readonly string $kind, public readonly string $errorCode)
    {
        parent::__construct("Email not sent: {$errorCode}");
    }

    public static function notConfigured(): self
    {
        return new self(self::NOT_CONFIGURED, 'not_configured');
    }

    public static function rejected(int $smtpCode): self
    {
        return new self(self::REJECTED, "smtp_{$smtpCode}");
    }

    public static function invalidAddress(): self
    {
        return new self(self::REJECTED, 'invalid_address');
    }

    public static function temporary(int $smtpCode): self
    {
        return new self(self::TEMPORARY, "smtp_{$smtpCode}");
    }

    public static function unreachable(): self
    {
        return new self(self::UNREACHABLE, 'timeout');
    }
}
