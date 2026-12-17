<?php

declare(strict_types=1);

namespace App\Support;

final class PageSize
{
    private const OPTIONS = [10, 25, 50, 100];

    /** The requested rows per page when it is one we offer, else the default. */
    public static function from(int $requested, int $default = 25): int
    {
        return in_array($requested, self::OPTIONS, true) ? $requested : $default;
    }
}
