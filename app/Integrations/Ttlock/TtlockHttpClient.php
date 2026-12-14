<?php

declare(strict_types=1);

namespace App\Integrations\Ttlock;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

final class TtlockHttpClient
{
    public const int CLOUD_TIMEOUT = 15;

    public const int NO_PASSCODE_DATA = -1007;

    /**
     * @param  array<string, int|string>  $parameters
     * @return array<string, mixed>
     */
    public function send(
        string $path,
        #[SensitiveParameter] array $parameters,
        int $timeout = self::CLOUD_TIMEOUT,
        bool $get = false,
        bool $allowMissingPasscode = false,
    ): array {
        $clientId = config('ttlock.client_id');
        if (! is_string($clientId) || trim($clientId) === '') {
            throw new TtlockFailure('Configure the TTLock client ID before connecting.', false);
        }

        $url = $this->url($path);
        $request = Http::acceptJson()->withoutRedirecting()->connectTimeout(min(5, $timeout))->timeout($timeout);
        $parameters = ['clientId' => $clientId, ...$parameters];

        try {
            $response = $get ? $request->get($url, $parameters) : $request->asForm()->post($url, $parameters);
        } catch (ConnectionException) {
            throw new TtlockFailure('TTLock did not respond. Check the connection and try again.', true);
        }

        TtlockFailure::ensureUsableHttpStatus($response->status());

        $body = $response->json();
        $code = is_array($body) ? self::integer($body['errcode'] ?? null) : null;

        if ($code !== null && $code !== 0 && ! ($allowMissingPasscode && $code === self::NO_PASSCODE_DATA && $response->successful())) {
            throw TtlockFailure::refused($code);
        }
        if (! $response->successful() || (is_array($body) && isset($body['error']))) {
            throw new TtlockFailure('TTLock rejected the request. Check the connection and lock settings.', false);
        }
        if (! is_array($body) || (array_key_exists('errcode', $body) && $code === null)) {
            throw TtlockFailure::invalidResponse();
        }

        return $body;
    }

    private function url(string $path): string
    {
        $base = config('ttlock.base_url');
        $parts = is_string($base) && filter_var($base, FILTER_VALIDATE_URL) !== false ? parse_url($base) : false;
        if ($parts === false || ($parts['scheme'] ?? null) !== 'https' || ! isset($parts['host'])
            || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new TtlockFailure('Configure an HTTPS TTLock API URL without credentials or query parameters.', false);
        }

        return rtrim($base, '/').$path;
    }

    public static function integer(#[SensitiveParameter] mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        return is_string($value) && ($integer = filter_var($value, FILTER_VALIDATE_INT)) !== false ? $integer : null;
    }
}
