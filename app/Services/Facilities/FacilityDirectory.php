<?php

declare(strict_types=1);

namespace App\Services\Facilities;

use App\Data\Catalogues\TaxOptionData;
use App\Data\Facilities\FacilityData;
use App\Enums\Facilities\FacilityBookedBy;
use App\Enums\Facilities\FacilityKind;
use App\Enums\Facilities\FacilityRateBasis;
use App\Models\Facilities\Facility;
use App\Models\Property\Property;

final class FacilityDirectory
{
    /** @return list<FacilityData> */
    public function list(Property $property, FacilityKind $kind): array
    {
        return array_values(Facility::query()->where('property_id', $property->id)->where('kind', $kind)
            ->orderByDesc('active')->ordered()->with(['chargeItem.transactionCode', 'chargeItem.taxes', 'sessions'])
            ->get()->map(FacilityData::fromModel(...))->all());
    }

    /** @return array<string, mixed> */
    public function options(Property $property): array
    {
        return [
            'currency' => $property->settings()->value('currency'),
            'bookedByOptions' => FacilityBookedBy::options(),
            'rateBasisOptions' => FacilityRateBasis::optionsByBookedBy(),
            'taxOptions' => $property->taxes()->orderBy('name')->get()->map(TaxOptionData::fromTax(...))->all(),
        ];
    }
}
