<?php

declare(strict_types=1);

namespace App\Services\Reports;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The money formatting the reports share: a decimal string with two decimals, and the display text of that amount
 * (plain, without a currency, so a column heading carries the currency once).
 */
final class Money
{
    public static function format(BigDecimal|int|float|string $value): string
    {
        return (string) BigDecimal::of((string) $value)->toScale(2, RoundingMode::HalfUp);
    }

    public static function display(string|int|float $value): string
    {
        return number_format((float) self::format($value), 2, '.', '');
    }

    public static function percent(int $part, int $whole): string
    {
        return $whole === 0
            ? '0.00'
            : (string) BigDecimal::of($part)->multipliedBy(100)->dividedBy($whole, 2, RoundingMode::HalfUp);
    }
}
