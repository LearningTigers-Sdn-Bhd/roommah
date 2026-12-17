<?php

declare(strict_types=1);

namespace App\Http\Controllers\Staff;

use App\Actions\Staff\InviteFirstOwner;
use App\Data\Staff\StaffInvitationData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\InviteFirstOwnerRequest;
use App\Models\Property\Property;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Services\Property\PropertyNavigation;
use App\Services\Staff\PropertyOwners;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class AdminPropertyOwnerController extends Controller
{
    public function show(Property $property, PropertyOwners $owners, PropertyNavigation $navigation): Response
    {
        $invitation = $owners->openInvitation($property);

        return Inertia::render('admin/properties/owner', [
            'propertyNav' => $navigation->for($property),
            'property' => ['code' => $property->code, 'name' => $property->name],
            'hasOwner' => $owners->hasActiveOwner($property),
            'invitation' => $invitation instanceof StaffInvitation
                ? StaffInvitationData::fromInvitation($invitation)
                : null,
        ]);
    }

    public function invite(
        InviteFirstOwnerRequest $request,
        Property $property,
        InviteFirstOwner $inviteFirstOwner,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $invitation = $inviteFirstOwner($actor, $property, (string) $request->validated('owner_email'));

        Toast::success(__('Owner invitation sent to :email.', ['email' => $invitation->email]));

        return to_route('admin.properties.owner.show', ['property' => $property->code]);
    }
}
