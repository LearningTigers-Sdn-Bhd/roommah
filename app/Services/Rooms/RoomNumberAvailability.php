<?php

declare(strict_types=1);

namespace App\Services\Rooms;

use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;

/**
 * Finds which room numbers an active room of the property already uses. Read only.
 */
final class RoomNumberAvailability
{
    /**
     * Returns the given numbers that are taken, in the given order. Archived rooms do not count,
     * and comparison ignores case.
     *
     * @param  list<string>  $numbers
     * @return list<string>
     */
    public function taken(Property $property, array $numbers): array
    {
        if ($numbers === []) {
            return [];
        }

        $used = $property->rooms()
            ->active()
            ->whereIn(DB::raw('lower(number)'), array_map(static fn (string $number): string => mb_strtolower($number), $numbers))
            ->pluck('number')
            ->map(static fn (string $number): string => mb_strtolower($number))
            ->all();

        return array_values(array_filter(
            $numbers,
            static fn (string $number): bool => in_array(mb_strtolower($number), $used, true),
        ));
    }
}
