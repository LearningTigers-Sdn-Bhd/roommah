<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\TransportCrewMember;
use App\Models\Transportation\TransportRun;
use App\Models\Transportation\TransportVehicle;
use App\Models\Transportation\UnitTransportLeg;
use App\Models\User;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Transportation\TransportLegAccess;
use Illuminate\Support\Facades\DB;

final class AssignTransferRun
{
    public function __construct(
        private readonly PlaceTransferOnRun $place,
        private readonly TransportLegAccess $access,
        private readonly PropertyBusinessDate $businessDate,
    ) {}

    /** @param list<int> $ids */
    public function __invoke(User $actor, Property $property, array $ids, ?int $vehicle, ?int $driver, ?int $guide, ?string $time): void
    {
        DB::transaction(function () use ($actor, $property, $ids, $vehicle, $driver, $guide, $time): void {
            $query = UnitTransportLeg::query()->where('property_id', $property->id)->where('mode', TransportMode::Road)->whereKey($ids);
            $units = ReservationUnit::query()->where('property_id', $property->id)->with('reservation')
                ->whereIn('id', (clone $query)->select('reservation_unit_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $legs = $query->orderBy('id')->lockForUpdate()->get();
            if ($legs->count() !== count($ids) || $legs->contains(fn (UnitTransportLeg $leg): bool => ! $units->has($leg->reservation_unit_id))) {
                throw ActionRefused::because(__('One or more transfers were not found. Reload and choose again.'), 'transfer_not_found', 404);
            }

            $this->lockPicks($property, $vehicle, $driver, $guide);

            $floor = $this->businessDate->date($property)->toDateString();
            $runs = [];
            foreach ($legs as $leg) {
                $unit = $units[$leg->reservation_unit_id]->setRelation('property', $property);
                $this->access->assertCanChange($unit, TransportMode::Road, $leg->direction);
                $date = $leg->direction === TransportDirection::In ? $unit->arrival_date : $unit->departure_date;
                if ($date->toDateString() < $floor) {
                    throw ActionRefused::because(__('Past transfers cannot be reassigned.'), 'transfer_past');
                }
                if ($time !== null && substr((string) $leg->pickup_time, 0, 5) !== $time) {
                    $leg->pickup_time = $time.':00';
                    $leg->ticked_at = null;
                    $leg->ticked_by = null;
                }
                $run = ($this->place)($unit, $leg, $vehicle, $driver);
                if ($run !== null) {
                    $runs[$run->id] = $run;
                }
                $this->log($actor, $property, $unit, $leg);
            }
            foreach ($runs as $run) {
                $this->syncGuide($run, $guide === $driver ? null : $guide);
            }
        }, 3);
    }

    private function lockPicks(Property $property, ?int $vehicle, ?int $driver, ?int $guide): void
    {
        if ($vehicle !== null && TransportVehicle::query()->where('property_id', $property->id)
            ->where('mode', TransportMode::Road)->where('active', true)->whereKey($vehicle)->sharedLock()->first(['id']) === null) {
            throw ActionRefused::because(__('Pick an available van.'), 'van_not_available');
        }
        $crew = array_values(array_unique(array_filter([$driver, $guide])));
        if ($crew !== []) {
            $available = TransportCrewMember::query()->where('property_id', $property->id)->where('active', true)
                ->whereKey($crew)->orderBy('id')->sharedLock()->pluck('id')->all();
            if (array_diff($crew, $available) !== []) {
                throw ActionRefused::because(__('Pick an available driver and guide.'), 'crew_not_available');
            }
        }
    }

    private function syncGuide(TransportRun $run, ?int $guide): void
    {
        $pivot = $run->crew()->newPivotQuery()->where('in_charge', false);
        $pivot->delete();
        if ($guide !== null) {
            $run->crew()->attach($guide, ['property_id' => $run->property_id, 'in_charge' => false]);
        }
    }

    private function log(User $actor, Property $property, ReservationUnit $unit, UnitTransportLeg $leg): void
    {
        activity()->performedOn($unit->reservation)->causedBy($actor)->event('reservation.transfer_assigned')
            ->withProperties(['reservation_unit_id' => $unit->id, 'leg_id' => $leg->id, 'transport_run_id' => $leg->transport_run_id])
            ->tap(static function (Activity $activity) use ($property): void {
                $activity->property_id = $property->id;
            })->log('Transfer assignment saved');
    }
}
