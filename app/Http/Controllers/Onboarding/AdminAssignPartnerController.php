<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Onboarding\AssignPropertyPartner;
use App\Http\Requests\Onboarding\AssignPartnerRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

final class AdminAssignPartnerController
{
    public function __invoke(AssignPartnerRequest $request, Property $property, AssignPropertyPartner $assign): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $partner = $request->validated('partner_id');
        $assign($admin, $property, $partner === null ? null : (int) $partner);

        Toast::success(__('Property partner updated.'));

        return back(fallback: route('admin.properties.show', $property));
    }
}
