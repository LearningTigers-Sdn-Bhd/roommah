<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Data\Transportation\TransportLegData;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Exceptions\ActionRefused;
use App\Features\Transportation;
use App\Models\Reservations\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SetTransportLegs
{
    public function __construct(private readonly SetTransportLeg $set, private readonly ClearTransportLeg $clear) {}

    /** @param list<array{unit: int, mode: TransportMode, direction: TransportDirection, part: int, data: TransportLegData|null}> $changes */
    public function __invoke(User $actor, Reservation $reservation, array $changes): bool
    {
        return DB::transaction(function () use ($actor, $reservation, $changes): bool {
            $modes = Transportation::modes($reservation->property);
            foreach ($changes as $change) {
                if (! in_array($change['mode'], $modes, true)) {
                    throw ActionRefused::because(__('This transport mode is not on for this property.'), 'mode_off', 404);
                }
            }
            $ids = array_values(array_unique(array_column($changes, 'unit')));
            $units = $reservation->units()->where('property_id', $reservation->property_id)
                ->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($units->count() !== count($ids)) {
                throw ActionRefused::because(__('One or more rooms are no longer on this reservation.'), 'transport_unit_not_found', 404);
            }

            // Clear highest parts first and set lowest parts first to keep every transfer contiguous.
            usort($changes, static fn (array $left, array $right): int => ($left['data'] === null ? -$left['part'] : $left['part']) <=> ($right['data'] === null ? -$right['part'] : $right['part']));
            $postedKept = false;
            foreach ($changes as $change) {
                $unit = $units[$change['unit']];
                $kept = $change['data'] === null
                    ? ($this->clear)($actor, $unit, $change['mode'], $change['direction'], $change['part'])
                    : ($this->set)($actor, $unit, $change['data'])->oldChargePosted;
                $postedKept = $kept || $postedKept;
            }

            return $postedKept;
        }, 3);
    }
}
