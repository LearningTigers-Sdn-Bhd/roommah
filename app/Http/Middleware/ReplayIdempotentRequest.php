<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\BookingEngine\SaveIdempotentResponse;
use App\Http\Responses\ApiError;
use App\Models\BookingEngine\BookingClient;
use App\Models\Property\Property;
use App\Services\BookingEngine\IdempotencyKeys;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * `api.idempotent`: honours the `Idempotency-Key` header on a write, which every money-moving route requires. The first
 * answer (anything below 500) is kept for 24 hours, with the fingerprint of the body, and sent again for the same owner,
 * key and route with `Idempotent-Replayed: true`. The same key with another body answers 409 instead of replaying
 * (SEC-06). A lock makes two requests with one key run one after the other, so the second one replays. Put it after
 * `api.token`, which sets the owner, and after `api.booking.reach`, which sets the property. The body of a request is
 * never stored; only its fingerprint and the answer.
 */
final class ReplayIdempotentRequest
{
    public function __construct(
        private IdempotencyKeys $keys,
        private SaveIdempotentResponse $store,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');
        /** @var BookingClient|null $client */
        $client = $request->attributes->get('booking_client');

        if (! $client instanceof BookingClient) {
            return $next($request);
        }

        if (! is_string($key) || $key === '' || mb_strlen($key) > IdempotencyKeys::MAX_KEY_LENGTH) {
            return ApiError::response('idempotency_key_required', __('Send an Idempotency-Key header with this request.'), 422);
        }

        $path = $request->path();
        $method = $request->method();
        $fingerprint = $this->keys->fingerprint($request);

        try {
            return $this->replay($request, $next, $client, $key, $path, $method, $fingerprint);
        } catch (LockTimeoutException) {
            return ApiError::response('request_pending', __('This request is still in progress. Retry with the same key.'), 409);
        }
    }

    private function replay(Request $request, Closure $next, BookingClient $client, string $key, string $path, string $method, string $fingerprint): Response
    {
        return Cache::lock('api-idempotency:'.$client->id.':'.sha1($key.'|'.$path.'|'.$method), 60)->block(15, function () use ($request, $next, $client, $key, $path, $method, $fingerprint): Response {
            $stored = $this->keys->find($client, $key, $path, $method);

            if ($stored !== null) {
                if (! hash_equals($stored->fingerprint, $fingerprint)) {
                    return ApiError::response(
                        'idempotency_key_reused',
                        __('This Idempotency-Key was used with another request body. Use a new key for a new request.'),
                        409,
                    );
                }

                return new JsonResponse($stored->body, $stored->status, ['Idempotent-Replayed' => 'true'], 0, true);
            }

            $response = $next($request);

            if ($response instanceof JsonResponse && $response->getStatusCode() < 500) {
                $property = $request->attributes->get('booking_property');

                ($this->store)(
                    $client,
                    $property instanceof Property ? $property->id : null,
                    $key,
                    $path,
                    $method,
                    $fingerprint,
                    $response,
                );
            }

            return $response;
        });
    }
}
