<?php

declare(strict_types=1);

namespace App\Services\Guests;

use Illuminate\Support\Str;

/**
 * Brings guest names to one comparable form, so "Aisyah binti Rahman" and "Rahman, Aisyah" give the same key.
 * The stored display name is never changed. Only the normalized key is.
 */
final class GuestName
{
    /**
     * Lowercase, accents removed, punctuation dropped, Malaysian name particles
     * (bin, binti, bte, bt, b., a/l, a/p) dropped, and the words sorted.
     */
    public function key(string $name): string
    {
        $text = Str::lower(Str::ascii($name));
        $text = (string) preg_replace('~(?<![a-z0-9])(?:binti|bin|bte|bt|b\.|a/l|a/p)(?![a-z0-9])~', ' ', $text);
        $words = array_filter(explode(' ', (string) preg_replace('~[^a-z0-9]+~', ' ', $text)));

        if ($words === []) {
            return mb_substr(Str::lower(trim($name)), 0, 150);
        }

        sort($words);

        return mb_substr(implode(' ', $words), 0, 150);
    }
}
