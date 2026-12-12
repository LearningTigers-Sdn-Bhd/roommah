<?php

declare(strict_types=1);

namespace App\Services\Guests;

use RuntimeException;

/**
 * Normalizes, masks, and HMAC-indexes guest identity document numbers.
 */
final class IdentityNumber
{
    /**
     * Uppercase letters and digits only.
     */
    public function normalize(string $number): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $number));
    }

    /**
     * The last four characters, behind dots, for lists and page props.
     */
    public function mask(string $number): string
    {
        return strlen($number) <= 4 ? '••••' : '•••• '.substr($number, -4);
    }

    /**
     * Compute a property-scoped HMAC-SHA256 digest for exact-match lookup.
     * Requires a dedicated GUEST_INDEX_KEY with no fallback to APP_KEY.
     */
    public function hmac(int $propertyId, string $number): string
    {
        $normalized = $this->normalize($number);
        $rawKey = $this->resolveKey();

        return hash_hmac('sha256', "{$propertyId}:{$normalized}", $rawKey);
    }

    private function resolveKey(): string
    {
        $configured = config('guests.index_key');

        if (! is_string($configured) || trim($configured) === '') {
            throw new RuntimeException('GUEST_INDEX_KEY must be configured for guest identity document indexing.');
        }

        if (str_starts_with($configured, 'base64:')) {
            $decoded = base64_decode(substr($configured, 7), true);

            if ($decoded === false || $decoded === '') {
                throw new RuntimeException('GUEST_INDEX_KEY contains invalid base64 data.');
            }

            return $decoded;
        }

        return $configured;
    }
}
