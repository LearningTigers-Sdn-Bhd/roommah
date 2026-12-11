<?php

declare(strict_types=1);

namespace App\Http\Controllers\Staff;

use App\Actions\Staff\AcceptStaffInvitation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\AcceptStaffInvitationRequest;
use App\Models\Staff\StaffInvitation;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

final class AcceptInvitationController extends Controller
{
    public function show(string $token): Response
    {
        $invitation = StaffInvitation::query()
            ->where('token_hash', hash('sha256', $token))
            ->with(['property:id,code,name', 'role:id,name'])
            ->first();

        if (! $invitation instanceof StaffInvitation || ! $invitation->isUsable()) {
            return Inertia::render('auth/invitation-unavailable');
        }

        return Inertia::render('auth/accept-invitation', [
            'email' => $invitation->email,
            'propertyName' => $invitation->property->name,
            'roleName' => $invitation->role->name,
        ]);
    }

    public function accept(
        AcceptStaffInvitationRequest $request,
        string $token,
        AcceptStaffInvitation $acceptInvitation,
    ): RedirectResponse {
        $validated = $request->validated();

        $user = $acceptInvitation(
            token: $token,
            name: (string) $validated['name'],
            password: (string) $validated['password'],
        );

        Auth::login($user);
        $request->session()->regenerate();

        Toast::success(__('Welcome! Your account is ready.'));

        return to_route('dashboard');
    }
}
