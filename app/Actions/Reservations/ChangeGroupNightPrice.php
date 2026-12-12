<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Exceptions\ActionRefused;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sets one nightly price across every night of every selected unit of a reservation, all or nothing.
 */
final class ChangeGroupNightPrice
{
    public function __construct(private ChangeNightPrice $changeNightPrice) {}

    /**
     * @param  list<int>  $unitIds
     * @return array{units: int, changed: int, corrected: int}
     */
    public function __invoke(
        User $actor,
        Reservation $reservation,
        array $unitIds,
        string $price,
        string $reason,
    ): array {
        return DB::transaction(function () use ($actor, $reservation, $unitIds, $price, $reason): array {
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

            $changed = 0;
            $corrected = 0;

            foreach ($units as $unit) {
                /** @var ReservationUnit $unit */
                $nightIds = array_values($unit->nights()->orderBy('date')->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());
                $result = ($this->changeNightPrice)($actor, $unit, $nightIds, $price, $reason);

                if ($result->isRefused()) {
                    throw ActionRefused::because(
                        sprintf('Unit #%d refused price change: %s', $unit->id, (string) $result->refusal),
                        (string) $result->refusal,
                    );
                }

                $changed += $result->changed;
                $corrected += $result->corrected;
            }

            return ['units' => $units->count(), 'changed' => $changed, 'corrected' => $corrected];
        });
    }
}
