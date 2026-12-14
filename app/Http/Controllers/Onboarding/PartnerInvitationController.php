<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Platform\AcceptPartnerInvitation;
use App\Http\Requests\Onboarding\AcceptPartnerInvitationRequest;
use App\Services\Platform\PartnerInvitationLookup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class PartnerInvitationController
{
    public function show(Request $request, string $token, PartnerInvitationLookup $lookup): Response
    {
        $invitation = $lookup($token);
        $page = $invitation === null
            ? Inertia::render('auth/partner-invitation-unavailable')
            : Inertia::render('auth/accept-partner-invitation', ['partnerName' => $invitation->partner->name, 'email' => $invitation->email]);

        $response = $page->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function accept(AcceptPartnerInvitationRequest $request, string $token, AcceptPartnerInvitation $accept): RedirectResponse
    {
        Auth::login($accept($token, (string) $request->validated('name'), (string) $request->validated('password')));
        $request->session()->regenerate();

        return to_route('partner.index');
    }
}
