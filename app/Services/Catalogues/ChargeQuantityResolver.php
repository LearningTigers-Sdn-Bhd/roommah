<?php

declare(strict_types=1);

namespace App\Services\Catalogues;

use App\Enums\Catalogues\AgeBandPricing;
use App\Enums\Catalogues\ChargingUnit;
use Carbon\CarbonImmutable;

/**
 * Turns a charging unit and stay window into scheduled add-on rows.
 * Nightly units produce one row per night on or after the business date.
 */
final class ChargeQuantityResolver
{
    /**
     * @return list<array{service_date: CarbonImmutable|null, quantity: int, age_group_id: int|null, child_price: array{pricing: AgeBandPricing, value: string|null}|null}>
     */
    public function rows(
        ChargingUnit $chargingUnit,
        CarbonImmutable $arrivalDate,
        CarbonImmutable $departureDate,
        int $adults,
        int $children,
        CarbonImmutable $businessDate,
        ?int $quantity = null,
        ?CarbonImmutable $serviceDate = null,
        ?ChildPriceSplit $split = null,
    ): array {
        $guests = $adults + $children;

        return match ($chargingUnit) {
            ChargingUnit::PerNight => $this->nightly($arrivalDate, $departureDate, $businessDate, [['quantity' => 1, 'group' => null]]),
            ChargingUnit::PerGuestNight => $this->nightly($arrivalDate, $departureDate, $businessDate, $this->guestRows($adults, $guests, $split)),
            ChargingUnit::PerItem => $this->undated($serviceDate, [['quantity' => $quantity ?? 1, 'group' => null]]),
            ChargingUnit::PerStay => $this->undated($serviceDate, [['quantity' => 1, 'group' => null]]),
            ChargingUnit::PerGuest => $this->undated($serviceDate, $this->guestRows($adults, $guests, $split)),
        };
    }

    /**
     * @return list<array{quantity: int, group: array{age_group_id: int, pricing: AgeBandPricing, value: string|null}|null}>
     */
    private function guestRows(int $adults, int $guests, ?ChildPriceSplit $split): array
    {
        if ($split === null) {
            return [['quantity' => $guests, 'group' => null]];
        }

        $rows = [['quantity' => $adults + $split->adultChildren, 'group' => null]];

        foreach ($split->groups as $group) {
            $rows[] = ['quantity' => $group['count'], 'group' => $group];
        }

        return array_values(array_filter($rows, static fn (array $row): bool => $row['quantity'] > 0));
    }

    /**
     * @param  list<array{quantity: int, group: array{age_group_id: int, pricing: AgeBandPricing, value: string|null}|null}>  $parts
     * @return list<array{service_date: CarbonImmutable|null, quantity: int, age_group_id: int|null, child_price: array{pricing: AgeBandPricing, value: string|null}|null}>
     */
    private function undated(?CarbonImmutable $serviceDate, array $parts): array
    {
        return array_map(fn (array $part): array => $this->row($serviceDate, $part), $parts);
    }

    /**
     * @param  list<array{quantity: int, group: array{age_group_id: int, pricing: AgeBandPricing, value: string|null}|null}>  $parts
     * @return list<array{service_date: CarbonImmutable|null, quantity: int, age_group_id: int|null, child_price: array{pricing: AgeBandPricing, value: string|null}|null}>
     */
    private function nightly(CarbonImmutable $arrivalDate, CarbonImmutable $departureDate, CarbonImmutable $businessDate, array $parts): array
    {
        $rows = [];
        $departure = $departureDate->startOfDay();

        for ($night = $arrivalDate->startOfDay(); $night->lt($departure); $night = $night->addDay()) {
            if ($night->gte($businessDate->startOfDay())) {
                foreach ($parts as $part) {
                    $rows[] = $this->row($night, $part);
                }
            }
        }

        return $rows;
    }

    /**
     * @param  array{quantity: int, group: array{age_group_id: int, pricing: AgeBandPricing, value: string|null}|null}  $part
     * @return array{service_date: CarbonImmutable|null, quantity: int, age_group_id: int|null, child_price: array{pricing: AgeBandPricing, value: string|null}|null}
     */
    private function row(?CarbonImmutable $serviceDate, array $part): array
    {
        return [
            'service_date' => $serviceDate,
            'quantity' => $part['quantity'],
            'age_group_id' => $part['group']['age_group_id'] ?? null,
            'child_price' => $part['group'] === null ? null : [
                'pricing' => $part['group']['pricing'],
                'value' => $part['group']['value'],
            ],
        ];
    }
}
