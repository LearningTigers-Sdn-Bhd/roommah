<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Portal\AcceptCompanyLink;
use App\Actions\Portal\DeclineCompanyLink;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\AcceptPortalInvitationRequest;
use App\Models\Companies\CompanyUser;
use App\Services\Portal\PortalLoginCheck;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The emailed company invitation: show, accept, decline. The token is the only way in.
 */
final class PortalInvitationController extends Controller
{
    public function show(string $token, PortalLoginCheck $check): Response
    {
        $link = $this->link($token);

        if (! $link instanceof CompanyUser) {
            return Inertia::render('portal/invitations/unavailable');
        }

        return Inertia::render('portal/invitations/show', [
            'token' => $token,
            'email' => $link->user->email,
            'companyName' => $link->company->name,
            'propertyName' => $link->property->name,
            'needsPassword' => $check->needsPassword($link->user),
            'signedIn' => Auth::id() === $link->user_id,
        ]);
    }

    public function accept(AcceptPortalInvitationRequest $request, string $token, AcceptCompanyLink $accept): RedirectResponse
    {
        $link = $this->link($token);

        if (! $link instanceof CompanyUser) {
            return back()->withErrors(['invitation' => $this->message(AcceptCompanyLink::REFUSAL_NOT_PENDING)]);
        }

        $password = $request->validated('password');
        $refusal = $accept($link, $token, $request->user(), is_string($password) ? $password : null);

        if ($refusal === AcceptCompanyLink::REFUSAL_SIGN_IN_REQUIRED) {
            return redirect()->guest(route('login'));
        }

        if ($refusal !== null) {
            return back()->withErrors(['invitation' => $this->message($refusal)]);
        }

        if ($request->user()?->getAuthIdentifier() !== $link->user_id) {
            Auth::login($link->user);
            $request->session()->regenerate();
        }

        Toast::success(__('Invitation accepted.'));

        return to_route('portal.dashboard');
    }

    public function decline(Request $request, string $token, DeclineCompanyLink $decline): RedirectResponse
    {
        $link = $this->link($token);

        if (! $link instanceof CompanyUser || ! $decline($link, $token)) {
            return back()->withErrors(['invitation' => $this->message(AcceptCompanyLink::REFUSAL_NOT_PENDING)]);
        }

        Toast::success(__('Invitation declined.'));

        return to_route('portal.invitations.show', ['token' => $token]);
    }

    private function link(string $token): ?CompanyUser
    {
        $link = CompanyUser::query()
            ->with('user', 'company:id,name', 'property:id,name')
            ->where('token_hash', hash('sha256', $token))
            ->first();

        return $link instanceof CompanyUser && $link->invitationUsable() ? $link : null;
    }

    private function message(string $refusal): string
    {
        return match ($refusal) {
            AcceptCompanyLink::REFUSAL_PASSWORD_REQUIRED => __('Choose a password to accept.'),
            AcceptCompanyLink::REFUSAL_COMPANY_SUSPENDED, AcceptCompanyLink::REFUSAL_PROPERTY_NOT_LIVE => __('This invitation cannot be accepted right now. Contact the property.'),
            AcceptCompanyLink::REFUSAL_ALREADY_LINKED => __('This login already belongs to a company at this property. Contact the property.'),
            default => __('This invitation is invalid or has expired. Ask the property for a new one.'),
        };
    }
}
