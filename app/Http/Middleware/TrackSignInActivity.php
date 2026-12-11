<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Accounts\TouchSignInSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the sign-in log's last_active_at current for a signed-in browser.
 * Skips Inertia partial reloads so background polls do not mark idle tabs active.
 */
final class TrackSignInActivity
{
    public function __construct(
        private readonly TouchSignInSession $touch,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() !== null && $request->hasSession() && ! $request->hasHeader('X-Inertia-Partial-Data')) {
            ($this->touch)($request->session());
        }

        return $next($request);
    }
}
