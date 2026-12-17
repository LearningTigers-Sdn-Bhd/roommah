<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Onboarding\EndSupportAccess;
use App\Exceptions\ActionRefused;
use App\Models\User;
use App\Services\Onboarding\SupportAccess;
use App\Services\Onboarding\SupportRestrictions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RestrictSupportSession
{
    public function __construct(
        private readonly SupportAccess $access,
        private readonly EndSupportAccess $end,
        private readonly SupportRestrictions $restrictions,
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
        if ($active === null) {
            $request->session()->forget(SupportAccess::SESSION_KEY);
            abort(403, __('This support session ended. Start a new session to continue.'));
        }

        if ($request->routeIs('logout')) {
            ($this->end)($actor, $id);
            $request->session()->forget(SupportAccess::SESSION_KEY);

            return $next($request);
        }

        if ($this->restrictions->isBlocked($request)) {
            $this->refuse($request, __('This is not available during support access. End the session or ask the property Owner.'));
        }

        $request->attributes->set(SupportAccess::ATTRIBUTE, $active);

        return $next($request);
    }

    /** A page answers 403. A change goes back with a message. */
    private function refuse(Request $request, string $message): never
    {
        abort_if($request->isMethodSafe(), 403, $message);

        throw ActionRefused::because($message, 'support_access_blocked', 403);
    }
}
