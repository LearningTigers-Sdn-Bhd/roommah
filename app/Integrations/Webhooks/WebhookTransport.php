<?php

declare(strict_types=1);

namespace App\Integrations\Webhooks;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Posts one webhook to an address already checked by WebhookUrlGuard. The connection is pinned to that address,
 * so DNS cannot move it to another one between the check and the send. Redirects are never followed.
 */
final class WebhookTransport
{
    private const int TIMEOUT_SECONDS = 10;

    /** @param  array<string, string>  $headers */
    public function post(string $url, string $pinnedAddress, string $body, array $headers): WebhookResponse
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $port = (int) (parse_url($url, PHP_URL_PORT) ?? 443);
        $started = hrtime(true);

        try {
            $response = Http::withHeaders($headers)
                ->withBody($body, 'application/json')
                ->timeout(self::TIMEOUT_SECONDS)
                ->withoutRedirecting()
                ->withOptions(['curl' => [CURLOPT_RESOLVE => [self::resolveEntry($host, $port, $pinnedAddress)]]])
                ->post($url);
        } catch (ConnectionException $exception) {
            $timedOut = str_contains(strtolower($exception->getMessage()), 'timed out');

            return new WebhookResponse(null, $timedOut ? 'Timed out after 10 seconds' : 'Could not connect', $this->elapsed($started));
        }

        return new WebhookResponse($response->status(), null, $this->elapsed($started));
    }

    /** curl needs an IPv6 address in brackets, or it misreads the colons and the pin does not apply. */
    public static function resolveEntry(string $host, int $port, string $address): string
    {
        return $host.':'.$port.':'.(str_contains($address, ':') ? '['.$address.']' : $address);
    }

    private function elapsed(int $started): int
    {
        return (int) ((hrtime(true) - $started) / 1_000_000);
    }
}
