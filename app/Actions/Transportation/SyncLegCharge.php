<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Actions\Reservations\AddUnitAddOn;
use App\Actions\Reservations\RemoveUnitAddOn;
use App\Data\Reservations\NewAddOnData;
use App\Enums\Transportation\TransportChargeType;
use App\Exceptions\ActionRefused;
use App\Models\Rates\RatePlanInclusion;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\Transportation\UnitTransportLeg;
use App\Models\User;

/**
 * The one charge sync of every leg. Runs inside the leg Actions, so a leg never goes without its charge.
 */
final class SyncLegCharge
{
    public function __construct(
        private readonly AddUnitAddOn $addUnitAddOn,
        private readonly RemoveUnitAddOn $removeUnitAddOn,
    ) {}

    /**
     * Removes the leg's unposted charge rows, then adds the charge its route and type call for. Included and Own add
     * nothing. A plan that already includes the fare, or a room that already has it as its own add-on, adds nothing.
     *
     * @return bool True when an old charge row was already posted and stays.
     */
    public function __invoke(User $actor, ReservationUnit $unit, UnitTransportLeg $leg): bool
    {
        $postedKept = $this->removeUnposted($actor, $unit, $leg);
        $itemId = $this->chargeItemId($leg);

        if ($itemId === null || $this->alreadyCovered($unit, $itemId)) {
            return $postedKept;
        }

        $result = ($this->addUnitAddOn)($actor, $unit, new NewAddOnData($itemId));

        if ($result->isRefused()) {
            throw ActionRefused::because(__('The fare of this route cannot be added. Pick an available fare for the route first.'), 'charge_not_found');
        }

        $leg->addOns()->attach(array_map(static fn (UnitAddOn $addOn): int => $addOn->id, $result->addOns));

        return $postedKept;
    }

    /**
     * Removes the leg's charge rows that are not posted yet.
     *
     * @return bool True when a posted row was kept.
     */
    public function removeUnposted(User $actor, ReservationUnit $unit, UnitTransportLeg $leg): bool
    {
        $postedKept = false;

        foreach ($leg->addOns()->orderBy('unit_add_ons.id')->get() as $addOn) {
            try {
                ($this->removeUnitAddOn)($actor, $unit, $addOn);
            } catch (ActionRefused $refused) {
                if ($refused->errorCode !== 'add_on_already_posted') {
                    throw $refused;
                }

                $postedKept = true;
            }
        }

        return $postedKept;
    }

    private function chargeItemId(UnitTransportLeg $leg): ?int
    {
        if (! $leg->charge_type->addsCharge()) {
            return null;
        }

        if ($leg->departure !== null) {
            return $leg->departure->charge_item_id ?? $leg->departure->route->per_person_charge_item_id;
        }

        $route = $leg->route;

        return $leg->charge_type === TransportChargeType::PerPerson
            ? $route?->per_person_charge_item_id
            : $route?->private_charge_item_id;
    }

    private function alreadyCovered(ReservationUnit $unit, int $chargeItemId): bool
    {
        $inPlan = RatePlanInclusion::query()
            ->where('property_id', $unit->property_id)
            ->where('rate_plan_id', $unit->rate_plan_id)
            ->where('charge_item_id', $chargeItemId)
            ->exists();

        return $inPlan || $unit->addOns()
            ->where('charge_item_id', $chargeItemId)
            ->whereNotIn('id', UnitTransportLeg::query()->where('property_id', $unit->property_id)->where('reservation_unit_id', $unit->id)
                ->join('unit_transport_leg_add_ons as links', 'links.unit_transport_leg_id', '=', 'unit_transport_legs.id')->select('links.unit_add_on_id'))
            ->exists();
    }
}
