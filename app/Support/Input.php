<?php

declare(strict_types=1);

namespace App\Support;

final class Input
{
    /**
     * Typed text, trimmed. Anything that is not text becomes empty, so `required`
     * answers instead of a 500 when a list arrives where text belongs.
     */
    public static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
