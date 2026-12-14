<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Onboarding\EndSupportAccess;
use App\Models\User;
use App\Services\Onboarding\SupportAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RestrictSupportSession
{
    public function __construct(
        private readonly SupportAccess $access,
        private readonly EndSupportAccess $end,
    ) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        $id = $request->hasSession() ? $request->session()->get(SupportAccess::SESSION_KEY) : null;
        if (! is_int($id) || ! $actor instanceof User || $request->routeIs('support.access.end')) {
            return $next($request);
        }

        $active = $this->access->openSession($id, $actor);
        if ($active === null || $active->expires_at->lte(now())) {
            ($this->end)($actor, $id, 'expired');
            $request->session()->forget(SupportAccess::SESSION_KEY);
            abort(403, __('This support session ended. Start a new session to continue.'));
        }

        if ($request->routeIs('logout')) {
            ($this->end)($actor, $id);
            $request->session()->forget(SupportAccess::SESSION_KEY);

            return $next($request);
        }

        abort_unless($request->isMethodSafe() && $this->isReadable($request), 403, __('Stop support access before opening this page or making changes.'));
        $request->attributes->set(SupportAccess::ATTRIBUTE, $active);

        return $next($request);
    }

    private function isReadable(Request $request): bool
    {
        return $request->routeIs(
            'property.dashboard',
            'property.not-live',
            'property.logo',
            'property.onboarding.show',
            'property.settings.profile',
            'property.settings.general',
            'property.settings.amenities.index',
            'rooms.rooms.index',
            'rooms.room-types.index',
            'rooms.room-types.edit',
            'rooms.room-types.photos.show',
            'settings.rate-plans.index',
            'catalogues.taxes.index',
            'catalogues.charge-items.index',
            'catalogues.discounts.index',
            'reservations.index',
        );
    }
}
