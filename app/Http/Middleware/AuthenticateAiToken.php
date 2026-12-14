<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Responses\ApiError;
use App\Models\AiAssistant\AiConnection;
use Closure;
use Illuminate\Auth\RequestGuard;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateAiToken implements AuthenticatesRequests
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var RequestGuard $guard */
        $guard = Auth::guard('sanctum');
        /** @var mixed $owner */
        $owner = $guard->setRequest($request)->forgetUser()->user();
        if (! $owner instanceof AiConnection || $owner->revoked_at !== null || ! $owner->tokenCan(AiConnection::ABILITY_CHAT)) {
            $key = 'ai-token-rejections:'.(string) $request->ip();

            return RateLimiter::hit($key, 60) > 120
                ? ApiError::response('rate_limited', __('Too many requests. Wait a moment and try again.'), 429)
                : ApiError::response('unauthorized', __('This API token is not valid.'), 401);
        }

        $request->attributes->set('ai_connection', $owner);

        return $next($request);
    }
}
