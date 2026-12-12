<?php

declare(strict_types=1);

namespace App\Actions\Availability;

use App\Exceptions\ActionRefused;
use App\Models\Rooms\RoomType;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\DayUseAvailability;
use Carbon\CarbonInterface;
use Closure;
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

        return DB::transaction(function () use ($roomType, $arrival, $departure, $unitsRequested, $claim): mixed {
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

            $available = $this->availability->availableForStay($locked, $arrival, $departure);

            if ($available < $unitsRequested) {
                throw ActionRefused::because(
                    'Not enough rooms or beds are available for the selected dates. Choose different dates or another room type.',
                    'insufficient_availability',
                );
            }

            return $claim($locked);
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
