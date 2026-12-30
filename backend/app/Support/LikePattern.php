<?php

namespace App\Support;

/**
 * For "column like ? escape '!'". MariaDB and SQLite have different default escapes.
 */
final class LikePattern
{
    /**
     * Matches "%" and "_" in the text literally.
     */
    public static function contains(string $text): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text).'%';
    }
}
