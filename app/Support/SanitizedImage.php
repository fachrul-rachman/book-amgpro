<?php

namespace App\Support;

final readonly class SanitizedImage
{
    public function __construct(
        public string $bytes,
        public string $mime,
        public string $extension,
    ) {}
}
