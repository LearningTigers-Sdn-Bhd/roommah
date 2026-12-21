<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Models\Rooms\RoomType;
use App\Services\Availability\AvailabilityService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

final class RateCalendarInventory
{
    public function __construct(private AvailabilityService $availability) {}

    /**
     * @param  EloquentCollection<int,RoomType>  $rooms
     * @return array<int|string,array<string,array{sold:int,units:int,open:int,percent:int}>>
     */
    public function forRange(EloquentCollection $rooms, CarbonInterface $from, CarbonInterface $departure): array
    {
        $result = [];
        foreach ($this->availability->nightsForRoomTypes($rooms, $from, $departure) as $id => $nights) {
            foreach ($nights as $night) {
                $date = $night->date->toDateString();
                foreach ([$id, 'all'] as $key) {
                    $previous = $result[$key][$date] ?? null;
                    $sold = ($previous['sold'] ?? 0) + $night->booked;
                    $units = ($previous['units'] ?? 0) + max(0, $night->total - $night->blocked);
                    $open = ($previous['open'] ?? 0) + $night->available;
                    $percent = $units ? (int) round(100 * $sold / $units) : 0;
                    $result[$key][$date] = compact('sold', 'units', 'open', 'percent');
                }
            }
        }

        return $result;
    }
}
