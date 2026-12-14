<?php

declare(strict_types=1);

namespace App\Actions\Availability;

use App\Exceptions\ActionRefused;
use App\Models\Rooms\RoomType;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\DayUseAvailability;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Transactional locking and recheck path for claiming room, bed, or day-use inventory.
 * Locks the room_types row, rechecks live availability inside the transaction, and runs the claim
 * callback only when enough units remain free. An earlier read can never authorize a claim.
 */
final class ClaimInventory
{
    public function __construct(
        private AvailabilityService $availability,
        private DayUseAvailability $dayUseAvailability,
    ) {}

    /**
     * @template T
     *
     * @param  Closure(RoomType): T  $claim
     * @return T
     */
    public function __invoke(
        RoomType $roomType,
        CarbonInterface $arrival,
        CarbonInterface $departure,
        int $unitsRequested,
        Closure $claim,
        bool $allowOverCapacity = false,
    ): mixed {
        if ($unitsRequested < 1) {
            throw ActionRefused::because(
                'At least one unit must be requested to claim availability.',
                'invalid_claim',
            );
        }

        if ($departure->toImmutable()->startOfDay()->lte($arrival->toImmutable()->startOfDay())) {
            throw ActionRefused::because(
                'Departure date must be after arrival date.',
                'invalid_stay_dates',
            );
        }

        return DB::transaction(function () use ($roomType, $arrival, $departure, $unitsRequested, $claim, $allowOverCapacity): mixed {
            $locked = RoomType::query()
                ->where('property_id', $roomType->property_id)
                ->whereKey($roomType->id)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof RoomType) {
                throw ActionRefused::because(
                    'The selected room type could not be found for this property.',
                    'room_type_not_found',
                    404,
                );
            }

            if (! $allowOverCapacity) {
                $available = $this->availability->availableForStay($locked, $arrival, $departure);

                if ($available < $unitsRequested) {
                    throw ActionRefused::because(
                        'Not enough rooms or beds are available for the selected dates. Choose different dates or another room type.',
                        'insufficient_availability',
                    );
                }
            }

            return $claim($locked);
        });
    }

    /**
     * Lock every touched room type in ascending ID order and recheck live availability
     * across aggregated demand per (room_type_id, date) before running the write callback.
     *
     * @template T
     *
     * @param  list<array{room_type_id: int, arrival: CarbonInterface, departure: CarbonInterface, units: int}>  $claims
     * @param  Closure(Collection<int, RoomType>): T  $callback
     * @return T
     */
    public function claimMany(int $propertyId, array $claims, Closure $callback, bool $allowOverCapacity = false): mixed
    {
        if ($claims === []) {
            throw ActionRefused::because('At least one room type must be claimed.', 'invalid_claim');
        }

        $roomTypeIds = array_values(array_unique(array_map(
            static fn (array $claim): int => $claim['room_type_id'],
            $claims,
        )));
        sort($roomTypeIds);

        return DB::transaction(function () use ($propertyId, $roomTypeIds, $claims, $callback, $allowOverCapacity): mixed {
            $locked = RoomType::query()
                ->where('property_id', $propertyId)
                ->whereIn('id', $roomTypeIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var array<int, array<string, int>> $demand */
            $demand = [];

            foreach ($claims as $claim) {
                if ($claim['units'] < 1) {
                    throw ActionRefused::because('At least one unit must be requested to claim availability.', 'invalid_claim');
                }

                $roomType = $locked->get($claim['room_type_id']);

                if (! $roomType instanceof RoomType || $roomType->archived_at !== null) {
                    throw ActionRefused::because('The selected room type could not be found for this property.', 'room_type_not_found', 404);
                }

                $arrival = $claim['arrival']->toImmutable()->startOfDay();
                $departure = $claim['departure']->toImmutable()->startOfDay();

                if ($departure->lte($arrival)) {
                    throw ActionRefused::because('Departure date must be after arrival date.', 'invalid_stay_dates');
                }

                for ($date = $arrival; $date->lt($departure); $date = $date->addDay()) {
                    $key = $date->toDateString();
                    $demand[$roomType->id][$key] = ($demand[$roomType->id][$key] ?? 0) + $claim['units'];
                }
            }

            if (! $allowOverCapacity) {
                foreach ($demand as $roomTypeId => $byDate) {
                    if ($byDate === []) {
                        continue;
                    }

                    $roomType = $locked->get($roomTypeId);
                    $dates = array_keys($byDate);
                    $minDate = CarbonImmutable::parse(min($dates));
                    $maxDate = CarbonImmutable::parse(max($dates))->addDay();

                    foreach ($this->availability->nights($roomType, $minDate, $maxDate) as $night) {
                        $needed = $byDate[$night->date->toDateString()] ?? 0;

                        if ($needed > 0 && $night->available < $needed) {
                            throw ActionRefused::because(
                                sprintf('No unit is available on %s. Choose different dates or another room type.', $night->date->format('d M Y')),
                                'not_available',
                            );
                        }
                    }
                }
            }

            return $callback($locked);
        });
    }

    /**
     * @template T
     *
     * @param  Closure(RoomType): T  $claim
     * @return T
     */
    public function dayUse(
        RoomType $roomType,
        int $roomId,
        CarbonInterface $date,
        string $startsAt,
        string $endsAt,
        Closure $claim,
        ?int $exceptUnitId = null,
    ): mixed {
        return DB::transaction(function () use ($roomType, $roomId, $date, $startsAt, $endsAt, $claim, $exceptUnitId): mixed {
            $locked = RoomType::query()
                ->where('property_id', $roomType->property_id)
                ->whereKey($roomType->id)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof RoomType) {
                throw ActionRefused::because(
                    'The selected room type could not be found for this property.',
                    'room_type_not_found',
                    404,
                );
            }

            if (! $this->dayUseAvailability->isFree($locked, $roomId, $date, $startsAt, $endsAt, $exceptUnitId)) {
                throw ActionRefused::because(
                    'The selected room is not available for those day-use hours. Choose another room or time slot.',
                    'day_use_room_unavailable',
                );
            }

            return $claim($locked);
        });
    }
}
