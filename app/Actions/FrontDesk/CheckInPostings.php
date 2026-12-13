<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Folio\PostCharge;
use App\Actions\Folio\PostDayUseBlock;
use App\Actions\Folio\PostMissedNights;
use App\Data\Folio\NewChargeData;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Executes automatic ledger postings triggered during unit check-in (add-ons, day-use blocks, missed nights).
 */
final class CheckInPostings
{
    public function __construct(
        private PostCharge $postCharge,
        private PostDayUseBlock $postDayUseBlock,
        private PostMissedNights $postMissedNights,
    ) {}

    public function postForDayUse(?User $actor, ReservationUnit $unit, string $today, ?string $serviceDate): void
    {
        $addOns = $unit->addOns()->whereNull('folio_line_id')->orderBy('id')->get();
        $this->postAddOns($actor, $unit, $addOns);

        $result = ($this->postDayUseBlock)($actor, $unit, $today, $serviceDate);

        if ($result->isRefused()) {
            throw new UnitStayRefused(UnitStayResult::refused((string) $result->refusal));
        }
    }

    public function postForOvernight(?User $actor, ReservationUnit $unit): void
    {
        $addOns = $unit->addOns()->whereNull('service_date')->whereNull('folio_line_id')->orderBy('id')->get();
        $this->postAddOns($actor, $unit, $addOns);

        $result = ($this->postMissedNights)($actor, $unit);

        if ($result->isRefused()) {
            throw new UnitStayRefused(UnitStayResult::refused((string) $result->refusal));
        }
    }

    /**
     * @param  Collection<int, UnitAddOn>  $addOns
     */
    private function postAddOns(?User $actor, ReservationUnit $unit, Collection $addOns): void
    {
        foreach ($addOns as $addOn) {
            $result = ($this->postCharge)($actor, $unit, new NewChargeData(
                chargeItemId: $addOn->charge_item_id,
                transactionCodeId: null,
                description: null,
                quantity: $addOn->quantity,
                unitAmount: (string) $addOn->unit_amount,
                unitAddOnId: $addOn->id,
            ));

            if ($result->isRefused()) {
                throw new UnitStayRefused(UnitStayResult::refused((string) $result->refusal));
            }
        }
    }
}
