<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Events\Reservations\ReservationChanged;
use App\Exceptions\ActionRefused;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\Reservations\UnitNight;
use App\Models\User;
use App\Services\Reservations\StayExtras;
use Illuminate\Support\Facades\DB;

/**
 * Removes an unposted Confirmed unit from a multi-unit reservation.
 */
final class RemoveUnit
{
    public function __construct(
        private SyncReservationStatus $syncReservationStatus,
        private SyncRoutingRules $syncRoutingRules,
        private StayExtras $stayExtras,
    ) {}

    public function __invoke(User $actor, ReservationUnit $unit): void
    {
        DB::transaction(function () use ($actor, $unit): void {
            $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);

            if ($locked->status !== UnitStatus::Confirmed) {
                throw ActionRefused::because(
                    'Only a confirmed unit can be removed from a reservation.',
                    'unit_not_open',
                );
            }

            $reservation = $locked->reservation()->lockForUpdate()->firstOrFail();
            $liveUnits = $reservation->units()
                ->whereIn('status', array_map(static fn (UnitStatus $s): string => $s->value, UnitStatus::holdingInventory()))
                ->count();

            if ($liveUnits <= 1) {
                throw ActionRefused::because(
                    'Cannot remove the last unit of a reservation. Cancel the reservation instead.',
                    'last_unit_cannot_remove',
                );
            }

            $hasPostedLines = FolioLine::query()
                ->where('property_id', $locked->property_id)
                ->where(static function ($query) use ($locked): void {
                    $query->whereIn('folio_id', $locked->folios()->select('id'))
                        ->orWhereMorphedTo('source', $locked)
                        ->orWhere(static fn ($line) => $line->where('source_type', (new UnitNight)->getMorphClass())
                            ->whereIn('source_id', $locked->nights()->select('id')))
                        ->orWhere(static fn ($line) => $line->where('source_type', (new UnitAddOn)->getMorphClass())
                            ->whereIn('source_id', $locked->addOns()->select('id')));
                })
                ->exists();

            if ($hasPostedLines) {
                throw ActionRefused::because(
                    'This unit already has posted folio lines and cannot be removed.',
                    'unit_has_posted_lines',
                );
            }

            $unitId = $locked->id;
            $stayType = $locked->stay_type;
            $firstNight = $locked->arrival_date->toDateString();
            $lastNight = $locked->departure_date->subDay()->toDateString();
            $roomTypeId = $locked->room_type_id;
            $ratePlanId = $locked->rate_plan_id;
            $this->stayExtras->cancelled($actor, $locked);
            $locked->delete();

            if ($stayType === StayType::Overnight) {
                event(new ReservationChanged($reservation->property_id, $firstNight, $lastNight, $roomTypeId, $ratePlanId));
            }

            ($this->syncReservationStatus)($reservation);
            ($this->syncRoutingRules)($reservation);

            activity()
                ->performedOn($reservation)
                ->causedBy($actor)
                ->event('reservation.unit_removed')
                ->withProperties([
                    'property_id' => $reservation->property_id,
                    'reservation_unit_id' => $unitId,
                ])
                ->tap(static function (Activity $activity) use ($reservation): void {
                    $activity->property_id = $reservation->property_id;
                })
                ->log('Unit removed from reservation');
        });
    }
}
