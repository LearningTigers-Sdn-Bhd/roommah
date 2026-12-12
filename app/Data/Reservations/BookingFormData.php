<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class BookingFormData extends Data
{
    /**
     * @param  list<array{id: int, name: string, type: string, requires_external_reference: bool, requires_company: bool, is_walk_in: bool}>  $sources
     * @param  array{roomTypes: list<array{id: int, name: string, sell_unit: string, max_adults: int, max_children: int}>, ratePlans: list<array{id: int, name: string, pricing_basis: string, room_type_ids: list<int>, min_rooms: int|null, max_rooms: int|null}>}  $addUnitOptions
     * @param  list<array{id: int, name: string, charging_unit: string, default_amount: string|null, allow_override: bool}>  $chargeItems
     * @param  list<array{id: int, name: string, type: string, value: string|null}>  $discounts
     * @param  list<array{value: string, label: string}>  $billingModes
     * @param  list<array{value: string, label: string}>  $collectedTaxesPayers
     * @param  list<array{id: int, name: string, market: string|null}>  $companies
     * @param  list<array{id: int, name: string}>  $salesPeople
     * @param  list<array{id: int, name: string}>  $marketSegments
     * @param  list<array{code: string, name: string}>  $countries
     */
    public function __construct(
        public string $today,
        public string $checkInTime,
        public string $checkOutTime,
        public string $currency,
        public array $sources,
        public array $addUnitOptions,
        public array $chargeItems,
        public array $discounts,
        public array $billingModes,
        public array $collectedTaxesPayers,
        public array $companies,
        public array $salesPeople,
        public array $marketSegments,
        public bool $canChangePrice,
        public bool $canOverrideRestrictions,
        public bool $canManageGuests,
        public bool $canAddIdentity,
        public array $countries,
        public string $defaultNationalityCode,
    ) {}
}
