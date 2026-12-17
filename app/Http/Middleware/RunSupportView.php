<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Onboarding\EndSupportAccess;
use App\Actions\Onboarding\NotifySupportMoneyCorrection;
use App\Actions\Onboarding\RecordSupportAccess;
use App\Data\Onboarding\SupportAccessData;
use App\Enums\Property\PropertyStatus;
use App\Exceptions\ActionRefused;
use App\Models\Platform\SupportAccessSession;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Onboarding\SupportAccess;
use App\Services\Onboarding\SupportRestrictions;
use App\Services\Staff\PropertyOwners;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class RunSupportView
{
    public const string ACTOR = 'supportAccessActor';

    public function __construct(
        private readonly SupportAccess $access,
        private readonly PropertyOwners $owners,
        private readonly RecordSupportAccess $audit,
        private readonly EndSupportAccess $end,
        private readonly SupportRestrictions $restrictions,
        private readonly NotifySupportMoneyCorrection $notify,
    ) {}

    /** @param Closure(Request): Response $next */
    public function __invoke(Request $request, Closure $next, Property $property, User $actor, SupportAccessSession $session): Response
    {
        abort_unless($property->id === $session->property_id, 404);
        $staff = $this->access->availableStaff($property, $actor)->find($session->staff_user_id);

        if (! $this->access->isAllowed($actor, $property) || $staff === null) {
            ($this->end)($actor, $session->id, 'revoked');
            $request->session()->forget(SupportAccess::SESSION_KEY);
            abort(403, __('Support access was withdrawn. Return to the property list.'));
        }

        if ($property->status === PropertyStatus::PendingApproval && ! $request->isMethodSafe()) {
            throw ActionRefused::because(__('Withdraw the go-live request before changing setup.'), 'support_access_blocked', 403);
        }

        $isCorrection = $this->restrictions->isMoneyCorrection($request);
        if ($isCorrection && $property->settings?->allow_support_money_corrections !== true) {
            throw ActionRefused::because(__('The property Owner has not allowed refunds and voids during support access.'), 'support_money_blocked', 403);
        }

        $request->attributes->set(self::ACTOR, $actor);
        $request->attributes->set(EnsurePropertyAccess::ACTIVE_PROPERTY_IDS, [$property->id]);
        $request->attributes->set(EnsurePropertyAccess::ONBOARDING_OWNER, $this->owners->isOwner($property, $staff));
        Inertia::share('supportAccess', new SupportAccessData($actor->name, $staff->name, $session->reason, $session->started_at->toIso8601String()));
        ($this->audit)($actor, $session, 'view-requested', $request->route()?->getName());

        $response = $this->asStaff($request, $next, $property, $actor, $staff);

        // A response carrying an exception is a refusal or a validation error: nothing was corrected.
        if ($isCorrection && $response->getStatusCode() < 400 && ($response->exception ?? null) === null) {
            ($this->notify)($property, (string) $request->route()?->getName(), $this->access->hotelName($actor));
        }

        return $response;
    }

    /** @param Closure(Request): Response $next */
    private function asStaff(Request $request, Closure $next, Property $property, User $actor, User $staff): Response
    {
        $guard = Auth::guard('web');
        $resolver = $request->getUserResolver();
        $team = getPermissionsTeamId();
        $previousDefaults = URL::getDefaultParameters();
        setPermissionsTeamId($property->id);
        URL::defaults(['property' => $property->code]);
        $staff->unsetRelation('roles')->unsetRelation('permissions');
        $guard->setUser($staff);
        $request->setUserResolver(static fn (): User => $staff);

        try {
            $response = $next($request);
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        } finally {
            $guard->setUser($actor);
            $request->setUserResolver($resolver);
            $request->attributes->remove(self::ACTOR);
            $actor->unsetRelation('roles')->unsetRelation('permissions');
            setPermissionsTeamId($team);
            URL::defaults(['property' => $previousDefaults['property'] ?? null]);
        }
    }
}
