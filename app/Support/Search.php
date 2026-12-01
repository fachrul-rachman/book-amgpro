<?php

namespace App\Support;

final class Search
{
    /** A "contains" pattern for ILIKE with the wildcards escaped, so "50%" or "a_b" search for exactly that text. */
    public static function like(string $term): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
    }
}
