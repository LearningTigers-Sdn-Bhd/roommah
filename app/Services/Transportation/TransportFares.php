<?php

declare(strict_types=1);

namespace App\Services\Transportation;

use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Catalogues\TransactionCategory;
use App\Models\Catalogues\ChargeItem;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Builder;

/**
 * A fare is a Transport charge item charged per guest or once per trip. There is no fares table.
 */
final class TransportFares
{
    /**
     * Every Transport charge item with one of the two fare units, available or not.
     *
     * @return Builder<ChargeItem>
     */
    public function query(Property $property): Builder
    {
        return ChargeItem::query()
            ->where('property_id', $property->id)
            ->whereIn('charging_unit', [ChargingUnit::PerGuest->value, ChargingUnit::PerItem->value])
            ->whereHas('transactionCode', fn (Builder $codes) => $codes->where('category', TransactionCategory::Transport->value));
    }

    /**
     * The available fares a picker may offer for one unit: a fixed price and never added to every booking.
     *
     * @return list<ChargeItem>
     */
    public function options(Property $property, ChargingUnit $unit): array
    {
        return array_values($this->query($property)
            ->active()
            ->where('charging_unit', $unit->value)
            ->whereNotNull('default_amount')
            ->where('auto_add', false)
            ->ordered()
            ->get()
            ->all());
    }

    /**
     * Whether an item may be picked as a fare of this unit. A value a route already holds is kept by the caller.
     */
    public function fits(Property $property, int $chargeItemId, ChargingUnit $unit): bool
    {
        return $this->query($property)
            ->active()
            ->whereKey($chargeItemId)
            ->where('charging_unit', $unit->value)
            ->whereNotNull('default_amount')
            ->where('auto_add', false)
            ->exists();
    }
}
