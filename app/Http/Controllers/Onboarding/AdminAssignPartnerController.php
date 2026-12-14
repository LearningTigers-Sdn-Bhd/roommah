<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Onboarding\AssignPropertyPartner;
use App\Http\Requests\Onboarding\AssignPartnerRequest;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

final class AdminAssignPartnerController
{
    public function __invoke(AssignPartnerRequest $request, Property $property, AssignPropertyPartner $assign): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $partner = $request->validated('partner_id');
        $assign($admin, $property, $partner === null ? null : (int) $partner);

        return to_route('admin.properties.show', $property);
    }
}
