<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Actions\Owners\ActivateUnitOwnerAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owners\ActivateUnitOwnerAccountRequest;
use App\Models\Owners\UnitOwnerUser;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

final class OwnerInvitationController extends Controller
{
    public function show(string $token): Response
    {
        $link = UnitOwnerUser::query()->where('token_hash', hash('sha256', $token))->with(['property:id,name', 'unitOwner:id,name'])->first();

        if (! $link instanceof UnitOwnerUser || ! $link->isUsable()) {
            return Inertia::render('owner/invitation-unavailable');
        }

        return Inertia::render('owner/accept-invitation', [
            'email' => $link->email,
            'propertyName' => $link->property->name,
            'ownerName' => $link->unitOwner->name,
        ]);
    }

    public function accept(ActivateUnitOwnerAccountRequest $request, string $token, ActivateUnitOwnerAccount $activate): RedirectResponse
    {
        $user = $activate($token, (string) $request->validated('name'), (string) $request->validated('password'));

        Auth::login($user);
        $request->session()->regenerate();

        Toast::success(__('Welcome! Your owner account is ready.'));

        return to_route('owner.index');
    }
}
