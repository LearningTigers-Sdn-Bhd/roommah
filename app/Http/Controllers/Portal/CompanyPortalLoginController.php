<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Companies\UpdateCompany;
use App\Actions\Portal\SetCompanyPortalLogin;
use App\Enums\Portal\PortalLoginOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\CityLedger\CompanyPortalLoginRequest;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Portal\PortalLoginCheck;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

/**
 * Sets the company's portal login email and cancel cut-off. A refused email shows on its field.
 */
final class CompanyPortalLoginController extends Controller
{
    public function update(
        CompanyPortalLoginRequest $request,
        Property $property,
        Company $company,
        SetCompanyPortalLogin $setCompanyPortalLogin,
        UpdateCompany $updateCompany,
        PortalLoginCheck $loginCheck,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $updateCompany($actor, $company, ['portal_cancel_cutoff_days' => $validated['portal_cancel_cutoff_days'] ?? null]);

        $outcome = $setCompanyPortalLogin($actor, $company, $validated['portal_email'] ?? null);

        if ($outcome === PortalLoginOutcome::Refused) {
            return back()->withErrors([
                'portal_email' => $loginCheck->refusal($company->refresh(), (string) ($validated['portal_email'] ?? ''))
                    ?->message() ?? __('This email cannot be the portal login.'),
            ]);
        }

        Toast::success(match ($outcome) {
            PortalLoginOutcome::Invited => __('Portal login saved. The company must accept the invitation.'),
            PortalLoginOutcome::Removed => __('Portal login removed.'),
            default => __('Portal settings saved.'),
        });

        return back();
    }
}
