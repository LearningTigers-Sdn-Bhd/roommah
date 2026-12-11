<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verifies Standard Webhooks signatures: base64 HMAC-SHA256 of `<id>.<timestamp>.<raw body>`,
 * keyed with the base64 part of `MILLIONSEND_WEBHOOK_SECRET` (after optional `whsec_`).
 * Rejects missing/invalid signatures, timestamps > 5 minutes off, or an unset secret with 401.
 */
final class VerifyMillionSendSignature
{
    private const int TOLERANCE_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.millionsend.webhook_secret', '');
        $id = (string) $request->header('webhook-id', '');
        $timestamp = (string) $request->header('webhook-timestamp', '');
        $signatureHeader = trim((string) $request->header('webhook-signature', ''));

        $key = $secret !== ''
            ? base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret, true)
            : false;

        if (
            $key === false
            || $key === ''
            || $id === ''
            || ! ctype_digit($timestamp)
            || abs(now()->getTimestamp() - (int) $timestamp) > self::TOLERANCE_SECONDS
            || $signatureHeader === ''
        ) {
            abort(401);
        }

        $expected = base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$request->getContent()}", $key, true));

        $matched = false;

        foreach (explode(' ', $signatureHeader) as $entry) {
            if (str_starts_with($entry, 'v1,')) {
                $candidate = substr($entry, 3);

                if ($candidate !== '' && hash_equals($expected, $candidate)) {
                    $matched = true;

                    break;
                }
            }
        }

        abort_unless($matched, 401);

        return $next($request);
    }
}
