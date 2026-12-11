<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Enums\Catalogues\AgeBandPricing;
use App\Exceptions\ActionRefused;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\ChargeItemChildPrice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/**
 * Keep a charge item's child prices in step with its charging unit and the property's age groups.
 *
 * A unit that does not price children has no rows. With no `$prices`, missing rows are
 * added at 100 percent when the item has a default amount, or Free otherwise.
 */
final class SyncChargeItemChildPrices
{
    /**
     * @param  list<array{property_age_group_id: int, pricing: string, value: string|int|float|null}>|null  $prices
     */
    public function __invoke(ChargeItem $chargeItem, ?array $prices): bool
    {
        $existing = $chargeItem->childPrices()->get()->keyBy('property_age_group_id');

        if (! $chargeItem->charging_unit->pricesChildren()) {
            if ($existing->isEmpty()) {
                return false;
            }

            $chargeItem->childPrices()->delete();

            return true;
        }

        $groupIds = [];
        foreach ($chargeItem->property->ageGroups()->pluck('id') as $id) {
            $groupIds[] = (int) $id;
        }

        return $prices === null
            ? $this->addMissing($chargeItem, $existing, $groupIds)
            : $this->replace($chargeItem, $existing, $groupIds, $prices);
    }

    /**
     * @param  Collection<int, ChargeItemChildPrice>  $existing
     * @param  list<int>  $groupIds
     */
    private function addMissing(ChargeItem $chargeItem, $existing, array $groupIds): bool
    {
        $hasDefault = $chargeItem->default_amount !== null;

        if (! $hasDefault && $existing->contains('pricing', AgeBandPricing::Percent)) {
            throw $this->needsDefaultAmount();
        }

        $changed = false;

        foreach ($groupIds as $groupId) {
            if ($existing->has($groupId)) {
                continue;
            }

            $chargeItem->childPrices()->create([
                'property_age_group_id' => $groupId,
                'pricing' => $hasDefault ? AgeBandPricing::Percent : AgeBandPricing::Free,
                'value' => $hasDefault ? '100.00' : null,
            ]);
            $changed = true;
        }

        return $changed;
    }

    /**
     * @param  Collection<int, ChargeItemChildPrice>  $existing
     * @param  list<int>  $groupIds
     * @param  list<array{property_age_group_id: int, pricing: string, value: string|int|float|null}>  $prices
     */
    private function replace(ChargeItem $chargeItem, $existing, array $groupIds, array $prices): bool
    {
        $sent = array_map(static fn (array $price): int => (int) $price['property_age_group_id'], $prices);

        if (count($sent) !== count($groupIds) || array_diff($sent, $groupIds) !== []) {
            throw ActionRefused::because(
                __('The age groups changed. Reload the page and try again.'),
                'age_groups_changed',
            );
        }

        $changed = false;

        foreach ($prices as $price) {
            $pricing = AgeBandPricing::from((string) $price['pricing']);

            if ($pricing === AgeBandPricing::Percent && $chargeItem->default_amount === null) {
                throw $this->needsDefaultAmount();
            }

            $value = $pricing === AgeBandPricing::Free
                ? null
                : BigDecimal::of((string) $price['value'])->toScale(2, RoundingMode::HalfUp)->__toString();
            $row = $existing->get($price['property_age_group_id']);

            if ($row === null) {
                $chargeItem->childPrices()->create([
                    'property_age_group_id' => $price['property_age_group_id'],
                    'pricing' => $pricing,
                    'value' => $value,
                ]);
                $changed = true;
            } elseif ($row->pricing !== $pricing || $row->value !== $value) {
                $row->update(['pricing' => $pricing, 'value' => $value]);
                $changed = true;
            }
        }

        $remove = $existing->keys()->diff($sent)->all();
        if ($remove !== []) {
            $chargeItem->childPrices()->whereIn('property_age_group_id', $remove)->delete();
            $changed = true;
        }

        return $changed;
    }

    private function needsDefaultAmount(): ActionRefused
    {
        return ActionRefused::because(
            __('A percentage needs a default amount. Choose Free or a fixed amount.'),
            'child_price_needs_default_amount',
        );
    }
}
