<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeaders
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        // Only the landing page, robots.txt and sitemap.xml belong in search results.
        if (! $request->is('/', 'robots.txt', 'sitemap.xml')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
        if (! app()->isLocal()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            // Forms need the same-site referrer: back() returns to it after a refusal. Other sites still get none.
            if (! $response->headers->has('Referrer-Policy')) {
                $response->headers->set('Referrer-Policy', 'same-origin');
            }
            $response->headers->set('Content-Security-Policy', "frame-ancestors 'none'", false);
        }

        return $response;
    }
}
