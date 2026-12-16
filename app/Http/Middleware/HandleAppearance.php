<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleAppearance
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        View::share('appearance', $request->cookie('appearance') ?? 'system');
        View::share('palette', self::palette($request));

        return $next($request);
    }

    /** The saved theme colour, or null for the default. Only a plain palette id gets through to the page. */
    public static function palette(Request $request): ?string
    {
        $palette = $request->cookie('palette');

        return is_string($palette) && preg_match('/^[a-z]{2,30}(-[a-z]{2,30})?$/', $palette) === 1 && $palette !== 'default' ? $palette : null;
    }
}
