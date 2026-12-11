<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Enums\Catalogues\DiscountScope;
use App\Enums\Catalogues\DiscountType;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Models\Catalogues\Discount;
use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;

final class SeedDiscounts
{
    /**
     * Create the starter open discount on the DISCOUNT system code.
     */
    public function __invoke(Property $property): void
    {
        DB::transaction(function () use ($property): void {
            $transactionCode = $property->transactionCodes()
                ->where('system_key', SystemTransactionCode::Discount->value)
                ->first();

            if ($transactionCode === null || $transactionCode->discount()->exists()) {
                return;
            }

            $nameTaken = $property->discounts()
                ->whereRaw('lower(name) = ?', [mb_strtolower($transactionCode->name)])
                ->exists();

            if ($nameTaken) {
                return;
            }

            $discount = new Discount([
                'name' => $transactionCode->name,
                'type' => DiscountType::Open,
                'value' => null,
                'allow_override' => true,
                'scope' => DiscountScope::AllCharges,
                'position' => ((int) $property->discounts()->active()->max('position')) + 1,
                'active' => $transactionCode->active,
            ]);
            $discount->property_id = $property->id;
            $discount->transaction_code_id = $transactionCode->id;
            $discount->save();
        });
    }
}
