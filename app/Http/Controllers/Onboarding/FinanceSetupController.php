<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Catalogues\CreatePaymentMethod;
use App\Actions\Catalogues\CreateTax;
use App\Actions\Catalogues\UpdatePaymentMethod;
use App\Actions\Catalogues\UpdateTax;
use App\Http\Controllers\Catalogues\PaymentMethodController;
use App\Http\Controllers\Catalogues\TaxController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogues\PaymentMethodRequest;
use App\Http\Requests\Catalogues\TaxRequest;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Catalogues\Tax;
use App\Models\Property\Property;
use Illuminate\Http\RedirectResponse;

final class FinanceSetupController extends Controller
{
    public function createTax(
        TaxRequest $request,
        Property $property,
        CreateTax $action,
        TaxController $settings,
    ): RedirectResponse {
        return $settings->store($request, $property, $action);
    }

    public function updateTax(
        TaxRequest $request,
        Property $property,
        Tax $tax,
        UpdateTax $action,
        TaxController $settings,
    ): RedirectResponse {
        return $settings->update($request, $property, $tax, $action);
    }

    public function createPaymentMethod(
        PaymentMethodRequest $request,
        Property $property,
        CreatePaymentMethod $action,
        PaymentMethodController $settings,
    ): RedirectResponse {
        return $settings->store($request, $property, $action);
    }

    public function updatePaymentMethod(
        PaymentMethodRequest $request,
        Property $property,
        PaymentMethod $paymentMethod,
        UpdatePaymentMethod $action,
        PaymentMethodController $settings,
    ): RedirectResponse {
        return $settings->update($request, $property, $paymentMethod, $action);
    }
}
