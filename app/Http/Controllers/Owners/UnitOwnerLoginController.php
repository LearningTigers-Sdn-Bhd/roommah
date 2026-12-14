<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Actions\Owners\ResendUnitOwnerInvitation;
use App\Http\Controllers\Controller;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class UnitOwnerLoginController extends Controller
{
    public function resend(Request $request, Property $property, UnitOwner $unitOwner, ResendUnitOwnerInvitation $resend): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $resend($actor, $unitOwner);

        Toast::success(__('Invitation sent again.'));

        return to_route('settings.unit-owners.index', ['property' => $property->code]);
    }
}
