<?php

declare(strict_types=1);

namespace App\Services\Folio;

use App\Features\Packages;
use App\Models\Property\Property;
use App\Models\Rates\RatePlanInclusion;
use App\Services\Folio\Contracts\BillableNight;
use Laravel\Pennant\Feature;
use LogicException;

/** A single property's inclusion rules for one quote batch or audit step. */
final readonly class NightInclusions
{
    /** @param array<int, array<int, RatePlanInclusion>> $plans */
    private function __construct(private int $propertyId, private array $plans) {}

    public static function load(Property $property, ?BillableNight $night = null): self
    {
        $plans = [];
        if (Feature::for($property)->active(Packages::class)) {
            $query = RatePlanInclusion::query()->where('property_id', $property->id);
            if ($night !== null) {
                $query->where('rate_plan_id', $night->nightRatePlanId());
            }

            $items = $query->whereHas('ratePlan', fn ($query) => $query->packages())
                ->with('chargeItem.transactionCode')->orderBy('position')->get();

            foreach ($items as $item) {
                $plans[$item->rate_plan_id][$item->id] = $item;
            }
        }

        return new self($property->id, $plans);
    }

    /** @return array<int, RatePlanInclusion> */
    public function forNight(Property $property, BillableNight $night): array
    {
        if ($property->id !== $this->propertyId) {
            throw new LogicException('The inclusion rules belong to another property.');
        }

        return $this->plans === [] ? [] : ($this->plans[$night->nightRatePlanId()] ?? []);
    }
}
