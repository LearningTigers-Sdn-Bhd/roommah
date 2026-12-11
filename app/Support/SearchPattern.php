<?php

declare(strict_types=1);

namespace App\Support;

final class SearchPattern
{
    /**
     * Escape LIKE / ILIKE wildcard characters so user input is matched literally.
     */
    public static function escape(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    public static function contains(string $value): string
    {
        return '%'.self::escape(trim($value)).'%';
    }

    public static function startsWith(string $value): string
    {
        return self::escape(trim($value)).'%';
    }
}
