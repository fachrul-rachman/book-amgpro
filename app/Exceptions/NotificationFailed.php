<?php

namespace App\Exceptions;

use RuntimeException;

/** A provider failure classified for bounded retries and reporting. */
class NotificationFailed extends RuntimeException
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
        parent::__construct("Notification not sent: {$errorCode}");
    }

    public static function notConfigured(): self
    {
        return new self(self::NOT_CONFIGURED, 'not_configured');
    }

    public static function rejected(string $code): self
    {
        return new self(self::REJECTED, $code);
    }

    public static function invalidAddress(): self
    {
        return new self(self::REJECTED, 'invalid_address');
    }

    public static function temporary(string $code): self
    {
        return new self(self::TEMPORARY, $code);
    }

    public static function unreachable(): self
    {
        return new self(self::UNREACHABLE, 'timeout');
    }
}
