<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facilities;

use App\Actions\Facilities\OrganizeFacilities;
use App\Enums\Facilities\FacilityKind;
use App\Models\Facilities\Facility;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class FacilityOrderController
{
    public function reorder(Request $request, Property $property, string $kind, OrganizeFacilities $organize): RedirectResponse
    {
        $input = $request->validate(['ids' => ['present', 'list'], 'ids.*' => ['integer', 'min:1', 'distinct']]);
        /** @var User $actor */
        $actor = $request->user();
        $organize->reorder($actor, $property, FacilityKind::from($kind), array_map(intval(...), array_values($input['ids'])));

        return back();
    }

    public function move(Request $request, Property $property, Facility $facility, OrganizeFacilities $organize): RedirectResponse
    {
        $input = $request->validate(['kind' => ['required', Rule::enum(FacilityKind::class)]]);
        /** @var User $actor */
        $actor = $request->user();
        $kind = FacilityKind::from($input['kind']);
        $organize->move($actor, $facility, $kind);

        return to_route($kind->settingsRouteName().'.show', ['property' => $property, 'facility' => $facility]);
    }
}
