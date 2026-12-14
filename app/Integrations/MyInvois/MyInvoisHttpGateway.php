<?php

declare(strict_types=1);

namespace App\Integrations\MyInvois;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The real MyInvois v1.0 API. Every call has a timeout, and none runs inside a database transaction.
 */
final class MyInvoisHttpGateway implements MyInvoisGateway
{
    private const int TIMEOUT_SECONDS = 30;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $clientId,
        private readonly string $clientSecret,
    ) {}

    public function submitDocuments(array $documents): array
    {
        return $this->send('post', '/api/v1.0/documentsubmissions', ['documents' => $documents]);
    }

    public function submission(string $submissionUid): array
    {
        return $this->send('get', "/api/v1.0/documentsubmissions/{$submissionUid}");
    }

    public function documentDetails(string $uuid): array
    {
        return $this->send('get', "/api/v1.0/documents/{$uuid}/details");
    }

    public function cancelDocument(string $uuid, string $reason): array
    {
        return $this->send('put', "/api/v1.0/documents/state/{$uuid}/state", ['status' => 'cancelled', 'reason' => $reason]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function searchSent(CarbonImmutable $from, CarbonImmutable $to, string $documentTypeCode): array
    {
        $response = $this->send('get', '/api/v1.0/documents/search', [], [
            'submissionDateFrom' => $from->utc()->format('Y-m-d\\TH:i:s\\Z'),
            'submissionDateTo' => $to->utc()->format('Y-m-d\\TH:i:s\\Z'),
            'invoiceDirection' => 'Sent',
            'documentType' => $documentTypeCode,
            'pageSize' => 100,
        ]);

        return array_values((array) ($response['result'] ?? []));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $payload = [], array $query = []): array
    {
        $token = $this->accessToken();
        $response = $this->call(fn () => Http::withToken($token)->acceptJson()->timeout(self::TIMEOUT_SECONDS)
            ->{$method}($this->baseUrl.$path, $method === 'get' ? $query : $payload));

        return $this->answer($response);
    }

    /**
     * The cache key holds the Client ID only. The secret is never part of a key or a message.
     */
    private function accessToken(): string
    {
        return Cache::remember('myinvois_token:'.hash('sha256', $this->baseUrl.$this->clientId), 3000, function (): string {
            $response = $this->call(fn () => Http::asForm()->timeout(15)->post($this->baseUrl.'/connect/token', [
                'grant_type' => 'client_credentials',
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'scope' => 'InvoicingAPI',
            ]));

            if (! $response->successful()) {
                throw new MyInvoisLoginFailed('MyInvois refused the login. Check the Client ID and secret.', $response->status());
            }

            return (string) $response->json('access_token');
        });
    }

    /** @param  callable(): Response  $request */
    private function call(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException $exception) {
            throw new MyInvoisApiException('Could not reach MyInvois.', 0, null, $exception);
        }
    }

    /** @return array<string, mixed> */
    private function answer(Response $response): array
    {
        if (! $response->successful()) {
            throw new MyInvoisApiException(
                'MyInvois returned status '.$response->status().'.',
                $response->status(),
                $response->json() ?: $response->body(),
            );
        }

        return (array) ($response->json() ?? []);
    }
}
