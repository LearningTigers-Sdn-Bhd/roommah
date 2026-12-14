<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Enums\Transportation\TransportChargeType;
use App\Enums\Transportation\TransportMode;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Transportation\UnitTransportLeg;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UpdateTransportTrip
{
    /** @param array<string, mixed> $changes */
    public function __invoke(User $actor, Property $property, int $id, array $changes, TransportMode $mode): void
    {
        DB::transaction(function () use ($actor, $property, $id, $changes, $mode): void {
            $leg = UnitTransportLeg::query()->where('property_id', $property->id)->where('mode', $mode)
                ->lockForUpdate()->findOrFail($id);
            if ($mode === TransportMode::Boat && $leg->charge_type === TransportChargeType::PerPerson && $leg->transport_departure_id === null) {
                throw ActionRefused::because(__('Assign a departure before editing this trip.'), 'departure_not_found');
            }
            if (array_key_exists('ticked', $changes) && (bool) $changes['ticked'] !== ($leg->ticked_at !== null)) {
                $leg->ticked_at = $changes['ticked'] ? now() : null;
                $leg->ticked_by = $changes['ticked'] ? $actor->id : null;
            }
            if (array_key_exists('note', $changes)) {
                $leg->note = $changes['note'];
            }
            if (! $leg->isDirty()) {
                return;
            }

            $leg->save();
            activity()->performedOn($leg->unit->reservation)->causedBy($actor)
                ->event($mode === TransportMode::Boat ? 'reservation.boat_trip_updated' : 'reservation.transfer_updated')
                ->withProperties(['reservation_unit_id' => $leg->reservation_unit_id, 'leg_id' => $leg->id, 'ticked' => $leg->ticked_at !== null])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })->log($mode === TransportMode::Boat ? 'Boat trip updated' : 'Transfer updated');
        });
    }
}
