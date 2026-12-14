<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verifies Channex HMAC-SHA256 webhook signatures against `<timestamp>.<raw body>`.
 * Supports comma-separated candidate signatures and an optional previous webhook secret for key rotation.
 */
final class VerifyChannexSignature
{
    private const int TOLERANCE_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $secrets = array_values(array_filter([
            (string) config('services.channex.webhook_secret', ''),
            (string) config('services.channex.previous_webhook_secret', ''),
        ], static fn (string $value): bool => $value !== ''));

        $timestamp = (string) $request->header('x-hmac-timestamp', '');
        $header = (string) $request->header('x-hmac-signature-256', '');

        if ($secrets === [] || ! ctype_digit($timestamp) || abs(now()->getTimestamp() - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            abort(401);
        }

        $payload = $timestamp.'.'.$request->getContent();
        $signatures = array_values(array_filter(array_map('trim', explode(',', $header)), static fn (string $sig): bool => $sig !== ''));

        $matched = false;

        foreach ($secrets as $secret) {
            $expected = hash_hmac('sha256', $payload, $secret);

            if (array_any($signatures, static fn (string $candidate): bool => hash_equals($expected, strtolower($candidate)))) {
                $matched = true;

                break;
            }
        }

        abort_unless($matched, 401);

        return $next($request);
    }
}
