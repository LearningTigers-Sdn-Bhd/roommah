<?php

declare(strict_types=1);

namespace App\Services\Owners;

use Carbon\CarbonImmutable;

/**
 * Months in URLs and forms: `YYYY-MM`, years 2000 to 2099. Anything else is not a month.
 */
final class OwnerStatementMonth
{
    public const string PATTERN = '20[0-9]{2}-(0[1-9]|1[0-2])';

    public static function parse(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/\A'.self::PATTERN.'\z/', $value) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m', $value) ?: null;
    }

    /**
     * Only a month that ended before the business date can be issued.
     */
    public static function isCompleted(CarbonImmutable $month, CarbonImmutable $businessDate): bool
    {
        return $month->startOfMonth()->lessThan($businessDate->startOfMonth());
    }
}
