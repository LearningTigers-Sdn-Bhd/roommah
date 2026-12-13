<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Reservations\ArrivalImportRowData;
use App\Models\Rooms\RoomType;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\FreeUnits;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Validates live Roommah inventory and intra-file room/room-type conflicts for planned arrival import rows.
 */
final class ArrivalImportAvailabilityChecker
{
    public function __construct(
        private AvailabilityService $availability,
        private FreeUnits $freeUnits,
    ) {}

    /**
     * @param  list<ArrivalImportRowData>  $rows
     * @param  Collection<int, RoomType>  $roomTypes
     * @return list<ArrivalImportRowData>
     */
    public function check(array $rows, Collection $roomTypes): array
    {
        $demandByTypeAndDate = [];
        $claimedRoomsByDate = [];
        $availabilityCache = [];
        $groupPayersAndSources = [];
        $updated = [];

        foreach ($rows as $row) {
            if (! $row->outcome->imports() || $row->problems !== [] || $row->roomTypeId === null || $row->arrival === null || $row->departure === null) {
                $updated[] = $row;

                continue;
            }

            $roomType = $roomTypes->get($row->roomTypeId);

            if ($roomType === null) {
                $updated[] = $row;

                continue;
            }

            $arrival = CarbonImmutable::parse($row->arrival)->startOfDay();
            $departure = CarbonImmutable::parse($row->departure)->startOfDay();

            if ($departure->lte($arrival)) {
                $updated[] = $row;

                continue;
            }

            $extraProblems = [];
            $payerAndSource = [$row->companyId, $row->bookingSourceId, $row->outcome];
            $groupPayersAndSources[$row->groupNo] ??= $payerAndSource;
            if ($groupPayersAndSources[$row->groupNo] !== $payerAndSource) {
                $extraProblems[] = 'Rows in the same reservation must use the same company, booking source and stay outcome.';
            }

            $cacheKey = $roomType->id.':'.$arrival->toDateString().':'.$departure->toDateString();

            if (! isset($availabilityCache[$cacheKey])) {
                $nights = $this->availability->nights($roomType, $arrival, $departure);
                $availabilityCache[$cacheKey] = [];

                foreach ($nights as $night) {
                    $availabilityCache[$cacheKey][$night->date->toDateString()] = $night->available;
                }
            }

            $soldOutDate = null;

            for ($date = $arrival; $date->lt($departure); $date = $date->addDay()) {
                $key = $date->toDateString();
                $used = $demandByTypeAndDate[$roomType->id][$key] ?? 0;
                $available = $availabilityCache[$cacheKey][$key] ?? 0;

                if ($used + 1 > $available) {
                    $soldOutDate = $key;
                    break;
                }
            }

            if ($soldOutDate !== null) {
                $extraProblems[] = sprintf('No %s rooms available on %s.', $roomType->name, $soldOutDate);
            }

            if ($row->roomId !== null) {
                $taken = $this->freeUnits->firstTakenNight(
                    $roomType,
                    $row->roomId,
                    $arrival,
                    $departure,
                    arrivalTime: $row->arrivalTime,
                    departureTime: $row->departureTime,
                );

                if ($taken !== null) {
                    $extraProblems[] = sprintf('Room %s is already taken on %s.', (string) $row->room, $taken->toDateString());
                } else {
                    for ($date = $arrival; $date->lt($departure); $date = $date->addDay()) {
                        $key = $date->toDateString();

                        if (isset($claimedRoomsByDate[$row->roomId][$key])) {
                            $extraProblems[] = sprintf('Room %s is picked by another row in this file on %s.', (string) $row->room, $key);
                            break;
                        }
                    }
                }
            }

            if ($extraProblems === []) {
                for ($date = $arrival; $date->lt($departure); $date = $date->addDay()) {
                    $key = $date->toDateString();
                    $demandByTypeAndDate[$roomType->id][$key] = ($demandByTypeAndDate[$roomType->id][$key] ?? 0) + 1;

                    if ($row->roomId !== null) {
                        $claimedRoomsByDate[$row->roomId][$key] = true;
                    }
                }
            }

            $updated[] = $extraProblems === []
                ? $row
                : new ArrivalImportRowData(
                    line: $row->line,
                    resNo: $row->resNo,
                    groupNo: $row->groupNo,
                    guest: $row->guest,
                    room: $row->room,
                    roomType: $row->roomType,
                    arrival: $row->arrival,
                    arrivalTime: $row->arrivalTime,
                    departure: $row->departure,
                    departureTime: $row->departureTime,
                    adults: $row->adults,
                    children: $row->children,
                    total: $row->total,
                    deposit: $row->deposit,
                    company: $row->company,
                    source: $row->source,
                    boatIn: $row->boatIn,
                    boatOut: $row->boatOut,
                    notes: $row->notes,
                    status: $row->status,
                    outcome: $row->outcome,
                    problems: [...$row->problems, ...$extraProblems],
                    dependencies: $row->dependencies,
                    roomTypeId: $row->roomTypeId,
                    roomId: $row->roomId,
                    ratePlanId: $row->ratePlanId,
                    companyId: $row->companyId,
                    bookingSourceId: $row->bookingSourceId,
                );
        }

        return $updated;
    }
}
