<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\BookingEngine\RecordBookingClientUse;
use App\Http\Responses\ApiError;
use App\Models\BookingEngine\BookingClient;
use Closure;
use Illuminate\Auth\RequestGuard;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer-token check for the booking engine API (`api.token:{ability}`). Sanctum finds the token; this class keeps the
 * rest, so every refusal is our 401 JSON error. A staff session never stands in for a token, because Sanctum's guard list
 * is empty. The route names the ability it needs.
 *
 * `AuthenticatesRequests` puts this class before `throttle` in Laravel's middleware order, because the `api-token` limiter
 * reads the attribute this class sets. See SEC-10.
 */
final class AuthenticateApiToken implements AuthenticatesRequests
{
    public function __construct(private RecordBookingClientUse $recordUse) {}

    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $owner = $this->usableOwner($request);

        if (! $owner instanceof BookingClient || ! $owner->tokenCan($ability)) {
            $key = 'api-token-rejections:'.(string) $request->ip();

            if (RateLimiter::hit($key, 60) > 120) {
                return ApiError::response('rate_limited', __('Too many requests. Wait a moment and try again.'), 429, [
                    'Retry-After' => (string) RateLimiter::availableIn($key),
                ]);
            }

            return ApiError::response('unauthorized', __('This API token is not valid.'), 401);
        }

        $request->attributes->set('booking_client', $owner);
        ($this->recordUse)($owner);

        return $next($request);
    }

    /**
     * The owner of the bearer token, or null when the token is unknown or expired or the client is revoked. Sanctum's
     * guard remembers its user for as long as the application lives, so it is cleared for each request.
     */
    private function usableOwner(Request $request): ?BookingClient
    {
        /** @var RequestGuard $guard */
        $guard = Auth::guard('sanctum');
        /** @var mixed $owner Static analysis assumes the guard returns a User, but Sanctum returns the token owner. */
        $owner = $guard->setRequest($request)->forgetUser()->user();

        return $owner instanceof BookingClient && $owner->revoked_at === null ? $owner : null;
    }
}
