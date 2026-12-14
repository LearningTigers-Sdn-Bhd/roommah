<?php

declare(strict_types=1);

namespace App\Http\Controllers\CityLedger;

use App\Actions\Companies\ReactivateCompany;
use App\Actions\Companies\SuspendCompany;
use App\Http\Controllers\Controller;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Suspending and reactivating a company. Both need `company.manage`.
 */
final class CompanyStatusController extends Controller
{
    public function suspend(Request $request, Property $property, Company $company, SuspendCompany $suspendCompany): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $suspendCompany($actor, $company)) {
            Toast::error(__('This company is already suspended.'));

            return back();
        }

        Toast::success(__(':name suspended.', ['name' => $company->name]));

        return back();
    }

    public function reactivate(Request $request, Property $property, Company $company, ReactivateCompany $reactivateCompany): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $reactivateCompany($actor, $company)) {
            Toast::error(__('This company is already active.'));

            return back();
        }

        Toast::success(__(':name reactivated.', ['name' => $company->name]));

        return back();
    }
}
