<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\HouseStatusCleaning;
use App\Models\Housekeeping\RoomCleaning;
use App\Models\Property\Property;
use App\Services\Housekeeping\HousekeepingDate;

/** Resolves cleaning times for the House status report in the property time zone. */
final class HouseStatusCleanings
{
    public function __construct(private HousekeepingDate $housekeepingDate) {}

    /**
     * The cleaning to show per room: one still open (only on today's sheet), else the last of the date.
     *
     * @return array<int, HouseStatusCleaning>
     */
    public function latestByRoom(Property $property, string $date): array
    {
        $isToday = $this->housekeepingDate->for($property)->toDateString() === $date;
        $timeZone = (string) ($property->loadMissing('settings')->settings->time_zone ?? config('app.timezone'));

        return RoomCleaning::query()
            ->where('property_id', $property->id)
            ->where(static function ($query) use ($date, $isToday): void {
                $query->whereDate('date', $date);

                if ($isToday) {
                    $query->orWhereNull('finished_at');
                }
            })
            ->with('housekeeper:id,name')
            ->orderByRaw('finished_at IS NULL')
            ->orderBy('started_at')
            ->orderBy('id')
            ->get()
            ->keyBy('room_id')
            ->map(static fn (RoomCleaning $cleaning): HouseStatusCleaning => new HouseStatusCleaning(
                id: $cleaning->id,
                housekeeperId: $cleaning->housekeeper_id,
                housekeeper: $cleaning->housekeeper->name,
                date: $cleaning->date->toDateString(),
                inTime: $cleaning->started_at->setTimezone($timeZone)->format('H:i'),
                outTime: $cleaning->finished_at?->setTimezone($timeZone)->format('H:i'),
                outDate: $cleaning->finished_at?->setTimezone($timeZone)->toDateString(),
            ))
            ->all();
    }
}
