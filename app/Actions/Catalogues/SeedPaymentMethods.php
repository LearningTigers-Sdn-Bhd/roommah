<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Enums\Catalogues\SurchargeType;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Property\Property;
use App\Services\Catalogues\CataloguePresets;
use Illuminate\Support\Facades\DB;

final class SeedPaymentMethods
{
    public function __construct(
        private CataloguePresets $presets,
    ) {}

    /**
     * Create country payment-method presets while preserving property-owned changes.
     */
    public function __invoke(Property $property): void
    {
        DB::transaction(function () use ($property): void {
            foreach ($this->presets->paymentMethods((string) $property->country_code) as $preset) {
                $transactionCode = $property->transactionCodes()
                    ->where('system_key', $preset['systemCode']->value)
                    ->first();

                if ($transactionCode === null || $transactionCode->paymentMethod()->exists()) {
                    continue;
                }

                $nameTaken = $property->paymentMethods()
                    ->whereRaw('lower(name) = ?', [mb_strtolower($transactionCode->name)])
                    ->exists();

                if ($nameTaken) {
                    continue;
                }

                $paymentMethod = new PaymentMethod([
                    'name' => $transactionCode->name,
                    'type' => $preset['type'],
                    'surcharge_type' => SurchargeType::None,
                    'surcharge_value' => null,
                    'surcharge_charge_item_id' => null,
                    'requires_reference' => $preset['requiresReference'],
                    'position' => ((int) $property->paymentMethods()->max('position')) + 1,
                    'active' => $preset['active'],
                ]);
                $paymentMethod->property_id = $property->id;
                $paymentMethod->transaction_code_id = $transactionCode->id;
                $paymentMethod->save();
            }
        });
    }
}
