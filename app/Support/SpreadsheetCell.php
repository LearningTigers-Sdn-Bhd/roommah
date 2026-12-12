<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Neutralizes spreadsheet formula injection (SEC-04) for CSV and Excel cells.
 * Any text starting with =, +, -, @, tab, or carriage return (including after leading spaces)
 * is prefixed with a single quote so spreadsheet applications treat it as literal text.
 */
final class SpreadsheetCell
{
    public static function safe(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $trimmed = ltrim($value, ' ');

        if ($trimmed === '') {
            return $value;
        }

        $first = $trimmed[0];

        if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true) || in_array($value[0], ["\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
