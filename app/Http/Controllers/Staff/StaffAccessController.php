<?php

declare(strict_types=1);

namespace App\Http\Controllers\Staff;

use App\Actions\Staff\GrantPropertyAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\GrantPropertyAccessRequest;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

final class StaffAccessController extends Controller
{
    public function store(
        GrantPropertyAccessRequest $request,
        Property $property,
        GrantPropertyAccess $grantAccess,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $staff = User::query()->findOrFail((int) $validated['user_id']);
        $role = Role::query()
            ->where('property_id', $property->id)
            ->findOrFail((int) $validated['role_id']);

        $grantAccess($actor, $property, $staff, $role);

        Toast::success(__(':name now has access to this property.', ['name' => $staff->name]));

        return to_route('property.settings.staff.index', ['property' => $property->code]);
    }
}
