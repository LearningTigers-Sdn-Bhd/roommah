<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Enums\Catalogues\ChargingUnit;
use App\Models\Catalogues\ChargeItem;
use App\Models\Property\Property;
use App\Services\Catalogues\CataloguePresets;
use Illuminate\Support\Facades\DB;

final class SeedChargeItems
{
    public function __construct(
        private CataloguePresets $presets,
    ) {}

    /**
     * Create starter charge items for the general system charge codes.
     */
    public function __invoke(Property $property): void
    {
        DB::transaction(function () use ($property): void {
            foreach ($this->presets->chargeItemCodes() as $systemCode) {
                $transactionCode = $property->transactionCodes()
                    ->where('system_key', $systemCode->value)
                    ->first();

                if ($transactionCode === null || $transactionCode->chargeItem()->exists()) {
                    continue;
                }

                $nameTaken = $property->chargeItems()
                    ->whereRaw('lower(name) = ?', [mb_strtolower($transactionCode->name)])
                    ->exists();

                if ($nameTaken) {
                    continue;
                }

                $chargeItem = new ChargeItem([
                    'name' => $transactionCode->name,
                    'description' => null,
                    'default_amount' => null,
                    'charging_unit' => ChargingUnit::PerItem,
                    'allow_override' => true,
                    'auto_add' => false,
                    'auto_add_channels' => false,
                    'housekeeping_item' => false,
                    'position' => ((int) $property->chargeItems()->active()->max('position')) + 1,
                    'active' => $transactionCode->active,
                ]);
                $chargeItem->property_id = $property->id;
                $chargeItem->transaction_code_id = $transactionCode->id;
                $chargeItem->save();
            }
        });
    }
}
