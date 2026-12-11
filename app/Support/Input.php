<?php

declare(strict_types=1);

namespace App\Support;

final class Input
{
    /**
     * Typed text, trimmed. Anything that is not text becomes empty, so `required`
     * answers instead of a 500 when a list arrives where text belongs. Null bytes are
     * dropped and broken UTF-8 is replaced, because PostgreSQL cannot store them.
     */
    public static function text(mixed $value): string
    {
        return is_scalar($value) ? trim(str_replace("\0", '', mb_scrub((string) $value, 'UTF-8'))) : '';
    }

    /**
     * Optional text, with blank and null as null. A list stays a list, so the `string` rule
     * refuses it instead of silently clearing what was saved.
     */
    public static function optionalText(mixed $value): mixed
    {
        if (is_array($value)) {
            return $value;
        }

        if ($value === null) {
            return null;
        }

        $text = self::text($value);

        return $text === '' ? null : $text;
    }
}
