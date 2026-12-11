<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;

final class SeedCatalogueDefaults
{
    public function __construct(
        private SeedTransactionCodes $seedTransactionCodes,
        private SeedChargeItems $seedChargeItems,
        private SeedPaymentMethods $seedPaymentMethods,
        private SeedTaxes $seedTaxes,
        private SeedDiscounts $seedDiscounts,
        private SeedRoomRevenuePolicies $seedRoomRevenuePolicies,
    ) {}

    /**
     * Seed all default catalogues for a property in dependency order, locking the property row.
     * Safe to run repeatedly: existing rows keep staff edits and missing rows are restored.
     */
    public function __invoke(Property $property): void
    {
        DB::transaction(function () use ($property): void {
            $locked = Property::query()->whereKey($property->id)->lockForUpdate()->firstOrFail();

            ($this->seedTransactionCodes)($locked);
            ($this->seedChargeItems)($locked);
            ($this->seedPaymentMethods)($locked);
            ($this->seedTaxes)($locked);
            ($this->seedDiscounts)($locked);
            ($this->seedRoomRevenuePolicies)($locked);
        });
    }
}
