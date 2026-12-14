<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Responses\StayAccessRefusal;
use Closure;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

final class ThrottleStayAccess
{
    private const int MAX_FAILURES = 10;

    private const int WINDOW_SECONDS = 300;

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        // Only trust the connection address, never forwarding headers supplied by callers.
        $peer = $request->server('REMOTE_ADDR');
        $key = 'self-check-in:access:'.hash('sha256', is_string($peer) ? $peer : '');
        $cache = Cache::store(Cache::getDefaultDriver() === 'redis' ? 'redis' : 'database');
        $store = $cache->getStore();
        assert($store instanceof LockProvider);

        try {
            return $store->lock($key.':lock', 60)->block(2, function () use ($cache, $key, $request, $next): Response {
                $now = now()->getTimestamp();
                /** @var list<int> $failures */
                $failures = $cache->get($key, []);
                while ($failures !== [] && $failures[0] <= $now - self::WINDOW_SECONDS) {
                    array_shift($failures);
                }

                if (count($failures) >= self::MAX_FAILURES) {
                    return StayAccessRefusal::response($failures[0] + self::WINDOW_SECONDS - $now);
                }

                $response = $next($request);
                if ($response->getStatusCode() === Response::HTTP_NOT_FOUND) {
                    $failures[] = now()->getTimestamp();
                    abort_unless($cache->put($key, $failures, self::WINDOW_SECONDS), Response::HTTP_SERVICE_UNAVAILABLE);
                }

                return $response;
            });
        } catch (LockTimeoutException) {
            return StayAccessRefusal::response(1);
        }
    }
}
