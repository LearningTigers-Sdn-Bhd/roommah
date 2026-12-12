<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Data\Reservations\NewAddOnData;
use App\Exceptions\ActionRefused;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Adds one charge item to every selected unit of a reservation, all or nothing.
 */
final class AddGroupAddOn
{
    public function __construct(private AddUnitAddOn $addUnitAddOn) {}

    /**
     * @param  list<int>  $unitIds
     */
    public function __invoke(User $actor, Reservation $reservation, array $unitIds, NewAddOnData $data): int
    {
        return DB::transaction(function () use ($actor, $reservation, $unitIds, $data): int {
            $units = $reservation->units()
                ->where('property_id', $reservation->property_id)
                ->whereIn('id', $unitIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($units->isEmpty()) {
                throw ActionRefused::because('Select at least one unit of this reservation.', 'no_units_selected');
            }

            if ($units->count() !== count(array_unique($unitIds))) {
                throw ActionRefused::because('One or more selected units could not be found for this reservation.', 'unit_not_found', 404);
            }

            $count = 0;

            foreach ($units as $unit) {
                /** @var ReservationUnit $unit */
                $result = ($this->addUnitAddOn)($actor, $unit, $data);

                if ($result->isRefused()) {
                    throw ActionRefused::because(
                        sprintf('Unit #%d refused add-on: %s', $unit->id, (string) $result->refusal),
                        (string) $result->refusal,
                    );
                }

                $count += count($result->addOns);
            }

            return $count;
        });
    }
}
