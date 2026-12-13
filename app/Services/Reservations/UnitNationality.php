<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Models\Reservations\ReservationUnit;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Resolves the nationality used for foreign-only taxes: primary unit guest first, booker fallback.
 */
final class UnitNationality
{
    public function for(ReservationUnit $unit): ?string
    {
        $unit->loadMissing('reservation.booker');
        $primary = $unit->guests()->where('is_primary', true)->with('guest')->first();

        return ($primary === null ? $unit->reservation->booker : $primary->guest)->nationality_code;
    }

    /**
     * @param  EloquentCollection<int, ReservationUnit>|Collection<int, ReservationUnit>  $units
     * @return array<int, string|null>
     */
    public function forUnits(Collection $units): array
    {
        if ($units instanceof EloquentCollection) {
            $units->loadMissing(['guests.guest', 'reservation.booker']);
        }

        return $units
            ->mapWithKeys(static function (ReservationUnit $unit): array {
                $unit->loadMissing(['guests.guest', 'reservation.booker']);
                $primary = $unit->guests->firstWhere('is_primary', true);

                return [$unit->id => ($primary === null ? $unit->reservation->booker : $primary->guest)->nationality_code];
            })
            ->all();
    }

    public static function isForeign(?string $code, ?string $propertyCountryCode): bool
    {
        return filled($code) && mb_strtoupper(trim((string) $code)) !== mb_strtoupper((string) $propertyCountryCode);
    }
}
