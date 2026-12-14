<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Catalogues\CreateChargeItem;
use App\Actions\Catalogues\CreateDiscount;
use App\Actions\Catalogues\UpdateChargeItem;
use App\Actions\Catalogues\UpdateDiscount;
use App\Actions\Rates\CreateRatePlan;
use App\Actions\Rates\SaveBulkRates;
use App\Http\Controllers\Catalogues\ChargeItemController;
use App\Http\Controllers\Catalogues\DiscountController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Rates\RateBulkController;
use App\Http\Controllers\Rates\RatePlanController;
use App\Http\Requests\Catalogues\DiscountRequest;
use App\Http\Requests\Catalogues\StoreChargeItemRequest;
use App\Http\Requests\Catalogues\UpdateChargeItemRequest;
use App\Http\Requests\Rates\CreateRatePlanRequest;
use App\Http\Requests\Rates\SaveBulkRatesRequest;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\Discount;
use App\Models\Property\Property;
use Illuminate\Http\RedirectResponse;

final class PricingSetupController extends Controller
{
    public function createRatePlan(
        CreateRatePlanRequest $request,
        Property $property,
        CreateRatePlan $action,
        RatePlanController $settings,
    ): RedirectResponse {
        return $settings->store($request, $property, $action);
    }

    public function saveRates(
        SaveBulkRatesRequest $request,
        Property $property,
        SaveBulkRates $action,
        RateBulkController $settings,
    ): RedirectResponse {
        return $settings->saveMany($request, $property, $action);
    }

    public function createChargeItem(
        StoreChargeItemRequest $request,
        Property $property,
        CreateChargeItem $action,
        ChargeItemController $settings,
    ): RedirectResponse {
        return $settings->store($request, $property, $action);
    }

    public function updateChargeItem(
        UpdateChargeItemRequest $request,
        Property $property,
        ChargeItem $chargeItem,
        UpdateChargeItem $action,
        ChargeItemController $settings,
    ): RedirectResponse {
        return $settings->update($request, $property, $chargeItem, $action);
    }

    public function createDiscount(
        DiscountRequest $request,
        Property $property,
        CreateDiscount $action,
        DiscountController $settings,
    ): RedirectResponse {
        return $settings->store($request, $property, $action);
    }

    public function updateDiscount(
        DiscountRequest $request,
        Property $property,
        Discount $discount,
        UpdateDiscount $action,
        DiscountController $settings,
    ): RedirectResponse {
        return $settings->update($request, $property, $discount, $action);
    }
}
