<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Neutralises spreadsheet formula injection (SEC-04) for every export path.
 *
 * A cell that a spreadsheet would read as a formula is a guest-supplied value that starts with `=`, `+`, `-`, `@`, a
 * tab or a carriage return, including after leading spaces. Such text is prefixed with a single quote so the
 * spreadsheet keeps it as literal text. A value that is genuinely numeric (`-162.00`, `+3`) is left alone: it cannot be
 * a formula and the amount must stay a number.
 */
final class SpreadsheetCell
{
    /** @var list<string> */
    private const array DANGEROUS_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * The text a delimited or typed spreadsheet cell may hold. Null and empty stay empty.
     */
    public static function safe(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (! self::isDangerous($value)) {
            return $value;
        }

        return "'".$value;
    }

    /**
     * Whether a spreadsheet would treat the text as a formula. Checked on the text itself and after its leading
     * spaces, so `  =HYPERLINK(...)` is caught too. A numeric string is never dangerous.
     */
    public static function isDangerous(string $value): bool
    {
        if ($value === '') {
            return false;
        }

        $candidates = [$value, ltrim($value, " \u{00A0}")];

        foreach ($candidates as $candidate) {
            if ($candidate === '') {
                continue;
            }

            if (is_numeric($candidate)) {
                continue;
            }

            if (in_array($candidate[0], self::DANGEROUS_PREFIXES, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A typed cell value for a spreadsheet: numbers stay numbers, text is made safe.
     */
    public static function value(int|float|string|null $value): int|float|string
    {
        return is_string($value) ? self::safe($value) : ($value ?? '');
    }
}
