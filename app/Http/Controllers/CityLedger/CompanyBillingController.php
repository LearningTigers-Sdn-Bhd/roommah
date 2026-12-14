<?php

declare(strict_types=1);

namespace App\Http\Controllers\CityLedger;

use App\Actions\Companies\UpdateCompanyBilling;
use App\Http\Controllers\Controller;
use App\Http\Requests\Companies\CompanyBillingRequest;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

/**
 * Saves the tax numbers and billing address of a company, unless the company manages them itself.
 */
final class CompanyBillingController extends Controller
{
    public function update(
        CompanyBillingRequest $request,
        Property $property,
        Company $company,
        UpdateCompanyBilling $updateCompanyBilling,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $saved = $updateCompanyBilling($actor, $company, $request->billingAttributes());

        if (! $saved) {
            Toast::error(__('This company manages its own tax and billing details. It must untick that first.'));

            return back();
        }

        Toast::success(__('Billing details saved.'));

        return back();
    }
}
