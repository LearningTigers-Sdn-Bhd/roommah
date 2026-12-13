<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Enums\Catalogues\ChargingUnit;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use Carbon\CarbonImmutable;

final class AddNightlyAddOnRows
{
    /**
     * @param  list<CarbonImmutable>  $newNights
     */
    public function __invoke(ReservationUnit $unit, array $newNights, CarbonImmutable $businessDate): int
    {
        $dates = array_values(array_filter($newNights, static fn (CarbonImmutable $n): bool => $n->gte($businessDate)));

        if ($dates === []) {
            return 0;
        }

        $templates = $unit->addOns()
            ->whereHas('chargeItem', static fn ($item) => $item->whereIn('charging_unit', [ChargingUnit::PerNight->value, ChargingUnit::PerGuestNight->value]))
            ->orderBy('id')
            ->get()
            ->keyBy(static fn (UnitAddOn $addOn): string => $addOn->charge_item_id.':'.($addOn->property_age_group_id ?? 'adult'));

        $created = 0;

        foreach ($templates as $template) {
            $existing = $unit->addOns()
                ->where('charge_item_id', $template->charge_item_id)
                ->where('property_age_group_id', $template->property_age_group_id)
                ->whereNotNull('service_date')
                ->pluck('service_date')
                ->map(static fn (mixed $date): string => CarbonImmutable::parse((string) $date)->toDateString())
                ->all();

            foreach ($dates as $date) {
                if (in_array($date->toDateString(), $existing, true)) {
                    continue;
                }

                $unit->addOns()->create([
                    'charge_item_id' => $template->charge_item_id,
                    'quantity' => $template->quantity,
                    'unit_amount' => $template->unit_amount,
                    'service_date' => $date->toDateString(),
                    'property_age_group_id' => $template->property_age_group_id,
                ]);
                $created++;
            }
        }

        return $created;
    }
}
