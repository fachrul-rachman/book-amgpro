<?php

namespace App\Exceptions;

use RuntimeException;

/** The whole spreadsheet is refused (nothing is imported). Each message is Indonesian and names the row. */
class ImportRejected extends RuntimeException
{
    /** @param  list<string>  $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Import rejected: '.count($errors).' problem(s).');
    }

    public static function because(string $error): self
    {
        return new self([$error]);
    }
}
