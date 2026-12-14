<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Data\Transportation\TransportLegData;
use App\Enums\Transportation\TransportChargeType;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\TransportRoute;
use App\Models\Transportation\UnitTransportLeg;
use App\Models\User;
use App\Services\Transportation\TransportLegAccess;
use Illuminate\Support\Facades\DB;

final class SetTransportLeg
{
    /** A safety cap on the parts of one road transfer, not a business rule. */
    public const int MAX_PARTS = 5;

    public function __construct(
        private readonly TransportLegAccess $access,
        private readonly SyncLegCharge $syncCharge,
        private readonly ReserveBoatSeats $reserveBoatSeats,
        private readonly SyncRoadStayDates $syncRoadDates,
    ) {}

    /**
     * Sets one leg of a room: a boat in or out, or one part of a road transfer. Checks, writes the leg, syncs its
     * charge and logs, all in one transaction. A refusal rolls everything back.
     *
     * @throws ActionRefused
     */
    public function __invoke(User $actor, ReservationUnit $unit, TransportLegData $data): TransportLegResult
    {
        return DB::transaction(function () use ($actor, $unit, $data): TransportLegResult {
            $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);
            $this->access->assertCanChange($locked, $data->mode, $data->direction);

            if (! in_array($data->chargeType, $data->mode->chargeTypes(), true)) {
                throw ActionRefused::because(__('This charge type is not offered for :mode.', ['mode' => $data->mode->label()]), 'charge_type');
            }

            $this->checkPart($locked, $data);
            $route = $this->route($locked, $data);
            $departure = null;
            $runId = null;
            if ($data->mode === TransportMode::Boat && $data->chargeType === TransportChargeType::PerPerson) {
                [$departure, $runId, $time] = ($this->reserveBoatSeats)($locked, $data->direction, $data->departureId, $data->runId);
            } else {
                $time = $this->time($data);
            }

            $leg = UnitTransportLeg::query()
                ->where('property_id', $locked->property_id)
                ->where('reservation_unit_id', $locked->id)
                ->where('mode', $data->mode->value)
                ->where('direction', $data->direction->value)
                ->where('part', $data->part)
                ->lockForUpdate()
                ->first() ?? new UnitTransportLeg;

            if ($data->mode === TransportMode::Road) {
                $runId = $leg->transport_run_id;
            }

            $chargeChanged = ! $leg->exists || $leg->charge_type !== $data->chargeType
                || $leg->transport_route_id !== $route?->id || $leg->transport_departure_id !== $departure?->id;
            $roadTimeChanged = $data->mode === TransportMode::Road && $leg->exists && $time !== $leg->pickup_time;
            $moved = $chargeChanged || $leg->transport_run_id !== $runId || $roadTimeChanged;

            $leg->fill([
                'mode' => $data->mode,
                'direction' => $data->direction,
                'part' => $data->part,
                'charge_type' => $data->chargeType,
                'transport_route_id' => $route?->id,
                'pickup_time' => $data->mode === TransportMode::Road ? $time : null,
                'flight_number' => $data->mode === TransportMode::Road && $data->flightNumber !== null ? mb_strtoupper($data->flightNumber) : null,
                'bags' => $data->mode === TransportMode::Road ? $data->bags : null,
                'note' => $data->note,
                'handover_note' => $data->mode === TransportMode::Road ? $data->handoverNote : null,
            ]);
            $leg->property_id = $locked->property_id;
            $leg->reservation_unit_id = $locked->id;
            $leg->transport_departure_id = $departure?->id;
            $leg->transport_run_id = $runId;

            if ($leg->exists && $moved) {
                // A tick says the guests arrived or left on the old trip, so it no longer says anything.
                $leg->ticked_at = null;
                $leg->ticked_by = null;
            }

            $timeField = $data->direction === TransportDirection::In ? 'arrival_time' : 'departure_time';
            $timeChanged = $data->mode->setsUnitTime() && $time !== null && $locked->{$timeField} !== $time;

            if ($leg->exists && ! $leg->isDirty() && ! $timeChanged) {
                return new TransportLegResult($leg, false);
            }

            if ($roadTimeChanged && $runId !== null) {
                $this->syncRoadDates->move($locked, $leg);
            } else {
                $leg->save();
            }
            if ($timeChanged) {
                $locked->forceFill([$timeField => $time])->save();
            }

            $leg->setRelation('route', $route)->setRelation('departure', $departure);
            $postedKept = $chargeChanged && ($this->syncCharge)($actor, $locked, $leg);

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.transport_leg_set')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->id,
                    'mode' => $data->mode->value,
                    'direction' => $data->direction->value,
                    'part' => $data->part,
                    'charge_type' => $data->chargeType->value,
                    'transport_route_id' => $route?->id,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log($data->direction->label($data->mode).': '.$data->chargeType->label($data->mode));

            return new TransportLegResult($leg, $postedKept);
        }, 3);
    }

    private function route(ReservationUnit $unit, TransportLegData $data): ?TransportRoute
    {
        $needsRoute = $data->mode === TransportMode::Road;

        if ($data->routeId === null) {
            if ($needsRoute) {
                throw ActionRefused::because(__('Pick an available route.'), 'route_not_found');
            }

            return null;
        }

        if ($data->mode === TransportMode::Boat && $data->chargeType !== TransportChargeType::Private) {
            return null;
        }

        $route = TransportRoute::query()
            ->where('property_id', $unit->property_id)
            ->where('mode', $data->mode->value)
            ->where('active', true)
            ->lockForUpdate()
            ->find($data->routeId);

        if ($route === null) {
            throw ActionRefused::because(__('Pick an available route.'), 'route_not_found');
        }

        return $route;
    }

    private function time(TransportLegData $data): ?string
    {
        $needsTime = $data->mode === TransportMode::Road || $data->chargeType !== TransportChargeType::PerPerson;

        if (! $needsTime) {
            return null;
        }

        if ($data->time === null || preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $data->time) !== 1) {
            throw ActionRefused::because(__('Enter the time as HH:MM.'), 'time_required');
        }

        return strlen($data->time) === 5 ? $data->time.':00' : $data->time;
    }

    private function checkPart(ReservationUnit $unit, TransportLegData $data): void
    {
        if ($data->part < 1 || $data->part > self::MAX_PARTS || ($data->mode === TransportMode::Boat && $data->part !== 1)) {
            throw ActionRefused::because(__('This part is not allowed.'), 'part_not_allowed');
        }

        if ($data->part > 1 && ! UnitTransportLeg::query()
            ->where('property_id', $unit->property_id)
            ->where('reservation_unit_id', $unit->id)
            ->where('mode', $data->mode->value)
            ->where('direction', $data->direction->value)
            ->where('part', $data->part - 1)
            ->exists()) {
            throw ActionRefused::because(__('Set part :part first.', ['part' => $data->part - 1]), 'previous_part_missing');
        }
    }
}
