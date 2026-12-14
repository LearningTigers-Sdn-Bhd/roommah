<?php

declare(strict_types=1);

namespace App\Integrations\Channex;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Normalize provider timestamps and keep credentials and card details out of stored channel data.
 */
final class ChannexPayload
{
    /**
     * @param  array<string, mixed>  $param
     */
    public static function allowsSetting(string|int $name, array $param): bool
    {
        $type = strtolower((string) ($param['type'] ?? 'string'));

        return $type !== 'hidden' && ! self::sensitive($type) && ! self::sensitive((string) $name);
    }

    /**
     * @param  array<array-key, mixed>  $payload
     * @return array<array-key, mixed>
     */
    public static function forStorage(array $payload): array
    {
        $clean = [];

        foreach ($payload as $key => $value) {
            if (strtolower((string) $key) === 'guarantee') {
                if (is_array($value) && ($value['is_virtual'] ?? false) === true) {
                    $clean['guarantee'] = ['is_virtual' => true];
                    $date = $value['meta']['virtual_card_effective_date'] ?? null;
                    if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}(?:$|T| )/', $date)) {
                        $clean['guarantee']['meta'] = ['virtual_card_effective_date' => substr($date, 0, 10)];
                    }
                }
            } elseif (! self::sensitive((string) $key)) {
                $clean[$key] = is_array($value) ? self::forStorage($value) : $value;
            }
        }

        return $clean;
    }

    /** @param array<string, mixed> $revision */
    public static function insertedAt(array $revision): ?CarbonImmutable
    {
        $value = $revision['inserted_at'] ?? $revision['created_at'] ?? null;
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (Throwable) {
            return null;
        }
    }

    private static function sensitive(string $key): bool
    {
        $name = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $key));

        return preg_match('/password|passwd|secret|credential|apikey|token|username|login|authorization|card|cvv|cvc|^pan$|^expiry/', $name) === 1;
    }
}
