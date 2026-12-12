<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use Random\Randomizer;
use RuntimeException;

/**
 * Generates an unused 6-character booking short code per property without look-alike characters.
 */
final class ReservationShortCode
{
    public const string CHARACTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const int LENGTH = 6;

    public const int ATTEMPTS = 5;

    public function __construct(private Randomizer $randomizer = new Randomizer) {}

    public function generate(Property $property): string
    {
        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            $code = $this->randomizer->getBytesFromString(self::CHARACTERS, self::LENGTH);

            if (! Reservation::query()->where('property_id', $property->id)->where('short_code', $code)->exists()) {
                return $code;
            }
        }

        throw new RuntimeException('No unused reservation short code after '.self::ATTEMPTS.' attempts.');
    }
}
