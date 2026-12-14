<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

final class ProtectSelfCheckInResponses
{
    private const array PATHS = ['self-check-in', 'self-check-in/*'];

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! self::appliesTo($request)) {
            return $next($request);
        }

        // Credentials are body-only. Keep accidental query parameters out of page URLs and session history.
        $query = $request->query->all();
        $publicQuery = Arr::except($query, ['token', 'short_code', 'email']);
        if ($publicQuery !== $query) {
            $request->query->replace($publicQuery);
            $request->server->set('QUERY_STRING', Arr::query($publicQuery));
        }

        // Exclude even malformed request bodies from local Inertia DevTools capture.
        $excludedPaths = config('inertia.devtools.except');
        config(['inertia.devtools.except' => [...Arr::wrap($excludedPaths), ...self::PATHS]]);

        try {
            $response = $next($request);
        } finally {
            config(['inertia.devtools.except' => $excludedPaths]);
        }

        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public static function appliesTo(Request $request): bool
    {
        return $request->is(...self::PATHS);
    }
}
